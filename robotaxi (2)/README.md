# RoboTaxi : sites web (client et réseau)

Projet SAÉ BD & Réseau, L3-I CY Cergy Paris Université 2026-2027 (Thenuxshan, Thomas, Nidhal).

Deux sites en PHP qui utilisent la même base PostgreSQL `robotaxi` (script `robotaxi.sql`) :

- **site client** (`client/`) : un client crée son compte, se connecte, réserve un taxi, voit et annule ses réservations ;
- **site réseau** (`reseau/`) : un administrateur gère les voitures, les pannes, les réservations, les stations et garages, et peut lancer les 13 requêtes du rapport.

## Installer et lancer

**En ligne** : le site et la base PostgreSQL sont hébergés chez alwaysdata. Il suffit d'ouvrir
<https://nidhal-ouardani.alwaysdata.net> (rien à installer).

- Serveur PostgreSQL : `postgresql-nidhal-ouardani.alwaysdata.net`, port 5432
- Base : `nidhal-ouardani_robotaxi`, utilisateur : `nidhal-ouardani`
- Ces paramètres sont déjà écrits dans `commun/connexion_bd.php` et dans `serveur.py` (partie réseau) :
  le site et le serveur réseau utilisent la même base, donc les mêmes données.

**Sur un PC** (même base en ligne, il faut seulement PHP avec l'extension `pdo_pgsql`) :

```bash
cd sites_web
php -S localhost:8000
```

Puis ouvrir <http://localhost:8000>. Sous Windows, activer `extension=pdo_pgsql` dans `php.ini`.

Au premier chargement d'une page, `commun/connexion_bd.php` :
1. se connecte à la base PostgreSQL ;
2. si les tables n'existent pas encore, exécute `bd/robotaxi.sql` (13 tables + jeu de test).

Ensuite la base est simplement réutilisée : les modifications sont conservées. Pour **remettre la base à zéro** (avant une démo, par exemple) :

```bash
psql -h postgresql-nidhal-ouardani.alwaysdata.net -U nidhal-ouardani -d nidhal-ouardani_robotaxi -f bd/robotaxi.sql
```

Pour utiliser un PostgreSQL installé sur le PC à la place, changer dans `commun/connexion_bd.php` :
`$hote = 'localhost'`, `$nom_base = 'robotaxi'`, `$utilisateur = 'postgres'` et le mot de passe choisi à l'installation (la base `robotaxi` est alors créée automatiquement).

## Comptes de test

| Site | Email | Mot de passe | Clé admin |
|---|---|---|---|
| client | lucas.martin@example.com | hash001 | |
| client | emma.bernard@example.com | hash002 | |
| client | thomas.lenglin@example.com | motdepasse1234 | |
| réseau | thenuxshan.anurajan@example.com | motdepasse4321 | ADM-SEC-998 |
| réseau | lucas.martin@example.com | hash001 | CLE_ADMIN_001 |

Pour confirmer une réservation, il faut retaper la carte enregistrée du client (ex : 1234567812345678 pour Lucas, 2345678923456789 pour Emma).

## Organisation des fichiers

```
sites_web/
├── index.php               page de choix entre les deux sites
├── README.md
├── bd/
│   ├── robotaxi.sql        script de la base (tables + jeu de test), exécuté au premier lancement
│   └── requetes.sql        les 13 requêtes SELECT du rapport
├── commun/
│   ├── connexion_bd.php    connexion PDO à PostgreSQL (crée les tables au 1er lancement) + session_start()
│   └── fonctions.php       petites fonctions communes (prix, identifiants, affichage, mot de passe)
├── style/
│   └── style.css
├── client/                 SITE CLIENT
│   ├── haut.php, bas.php   en-tête (menu) et pied de page
│   ├── index.php           accueil : voitures disponibles (Q8)
│   ├── connexion.php       connexion (email + mot de passe)
│   ├── inscription.php     création de compte (INSERT Utilisateur + Client)
│   ├── reserver.php        réservation en 2 étapes : prix puis confirmation (Q4, Q6, INSERT Reservation)
│   ├── mes_reservations.php historique (Q5) et annulation (UPDATE)
│   ├── profil.php          téléphone, adresse, carte, mot de passe (UPDATE)
│   └── deconnexion.php
└── reseau/                 SITE RÉSEAU (administrateurs)
    ├── haut.php, bas.php   en-tête (menu de gauche) et pied de page
    ├── connexion.php       connexion (email + mot de passe + clé admin)
    ├── index.php           tableau de bord (COUNT, AVG, GROUP BY)
    ├── voitures.php        liste + ajout (INSERT Voiture + SUV ou Citadine + Gere)
    ├── voiture.php         fiche : batterie (UPDATE), recharge (UPDATE + INSERT Cherche), suppression (DELETE)
    ├── pannes.php          signaler (UPDATE + INSERT Panne + INSERT Localise), réparer (UPDATE)
    ├── reservations.php    terminer / annuler (UPDATE), filtre par statut (Q7)
    ├── clients.php         réservations et km par client (Q11, GROUP BY)
    ├── stations_garages.php stations et garages (INSERT)
    ├── requetes.php        les 13 requêtes de requetes.sql
    └── deconnexion.php
```

Chaque page suit le même schéma : on inclut `connexion_bd.php` et `fonctions.php`, on vérifie que l'utilisateur est connecté, on traite le formulaire envoyé (`$_POST`), puis on affiche la page.

## Ce que demande le sujet

- **Modification de la base** : INSERT (inscription, réservation, voiture, panne, station, garage), UPDATE (annulation, profil, batterie, recharge, réparation, statut), DELETE (suppression d'une voiture sans historique). Les modifications liées sont faites dans une transaction (`beginTransaction` / `commit` / `rollBack`).
- **Extraction de données** : les 13 requêtes du rapport (page « Requêtes du rapport »), requêtes imbriquées (Q12, Q13, voitures en panne sans garage), agrégats et GROUP BY (tableau de bord, Q11).
- **Utilisateurs et authentification** : table `Utilisateur`, sessions PHP (`$_SESSION`), mots de passe hachés avec `password_hash` / `password_verify`. Les mots de passe en clair du jeu de test sont acceptés une fois, puis remplacés automatiquement par leur version hachée.
- **Sécurité** : requêtes préparées (`prepare` / `execute`) contre les injections SQL, `htmlspecialchars` (fonction `protege`) contre l'injection de HTML, pages protégées par la session.

## Compatibilité avec la partie réseau

Les sites et `serveur.py` peuvent tourner en même temps sur la même base :

- même prix : distance × 1,50 € × coefficient de la voiture (SUV ou Citadine) ;
- mêmes identifiants : RES + 7 chiffres, PANN + 6, U + 8, C + 8 (fonction `nouvel_id`, copie de `prochain_id` de serveur.py) ;
- même déroulé de réservation : proposition de prix puis confirmation (comme RESERVER puis CONFIRMER) ;
- même logique de panne et de réparation que les commandes PANNE et REPARER.

Quand le compte rendu et le zip ne disent pas la même chose, c'est le zip qui est suivi : la table Panne contient `plaque_immatriculation`, les statuts de réservation sont `Confirmee`, `Terminee` et `Annulee`.

Dans la page des requêtes, Q1 affiche `id_util, nom, prenom, email` au lieu de `SELECT *`, pour ne pas montrer les mots de passe.
