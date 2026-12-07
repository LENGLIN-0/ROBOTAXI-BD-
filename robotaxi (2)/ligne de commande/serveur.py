import socket
import re
import sys
import errno
from datetime import datetime
import getpass
import pyodbc

# ---------------------------------------------------------------------------
# Paramètres (modifiables au lancement, sans toucher au code)
#   python3 serveur.py [port] [adresse_d_ecoute]
#   ex : python3 serveur.py            -> port 5555, toutes les interfaces
#        python3 serveur.py 6000       -> port 6000
# ---------------------------------------------------------------------------
PORT_DEFAUT = 5555
DELAI_CLIENT = 10        # secondes sans message avant de couper un client trop lent
TAILLE_MAX = 1024         # taille max d'un message reçu (octets)


def trace(qui, texte):
    # Trace horodatée pour le débogage
    print(f"[{datetime.now():%H:%M:%S}] {qui} {texte}", flush=True)


if len(sys.argv) > 1 and not sys.argv[1].isdigit():
    print(f"Erreur : port invalide « {sys.argv[1]} » (nombre attendu entre 1 et 65535)")
    sys.exit(1)
PORT = int(sys.argv[1]) if len(sys.argv) > 1 else PORT_DEFAUT
if not 1 <= PORT <= 65535:
    print(f"Erreur : port invalide « {PORT} » (nombre attendu entre 1 et 65535)")
    sys.exit(1)
ADRESSE_ECOUTE = sys.argv[2] if len(sys.argv) > 2 else ""

# ---------------------------------------------------------------------------
# Connexion à la base PostgreSQL du PC via ODBC (pyodbc + pilote psqlODBC)
#   Linux : SERVER=/var/run/postgresql = connexion locale avec votre compte Linux,
#           sans mot de passe (après "sudo -u postgres createuser --superuser $USER")
#   Windows : remplacer par
#     "DRIVER={PostgreSQL Unicode};SERVER=localhost;PORT=5432;DATABASE=robotaxi;"
#     "UID=postgres;PWD=le_mot_de_passe_choisi;"
# ---------------------------------------------------------------------------
CONNEXION_ODBC = ("DRIVER={PostgreSQL Unicode};"
                  "SERVER=/var/run/postgresql;"
                  "PORT=5432;"
                  "DATABASE=robotaxi;"
                  "UID=" + getpass.getuser() + ";")

try:
    bd = pyodbc.connect(CONNEXION_ODBC)
except pyodbc.Error as e:
    print("Erreur : connexion impossible à la base robotaxi via ODBC :", e)
    print("Vérifiez que PostgreSQL est démarré, que la base existe et que le pilote ODBC est installé.")
    sys.exit(1)
trace("BD", "connecté à la base robotaxi (ODBC)")

TARIF_KM = 1.50   # prix au km, multiplié par le coef_tarif de la voiture (SUV / Citadine)

PLAQUE = re.compile(r"^[A-Z]{2}-[0-9]{3}-[A-Z]{2}$")
EMAIL = re.compile(r"^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$")
TELEPHONE = re.compile(r"^0[1-9][0-9]{8}$")

# ---------------------------------------------------------------------------
# PROTOCOLE (TCP)
#   Client -> Serveur : une ligne terminée par '\n' :  COMMANDE;valeur1;valeur2;...
#   Serveur -> Client : une ou plusieurs lignes, puis une ligne "FIN"
#
#   1. ... commandes du menu ...
#      RESERVER;...         -> le serveur répond "PROPOSITION ..." (prix)
#      CONFIRMER;oui|non    -> selon la réponse du client : INSERT ou abandon
#   2. QUIT                 fin de l'échange, le serveur ferme la connexion
# ---------------------------------------------------------------------------


# ---------------------------------------------------------------------------
# Petites fonctions d'aide
# ---------------------------------------------------------------------------
def lire(requete, valeurs=()):
    # Exécute un SELECT et renvoie toutes les lignes
    cur = bd.cursor()
    cur.execute(requete, valeurs)
    lignes = cur.fetchall()
    cur.close()
    return lignes


def modifier(requete, valeurs=()):
    # Exécute un INSERT / UPDATE et renvoie le nombre de lignes modifiées
    cur = bd.cursor()
    cur.execute(requete, valeurs)
    nb = cur.rowcount
    cur.close()
    return nb


def existe(table, colonne, valeur):
    return len(lire(f"SELECT 1 FROM {table} WHERE {colonne} = ?", (valeur,))) > 0


def prochain_id(table, colonne, prefixe, nb_chiffres):
    # Ex : RES0000005 existe déjà -> renvoie RES0000006
    maximum = 0
    for (ident,) in lire(f"SELECT {colonne} FROM {table}"):
        reste = ident[len(prefixe):]
        if ident.startswith(prefixe) and reste.isdigit():
            maximum = max(maximum, int(reste))
    return prefixe + str(maximum + 1).zfill(nb_chiffres)


def etat_voiture(plaque):
    # Renvoie 'oui' / 'non' (en panne ?) ou None si la voiture n'existe pas
    lignes = lire("SELECT CASE WHEN detection_panne THEN 'oui' ELSE 'non' END "
                  "FROM Voiture WHERE plaque_immatriculation = ?", (plaque,))
    return lignes[0][0] if lignes else None


def batterie_valide(texte):
    try:
        return 0 <= float(texte) <= 1
    except ValueError:
        return False


def q4_reservation_a_cette_date(id_client, date):
    # Question 4 du rapport : le client a-t-il déjà une réservation à cette date et heure ?
    return lire("SELECT * FROM Reservation "
                "WHERE id_client = ? AND date_heure_rdv = ? "
                "AND statut_reservation <> 'Annulee'", (id_client, date))


def changer_statut(id_res, nouveau_statut):
    # Passe une réservation 'Confirmee' à 'Annulee' ou 'Terminee'
    lignes = lire("SELECT statut_reservation::text FROM Reservation WHERE id_res = ?", (id_res,))
    if not lignes:
        return "Réservation introuvable"
    if lignes[0][0] != "Confirmee":
        return f"Impossible : la réservation est déjà {lignes[0][0]}"
    modifier(f"UPDATE Reservation SET statut_reservation = '{nouveau_statut}' WHERE id_res = ?",
             (id_res,))
    bd.commit()
    return f"Réservation {id_res} : statut passé à {nouveau_statut}"


# ---------------------------------------------------------------------------
# Traitement des commandes reçues du client
# session = ce que le serveur retient pour CE client :
#   session["attente"] : réservation proposée, en attente de CONFIRMER
# ---------------------------------------------------------------------------
# Valeurs "simples" (identifiants, plaques, dates, nombres) : lettres, chiffres, espace . : -
CHAMP_SIMPLE = re.compile(r"^[A-Za-z0-9 .:-]{1,100}$")
# Champs où le texte libre est autorisé (numéro du champ dans le message)
TEXTE_LIBRE = {"PANNE": [2], "RESERVER": [4, 5], "CLIENT": [1, 2, 3, 4, 5]}
COMMANDES = {"QUIT", "VOIR", "AJOUTER", "PANNE", "REPARER", "BATTERIE", "RECHARGER", "VOIR_RES",
             "RESERVER", "CONFIRMER", "ANNULER", "TERMINER", "CLIENT"} | {f"Q{i}" for i in range(1, 14)}


def verifier_message(morceaux):
    # Vérifie le message AVANT toute requête SQL. Renvoie un texte d'erreur ou None.
    cmd = morceaux[0]
    if cmd not in COMMANDES:
        return "ERREUR : commande non prévue par le protocole"
    for i, valeur in enumerate(morceaux[1:], start=1):
        if len(valeur) > 100 or any(ord(c) < 32 for c in valeur):
            return f"ERREUR : valeur n°{i} invalide (trop longue ou caractère interdit)"
        if i not in TEXTE_LIBRE.get(cmd, []) and not CHAMP_SIMPLE.match(valeur):
            return f"ERREUR : valeur n°{i} invalide « {valeur} »"
    return None


def commande(texte, session):
    morceaux = [x.strip() for x in texte.strip().split(";")]
    cmd = morceaux[0]
    n = len(morceaux)

    erreur = verifier_message(morceaux)
    if erreur:
        return erreur

    # ----- Fin de l'échange -----
    if cmd == "QUIT":
        return "AU REVOIR"

    # ----- Voir toutes les voitures (SELECT) -----
    elif cmd == "VOIR":
        reponse = ""
        for v in lire("SELECT plaque_immatriculation, nom_modele, niveau_batterie, "
                      "CASE WHEN detection_panne THEN 'oui' ELSE 'non' END "
                      "FROM Voiture ORDER BY plaque_immatriculation"):
            reponse += f"{v[0]} | {v[1]} | batterie {v[2]} | panne : {v[3]}\n"
        return reponse if reponse else "Aucune voiture"

    # ----- Ajouter une voiture (INSERT INTO Voiture) -----
    elif cmd == "AJOUTER" and n == 3:
        plaque, batterie = morceaux[1], morceaux[2]
        if not PLAQUE.match(plaque):
            return "Plaque invalide (format AA-123-BB)"
        if not batterie_valide(batterie):
            return "Batterie invalide (nombre entre 0 et 1)"
        if etat_voiture(plaque):
            return "Cette voiture existe déjà"
        modifier("INSERT INTO Voiture (plaque_immatriculation, nom_modele, nb_place, niveau_batterie, "
                 "detection_panne, localisation) VALUES (?, 'Inconnu', 5, ?, FALSE, '49.0369, 2.0761')",
                 (plaque, float(batterie)))
        bd.commit()
        return "Voiture " + plaque + " ajoutée"

    # ----- Signaler une panne (UPDATE Voiture + INSERT INTO Panne) -----
    elif cmd == "PANNE" and n == 4:
        plaque, cause, garage = morceaux[1], morceaux[2], morceaux[3]
        etat = etat_voiture(plaque)
        if etat is None:
            return "Voiture introuvable"
        if etat == "oui":
            return "Une panne est déjà signalée sur cette voiture"
        if not cause or len(cause) > 255:
            return "Description de la panne invalide"
        if not existe("Garage", "id_garage", garage):
            return "Garage introuvable (ex : G00001)"
        id_panne = prochain_id("Panne", "id_panne", "PANN", 6)
        modifier("UPDATE Voiture SET detection_panne = TRUE WHERE plaque_immatriculation = ?", (plaque,))
        modifier("INSERT INTO Panne (id_panne, cause, statut_panne, date_de_demande, date_de_retour, "
                 "id_garage, plaque_immatriculation) VALUES (?, ?, FALSE, CURRENT_DATE, NULL, ?, ?)",
                 (id_panne, cause, garage, plaque))
        bd.commit()   # les 2 modifications sont validées ensemble
        return f"Panne {id_panne} enregistrée pour {plaque}, envoyée au garage {garage}"

    # ----- Réparer une voiture (UPDATE Voiture + UPDATE Panne) -----
    elif cmd == "REPARER" and n == 2:
        plaque = morceaux[1]
        etat = etat_voiture(plaque)
        if etat is None:
            return "Voiture introuvable"
        if etat == "non":
            return "Cette voiture n'est pas en panne"
        modifier("UPDATE Voiture SET detection_panne = FALSE WHERE plaque_immatriculation = ?", (plaque,))
        # les pannes en cours de cette voiture sont marquées réparées aujourd'hui
        modifier("UPDATE Panne SET statut_panne = TRUE, date_de_retour = CURRENT_DATE "
                 "WHERE plaque_immatriculation = ? AND statut_panne = FALSE", (plaque,))
        bd.commit()
        return "Voiture " + plaque + " réparée"

    # ----- Modifier le niveau de batterie (UPDATE Voiture) -----
    elif cmd == "BATTERIE" and n == 3:
        if not batterie_valide(morceaux[2]):
            return "Batterie invalide (nombre entre 0 et 1)"
        if modifier("UPDATE Voiture SET niveau_batterie = ? WHERE plaque_immatriculation = ?",
                    (float(morceaux[2]), morceaux[1])) == 0:
            bd.rollback()
            return "Voiture introuvable"
        bd.commit()
        return "Batterie de " + morceaux[1] + " mise à " + morceaux[2]

    # ----- Recharger à une station (UPDATE Voiture + INSERT INTO Cherche) -----
    elif cmd == "RECHARGER" and n == 3:
        plaque, station = morceaux[1], morceaux[2]
        if etat_voiture(plaque) is None:
            return "Voiture introuvable"
        if not existe("Station", "id_station", station):
            return "Station introuvable (ex : S00001)"
        modifier("UPDATE Voiture SET niveau_batterie = 1.00 WHERE plaque_immatriculation = ?", (plaque,))
        modifier("INSERT INTO Cherche (id_station, plaque_immatriculation) VALUES (?, ?) "
                 "ON CONFLICT DO NOTHING", (station, plaque))
        bd.commit()
        return f"Voiture {plaque} rechargée à 100 % à la station {station}"

    # ----- Voir toutes les réservations (SELECT) -----
    elif cmd == "VOIR_RES":
        reponse = ""
        for r in lire("SELECT id_res, date_heure_rdv, statut_reservation::text, depart, arrivee, "
                      "id_client, plaque_immatriculation FROM Reservation ORDER BY id_res"):
            reponse += (f"{r[0]} | {str(r[1])[:16]} | {r[2]} | {r[3]} -> {r[4]} | "
                        f"client {r[5]} | {r[6]}\n")
        return reponse if reponse else "Aucune réservation"

    # ----- Réserver un taxi, étape 1 : le serveur propose un prix -----
    elif cmd == "RESERVER" and n == 7:
        client, plaque, date, depart, arrivee, distance = morceaux[1:]
        if not existe("Client", "id_client", client):
            return "Client introuvable (ex : C00000001)"
        etat = etat_voiture(plaque)
        if etat is None:
            return "Voiture introuvable"
        if etat == "oui":
            return "Cette voiture est en panne, choisissez-en une autre"
        try:
            date = datetime.strptime(date, "%Y-%m-%d %H:%M")
        except ValueError:
            return "Date invalide (format AAAA-MM-JJ HH:MM)"
        if not depart or not arrivee or depart == arrivee:
            return "Départ et arrivée doivent être différents"
        try:
            distance = float(distance)
        except ValueError:
            return "Distance invalide"
        if distance <= 0:
            return "La distance doit être positive"
        if q4_reservation_a_cette_date(client, date):     # question 4 du rapport
            return "Le client a déjà une réservation à cette date et heure"
        coef = lire("SELECT COALESCE(S.coef_tarif, C.coef_tarif, 1) FROM Voiture V "
                    "LEFT JOIN SUV S ON S.plaque_immatriculation = V.plaque_immatriculation "
                    "LEFT JOIN Citadine C ON C.plaque_immatriculation = V.plaque_immatriculation "
                    "WHERE V.plaque_immatriculation = ?", (plaque,))[0][0]
        prix = round(distance * TARIF_KM * float(coef), 2)
        session["attente"] = (client, date, depart, arrivee, distance, plaque)
        return (f"PROPOSITION : {depart} -> {arrivee} le {date:%d/%m/%Y à %H:%M} avec {plaque}.\n"
                f"Prix : {prix:.2f} EUR. Confirmer ? (oui/non)")

    # ----- Réserver un taxi, étape 2 : selon la réponse du client -----
    elif cmd == "CONFIRMER" and n == 2:
        if session["attente"] is None:
            return "Aucune réservation en attente"
        client, date, depart, arrivee, distance, plaque = session["attente"]
        session["attente"] = None
        if morceaux[1] != "oui":
            return "Réservation abandonnée"
        id_res = prochain_id("Reservation", "id_res", "RES", 7)
        modifier("INSERT INTO Reservation (id_res, date_heure_rdv, statut_reservation, depart, arrivee, "
                 "distance_km, id_client, plaque_immatriculation) "
                 "VALUES (?, ?, 'Confirmee', ?, ?, ?, ?, ?)",
                 (id_res, date, depart, arrivee, distance, client, plaque))
        bd.commit()
        return f"Réservation {id_res} confirmée avec la voiture {plaque}"

    # ----- Annuler / terminer une réservation (UPDATE Reservation) -----
    elif cmd == "ANNULER" and n == 2:
        return changer_statut(morceaux[1], "Annulee")

    elif cmd == "TERMINER" and n == 2:
        return changer_statut(morceaux[1], "Terminee")

    # ----- Ajouter un client (INSERT INTO Utilisateur + INSERT INTO Client) -----
    elif cmd == "CLIENT" and n == 6:
        nom, prenom, email, telephone, adresse = morceaux[1:]
        if not nom or not prenom or len(nom) > 50 or len(prenom) > 50:
            return "Nom ou prénom invalide"
        if not EMAIL.match(email):
            return "Email invalide"
        if existe("Utilisateur", "email", email):
            return "Cet email est déjà utilisé"
        if not TELEPHONE.match(telephone):
            return "Téléphone invalide (10 chiffres, ex : 0612345678)"
        id_util = prochain_id("Utilisateur", "id_util", "U", 8)
        id_client = prochain_id("Client", "id_client", "C", 8)
        modifier("INSERT INTO Utilisateur (id_util, nom, prenom, email, mdp) "
                 "VALUES (?, ?, ?, ?, 'a_definir')", (id_util, nom, prenom, email))
        modifier("INSERT INTO Client (id_client, numero, adresse, carte_bank, localisation, id_util) "
                 "VALUES (?, ?, ?, NULL, '49.0369, 2.0761', ?)",
                 (id_client, telephone, adresse, id_util))
        bd.commit()
        return f"Client {id_client} créé pour {prenom} {nom}"

    # =======================================================================
    # Les questions SQL du rapport (partie VIII)
    # =======================================================================

    # ----- Q1 : Est-ce que l'utilisateur existe dans la BD ? -----
    elif cmd == "Q1" and n == 2:
        lignes = lire("SELECT * FROM Utilisateur WHERE id_util = ?", (morceaux[1],))
        if not lignes:
            return "Non : l'utilisateur " + morceaux[1] + " n'existe pas"
        u = lignes[0]
        # on n'envoie pas la colonne mdp au client
        return f"Oui : {u[0]} | {u[1]} | {u[2]} | {u[3]}"

    # ----- Q2 : Est-ce que l'utilisateur demande un trajet cohérent ? -----
    elif cmd == "Q2" and n == 2:
        lignes = lire("SELECT depart, arrivee FROM Reservation "
                      "WHERE depart <> arrivee AND id_res = ?", (morceaux[1],))
        if not lignes:
            return "Non : trajet incohérent ou réservation introuvable"
        return f"Oui, trajet cohérent : {lignes[0][0]} -> {lignes[0][1]}"

    # ----- Q3 : Quel est le rôle de l'utilisateur (admin ou client) ? -----
    elif cmd == "Q3" and n == 2:
        lignes = lire("SELECT U.id_util, 'Admin' AS role FROM Utilisateur U "
                      "JOIN Admin A ON U.id_util = A.id_util WHERE U.id_util = ? "
                      "UNION "
                      "SELECT U.id_util, 'Client' AS role FROM Utilisateur U "
                      "JOIN Client C ON U.id_util = C.id_util WHERE U.id_util = ?",
                      (morceaux[1], morceaux[1]))
        if not lignes:
            return "Aucun rôle (utilisateur introuvable)"
        return morceaux[1] + " : " + ", ".join(sorted(l[1] for l in lignes))

    # ----- Q4 : Le client a-t-il déjà une réservation à cette date et heure ? -----
    elif cmd == "Q4" and n == 3:
        try:
            date = datetime.strptime(morceaux[2], "%Y-%m-%d %H:%M")
        except ValueError:
            return "Date invalide (format AAAA-MM-JJ HH:MM)"
        lignes = q4_reservation_a_cette_date(morceaux[1], date)
        if not lignes:
            return "Non, aucune réservation à cette date et heure"
        r = lignes[0]
        return f"Oui : {r[0]} | {str(r[1])[:16]} | {r[2]} | {r[3]} -> {r[4]} | {r[7]}"

    # ----- Q5 : Quel est l'historique des réservations d'un client donné ? -----
    elif cmd == "Q5" and n == 2:
        lignes = lire("SELECT R.id_res, R.date_heure_rdv, R.statut_reservation::text, R.depart, "
                      "R.arrivee, R.distance_km, R.plaque_immatriculation "
                      "FROM Reservation R WHERE R.id_client = ? "
                      "ORDER BY R.date_heure_rdv DESC", (morceaux[1],))
        if not lignes:
            return "Aucune réservation pour ce client"
        reponse = ""
        for r in lignes:
            reponse += f"{r[0]} | {str(r[1])[:16]} | {r[2]} | {r[3]} -> {r[4]} | {r[5]} km | {r[6]}\n"
        return reponse

    # ----- Q6 : Les informations bancaires correspondent-elles au bon compte ? -----
    elif cmd == "Q6" and n == 3:
        if not re.match(r"^[0-9]{16}$", morceaux[2]):
            return "ERREUR : numéro de carte invalide (16 chiffres)"
        lignes = lire("SELECT id_client, carte_bank FROM Client "
                      "WHERE id_client = ? AND carte_bank = ?", (morceaux[1], morceaux[2]))
        if not lignes:
            return "Non : la carte ne correspond pas à ce client"
        return "Oui : la carte correspond au client " + morceaux[1]

    # ----- Q7 : Quelles sont les réservations annulées et par qui ? -----
    elif cmd == "Q7":
        lignes = lire("SELECT R.id_res, R.date_heure_rdv, U.nom, U.prenom "
                      "FROM Reservation R "
                      "JOIN Client C ON R.id_client = C.id_client "
                      "JOIN Utilisateur U ON C.id_util = U.id_util "
                      "WHERE R.statut_reservation = 'Annulee'")
        if not lignes:
            return "Aucune réservation annulée"
        reponse = ""
        for r in lignes:
            reponse += f"{r[0]} | {str(r[1])[:16]} | {r[2]} {r[3]}\n"
        return reponse

    # ----- Q8 : Y a-t-il une voiture (citadine / SUV) disponible et sans panne ? -----
    elif cmd == "Q8":
        lignes = lire("SELECT V.plaque_immatriculation, V.nom_modele, "
                      "V.niveau_batterie * 100 AS batterie_pourcentage, "
                      "CASE WHEN S.id_SUV IS NOT NULL THEN 'SUV' "
                      "     WHEN C.id_cita IS NOT NULL THEN 'Citadine' END AS categorie "
                      "FROM Voiture V "
                      "LEFT JOIN SUV S ON V.plaque_immatriculation = S.plaque_immatriculation "
                      "LEFT JOIN Citadine C ON V.plaque_immatriculation = C.plaque_immatriculation "
                      "WHERE V.detection_panne = FALSE AND V.niveau_batterie > 0")
        if not lignes:
            return "Aucune voiture disponible"
        reponse = ""
        for v in lignes:
            reponse += f"{v[0]} | {v[1]} | {v[2]} % | {v[3] or 'Autre'}\n"
        return reponse

    # ----- Q9 : Quel est le niveau de batterie actuel du véhicule sélectionné ? -----
    elif cmd == "Q9" and n == 2:
        lignes = lire("SELECT plaque_immatriculation, nom_modele, "
                      "niveau_batterie * 100 AS batterie_pourcentage "
                      "FROM Voiture WHERE plaque_immatriculation = ?", (morceaux[1],))
        if not lignes:
            return "Voiture introuvable"
        v = lignes[0]
        return f"{v[0]} | {v[1]} | batterie : {v[2]} %"

    # ----- Q10 : Dans quel garage la panne du véhicule est-elle traitée ? -----
    # (corrigée : la panne est maintenant reliée directement à la voiture)
    elif cmd == "Q10" and n == 2:
        lignes = lire("SELECT V.plaque_immatriculation, V.nom_modele, P.id_panne, P.cause, "
                      "P.statut_panne, G.id_garage, G.adresse "
                      "FROM Voiture V "
                      "JOIN Panne P ON V.plaque_immatriculation = P.plaque_immatriculation "
                      "JOIN Garage G ON P.id_garage = G.id_garage "
                      "WHERE V.plaque_immatriculation = ? AND V.detection_panne = TRUE "
                      "ORDER BY P.date_de_demande DESC", (morceaux[1],))
        if not lignes:
            return "Aucune panne en cours pour cette voiture"
        reponse = ""
        for r in lignes:
            reponse += f"{r[0]} | {r[1]} | {r[2]} | {r[3]} | garage {r[5]} ({r[6]})\n"
        return reponse

    # ----- Q11 (GROUP BY + agrégats) : nombre de réservations et km par client -----
    elif cmd == "Q11":
        lignes = lire("SELECT U.nom, U.prenom, COUNT(R.id_res) AS nb_reservations, "
                      "SUM(R.distance_km) AS km_total "
                      "FROM Client C "
                      "JOIN Utilisateur U ON U.id_util = C.id_util "
                      "LEFT JOIN Reservation R ON R.id_client = C.id_client "
                      "GROUP BY U.nom, U.prenom "
                      "ORDER BY nb_reservations DESC")
        reponse = ""
        for r in lignes:
            reponse += f"{r[0]} {r[1]} | {r[2]} réservation(s) | {r[3] or 0} km\n"
        return reponse

    # ----- Q12 (requête imbriquée) : voitures jamais réservées -----
    elif cmd == "Q12":
        lignes = lire("SELECT plaque_immatriculation, nom_modele FROM Voiture "
                      "WHERE plaque_immatriculation NOT IN "
                      "(SELECT plaque_immatriculation FROM Reservation)")
        if not lignes:
            return "Toutes les voitures ont déjà été réservées"
        reponse = ""
        for v in lignes:
            reponse += f"{v[0]} | {v[1]}\n"
        return reponse

    # ----- Q13 (imbriquée + agrégat) : voitures dont la batterie dépasse la moyenne -----
    elif cmd == "Q13":
        lignes = lire("SELECT plaque_immatriculation, nom_modele, niveau_batterie FROM Voiture "
                      "WHERE niveau_batterie > (SELECT AVG(niveau_batterie) FROM Voiture) "
                      "ORDER BY niveau_batterie DESC")
        if not lignes:
            return "Aucune voiture au-dessus de la moyenne"
        reponse = ""
        for v in lignes:
            reponse += f"{v[0]} | {v[1]} | batterie {v[2]}\n"
        return reponse

    else:
        return "ERREUR : nombre de valeurs incorrect pour la commande " + cmd


def traiter(texte, session):
    # Si la base refuse une valeur, on annule tout et on prévient le client
    try:
        return commande(texte, session)
    except Exception as e:
        bd.rollback()
        trace("BD", f"erreur SQL : {e}")
        return "Erreur : la base de données a refusé cette demande"


# ---------------------------------------------------------------------------
# Partie réseau
# ---------------------------------------------------------------------------
def envoyer(client, reponse):
    # Une réponse = une ou plusieurs lignes, puis une ligne "FIN" qui marque sa fin
    client.sendall((reponse.rstrip("\n") + "\nFIN\n").encode("utf-8"))


def vider_et_fermer(client):
    # Lit et jette ce que le client envoie encore, pour que notre message d'erreur
    # lui parvienne avant la fermeture (sinon le système coupe la connexion brutalement)
    try:
        client.shutdown(socket.SHUT_WR)
        client.settimeout(1)
        while client.recv(4096):
            pass
    except OSError:
        pass


def gerer_client(client, qui):
    session = {"attente": None}   # nouveau client : rien en mémoire
    tampon = b""
    client.settimeout(DELAI_CLIENT)
    while True:
        donnees = client.recv(1024)
        if not donnees:
            trace(qui, "le client a fermé la connexion")
            return
        tampon += donnees

        # Un message se termine par '\n' : on traite chaque ligne complète
        # (un recv peut contenir un morceau de message ou plusieurs messages)
        while b"\n" in tampon:
            ligne, tampon = tampon.split(b"\n", 1)
            if len(ligne) > TAILLE_MAX:
                trace(qui, f"[SECURITE] message trop long ({len(ligne)} octets) : rejeté")
                envoyer(client, f"ERREUR : message trop long (max {TAILLE_MAX} octets)")
                continue
            texte = ligne.decode("utf-8", errors="replace").strip()
            if not texte:
                continue
            trace(qui, "<- " + texte)
            reponse = traiter(texte, session)
            if reponse.startswith("ERREUR"):
                trace(qui, "[REJET] " + reponse)
            else:
                nb = reponse.rstrip("\n").count("\n") + 1
                trace(qui, f"-> {reponse.splitlines()[0][:60]}" + (f" (+{nb - 1} lignes)" if nb > 1 else ""))
            envoyer(client, reponse)
            if texte == "QUIT":
                trace(qui, "fin d'échange demandée par le client (QUIT)")
                return

        # Message sans fin de ligne qui dépasse la taille max : tentative de débordement
        if len(tampon) > TAILLE_MAX:
            trace(qui, f"[SECURITE] plus de {TAILLE_MAX} octets sans fin de ligne : connexion fermée")
            envoyer(client, f"ERREUR : message trop long (max {TAILLE_MAX} octets), connexion fermée")
            vider_et_fermer(client)
            return


serveur = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
serveur.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)

try:
    serveur.bind((ADRESSE_ECOUTE, PORT))
except OSError as e:
    if e.errno == errno.EADDRINUSE:
        print(f"Erreur : le port {PORT} est déjà utilisé (un autre serveur est-il lancé ?). "
              f"Choisissez un autre port : python3 serveur.py <port>")
    elif e.errno == errno.EADDRNOTAVAIL:
        print(f"Erreur : l'adresse « {ADRESSE_ECOUTE} » n'appartient pas à cette machine")
    elif e.errno == errno.EACCES:
        print(f"Erreur : port {PORT} réservé (ports < 1024 interdits sans droits administrateur)")
    else:
        print(f"Erreur : impossible d'ouvrir le port {PORT} : {e.strerror}")
    sys.exit(1)
except socket.gaierror:
    print(f"Erreur : adresse d'écoute invalide « {ADRESSE_ECOUTE} »")
    sys.exit(1)

serveur.listen(5)
trace("SERVEUR", f"en attente sur le port {PORT} (TCP), adresse {ADRESSE_ECOUTE or 'toutes les interfaces'}")

try:
    while True:
        client, adresse = serveur.accept()
        qui = f"{adresse[0]}:{adresse[1]}"
        trace(qui, "client connecté")
        with client:
            try:
                gerer_client(client, qui)
            except socket.timeout:
                trace(qui, f"client inactif depuis {DELAI_CLIENT} s : connexion fermée")
                try:
                    envoyer(client, f"ERREUR : aucune activité depuis {DELAI_CLIENT} s, connexion fermée")
                except OSError:
                    pass
            except (ConnectionResetError, BrokenPipeError):
                trace(qui, "connexion coupée brutalement par le client")
            except OSError as e:
                trace(qui, f"erreur réseau : {e}")
        trace(qui, "client déconnecté, en attente du suivant")

except KeyboardInterrupt:
    trace("SERVEUR", "arrêt demandé (Ctrl+C)")
finally:
    serveur.close()
    bd.close()
