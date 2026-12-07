#define _DEFAULT_SOURCE   // fonctions réseau POSIX (getaddrinfo...) même en mode C strict
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <ctype.h>
#include <errno.h>
#include <signal.h>
#include <unistd.h>
#include <sys/socket.h>
#include <sys/time.h>
#include <netinet/in.h>   // struct sockaddr_in (nécessaire sur Android / Termux)
#include <arpa/inet.h>    // htons
#include <netdb.h>

/*
 * Client Robotaxi (C)
 *
 * Utilisation : ./client <adresse_ip_ou_nom> [port] [-v]
 *      port par défaut : 5555        -v : affiche les traces de débogage
 *
 * PROTOCOLE (TCP)
 *   Client -> Serveur : une ligne terminée par '\n' :  COMMANDE;valeur1;valeur2;...
 *   Serveur -> Client : une ou plusieurs lignes, puis une ligne "FIN"
 *   1. commandes du menu   2. QUIT : fin propre de l'échange
 */

#define PORT_DEFAUT "5555"
#define DELAI_CONNEXION 5      // secondes max pour se connecter
#define DELAI_REPONSE 15       // secondes max pour recevoir une réponse du serveur

int trace = 0;          // 1 si l'option -v est donnée
int fin_saisie = 0;     // 1 si l'utilisateur a fermé la saisie (Ctrl+D)

/* ------------------------------------------------------------------ */
/* Vérification des données AVANT de les envoyer au serveur           */
/* ------------------------------------------------------------------ */

int valide_plaque(const char *s) {          // format AA-123-BB
    if (strlen(s) != 9) return 0;
    for (int i = 0; i < 9; i++) {
        if ((i == 2 || i == 6) && s[i] != '-') return 0;
        if ((i < 2 || i > 6) && !isupper((unsigned char)s[i])) return 0;
        if (i > 2 && i < 6 && !isdigit((unsigned char)s[i])) return 0;
    }
    return 1;
}

int valide_batterie(const char *s) {        // nombre entre 0 et 1
    char *fin;
    double x = strtod(s, &fin);
    return fin != s && *fin == '\0' && x >= 0 && x <= 1;
}

int valide_distance(const char *s) {        // nombre > 0
    char *fin;
    double x = strtod(s, &fin);
    return fin != s && *fin == '\0' && x > 0 && x <= 10000;
}

int valide_date(const char *s) {            // AAAA-MM-JJ HH:MM
    int a, m, j, h, mi;
    char reste;
    if (strlen(s) != 16) return 0;
    if (sscanf(s, "%4d-%2d-%2d %2d:%2d%c", &a, &m, &j, &h, &mi, &reste) != 5) return 0;
    return a >= 2000 && m >= 1 && m <= 12 && j >= 1 && j <= 31 && h <= 23 && mi <= 59;
}

int valide_id(const char *s) {              // ex : C00000001, RES0000001, G00001
    size_t n = strlen(s);
    if (n < 1 || n > 10) return 0;
    for (size_t i = 0; i < n; i++)
        if (!isalnum((unsigned char)s[i]) && s[i] != '-') return 0;
    return 1;
}

int que_des_chiffres(const char *s, size_t longueur) {
    if (strlen(s) != longueur) return 0;
    for (size_t i = 0; i < longueur; i++)
        if (!isdigit((unsigned char)s[i])) return 0;
    return 1;
}

int valide_telephone(const char *s) { return que_des_chiffres(s, 10) && s[0] == '0' && s[1] != '0'; }
int valide_carte(const char *s)     { return que_des_chiffres(s, 16); }
int valide_texte(const char *s)     { return strlen(s) > 0; }
int valide_oui_non(const char *s)   { return strcmp(s, "oui") == 0 || strcmp(s, "non") == 0; }

int valide_email(const char *s) {
    const char *arobase = strchr(s, '@');
    return arobase != NULL && arobase != s && strchr(arobase, '.') != NULL;
}

/* ------------------------------------------------------------------ */
/* Saisie                                                              */
/* ------------------------------------------------------------------ */

// Pose une question et lit la réponse (les espaces sont acceptés)
void lire(const char *question, char *reponse) {
    printf("%s", question);
    if (scanf(" %99[^\n]", reponse) != 1) {
        reponse[0] = '\0';
        fin_saisie = 1;
    }
}

// Redemande tant que la réponse n'est pas valide
void lire_valide(const char *question, char *reponse,
                 int (*valide)(const char *), const char *erreur) {
    while (1) {
        lire(question, reponse);
        if (fin_saisie) return;
        if (strchr(reponse, ';') != NULL)
            printf("Erreur : le caractère ';' est interdit (il sépare les valeurs du protocole).\n");
        else if (!valide(reponse))
            printf("Erreur : %s\n", erreur);
        else
            return;
    }
}

/* ------------------------------------------------------------------ */
/* Réseau                                                              */
/* ------------------------------------------------------------------ */

// Envoie un message au serveur puis attend sa réponse complète (jusqu'à la ligne "FIN").
// Retourne 0 si tout va bien, -1 si la connexion est perdue (le client doit s'arrêter).
int echanger(int sock, const char *message, char *reponse, int taille) {

    char ligne[1100];
    snprintf(ligne, sizeof(ligne), "%s\n", message);   // '\n' = fin du message

    if (trace) fprintf(stderr, "[TRACE] envoi (%zu octets) : %s\n", strlen(ligne), message);

    if (send(sock, ligne, strlen(ligne), 0) < 0) {
        if (errno == EPIPE || errno == ECONNRESET)
            printf("Erreur : le serveur a fermé la connexion.\n");
        else
            printf("Erreur d'envoi : %s\n", strerror(errno));
        return -1;
    }

    // La réponse peut arriver en plusieurs morceaux : on lit jusqu'à la ligne "FIN"
    int total = 0;
    while (1) {
        if (total >= taille - 1) {
            printf("Attention : réponse trop longue, affichage tronqué.\n");
            break;
        }
        int n = recv(sock, reponse + total, taille - 1 - total, 0);
        if (n < 0 && (errno == EAGAIN || errno == EWOULDBLOCK)) {
            printf("Erreur : le serveur met trop de temps à répondre (plus de %d s). "
                   "Connexion fermée.\n", DELAI_REPONSE);
            return -1;
        }
        if (n < 0) {
            printf("Erreur de réception : %s\n", strerror(errno));
            return -1;
        }
        if (n == 0) {
            printf("Erreur : le serveur s'est déconnecté.\n");
            return -1;
        }
        total += n;
        reponse[total] = '\0';
        if (trace) fprintf(stderr, "[TRACE] reçu %d octets (total %d)\n", n, total);

        // Fin de la réponse : une ligne "FIN" (ou "FIN\r" si tapée sous Windows)
        char *f;
        if (strncmp(reponse, "FIN\n", 4) == 0 || strncmp(reponse, "FIN\r\n", 5) == 0)
            f = reponse;
        else if ((f = strstr(reponse, "\nFIN\n")) != NULL || (f = strstr(reponse, "\nFIN\r\n")) != NULL)
            f++;
        else
            continue;
        *f = '\0';                              // on retire "FIN" de l'affichage
        break;
    }
    return 0;
}

// Résout le nom / l'adresse et se connecte. Affiche une erreur explicite en cas d'échec.
int se_connecter(const char *hote, const char *port) {

    struct addrinfo indices = {0}, *res;
    indices.ai_family = AF_INET;
    indices.ai_socktype = SOCK_STREAM;

    int err = getaddrinfo(hote, port, &indices, &res);
    if (err != 0) {
        if (err == EAI_NONAME || err == EAI_AGAIN
#ifdef EAI_NODATA
            || err == EAI_NODATA
#endif
           )
            printf("Erreur : adresse « %s » introuvable (nom non résolu par le DNS ou IP mal écrite).\n", hote);
        else
            printf("Erreur : adresse « %s » invalide (%s).\n", hote, gai_strerror(err));
        return -1;
    }

    int sock = socket(res->ai_family, res->ai_socktype, res->ai_protocol);
    if (sock < 0) {
        printf("Erreur : création de la socket impossible (%s).\n", strerror(errno));
        freeaddrinfo(res);
        return -1;
    }

    // Délais : connexion (envoi) et réponse du serveur (réception)
    struct timeval t_cnx = {DELAI_CONNEXION, 0}, t_rep = {DELAI_REPONSE, 0};
    setsockopt(sock, SOL_SOCKET, SO_SNDTIMEO, &t_cnx, sizeof(t_cnx));
    setsockopt(sock, SOL_SOCKET, SO_RCVTIMEO, &t_rep, sizeof(t_rep));

    if (trace) {
        char ip[INET_ADDRSTRLEN];
        inet_ntop(AF_INET, &((struct sockaddr_in *)res->ai_addr)->sin_addr, ip, sizeof(ip));
        fprintf(stderr, "[TRACE] connexion TCP vers %s (%s) port %s...\n", hote, ip, port);
    }

    if (connect(sock, res->ai_addr, res->ai_addrlen) < 0) {
        switch (errno) {
            case ECONNREFUSED:
                printf("Erreur : le port %s n'est pas ouvert sur %s (le serveur est-il lancé ?).\n", port, hote);
                break;
            case EINPROGRESS: case ETIMEDOUT: case EAGAIN:
                printf("Erreur : %s injoignable (aucune réponse en %d s). Vérifiez l'IP et le Wi-Fi.\n",
                       hote, DELAI_CONNEXION);
                break;
            case ENETUNREACH:
                printf("Erreur : réseau injoignable (êtes-vous connecté au Wi-Fi ?).\n");
                break;
            case EHOSTUNREACH:
                printf("Erreur : la machine %s est injoignable.\n", hote);
                break;
            default:
                printf("Erreur de connexion : %s\n", strerror(errno));
        }
        close(sock);
        freeaddrinfo(res);
        return -1;
    }
    freeaddrinfo(res);
    return sock;
}

/* ------------------------------------------------------------------ */

int main(int argc, char *argv[]) {

    // Lecture des paramètres : ./client <adresse> [port] [-v]
    const char *hote = NULL, *port = PORT_DEFAUT;
    for (int i = 1; i < argc; i++) {
        if (strcmp(argv[i], "-v") == 0) trace = 1;
        else if (hote == NULL) hote = argv[i];
        else port = argv[i];
    }
    if (hote == NULL) {
        printf("Utilisation : %s <adresse_ip_ou_nom> [port] [-v]\n", argv[0]);
        printf("  port par défaut : %s     -v : traces de débogage\n", PORT_DEFAUT);
        return 1;
    }
    char *fin;
    long p = strtol(port, &fin, 10);
    if (*fin != '\0' || p < 1 || p > 65535) {
        printf("Erreur : port invalide « %s » (nombre attendu entre 1 et 65535).\n", port);
        return 1;
    }

    // Si le serveur coupe la connexion, send() renvoie une erreur au lieu de tuer le programme
    signal(SIGPIPE, SIG_IGN);

    int sock = se_connecter(hote, port);
    if (sock < 0)
        return 1;

    printf("Connecté au serveur %s:%s !\n", hote, port);

    char buffer[8192];
    char choix;
    char message[1024];
    char v1[100], v2[100], v3[100], v4[100], v5[100], v6[100];

    // ----- Menu -----
    while (1) {

        printf("\n===== MENU ROBOTAXI =====\n");
        printf("--- Voitures ---\n");
        printf("A - Voir toutes les voitures\n");
        printf("B - Ajouter une voiture\n");
        printf("C - Signaler une panne\n");
        printf("D - Modifier la batterie d'une voiture\n");
        printf("E - Réparer une voiture\n");
        printf("F - Recharger une voiture à une station\n");
        printf("--- Réservations ---\n");
        printf("G - Voir toutes les réservations\n");
        printf("H - Réserver un taxi\n");
        printf("I - Annuler une réservation\n");
        printf("J - Terminer une réservation\n");
        printf("--- Clients ---\n");
        printf("K - Ajouter un client\n");
        printf("--- Questions du rapport ---\n");
        printf("L - Q1  L'utilisateur existe-t-il ?\n");
        printf("M - Q2  Le trajet d'une réservation est-il cohérent ?\n");
        printf("N - Q3  Quel est le rôle de l'utilisateur ?\n");
        printf("O - Q4  Le client a-t-il une réservation à cette date ?\n");
        printf("P - Q5  Historique des réservations d'un client\n");
        printf("R - Q6  La carte bancaire correspond-elle au client ?\n");
        printf("S - Q7  Réservations annulées et par qui\n");
        printf("T - Q8  Voitures disponibles et sans panne\n");
        printf("U - Q9  Niveau de batterie d'une voiture\n");
        printf("V - Q10 Garage qui traite la panne d'une voiture\n");
        printf("W - Q11 Nombre de réservations et km par client\n");
        printf("X - Q12 Voitures jamais réservées\n");
        printf("Y - Q13 Voitures avec une batterie au-dessus de la moyenne\n");
        printf("Q - Quitter\n");

        printf("Votre choix : ");
        if (scanf(" %c", &choix) != 1)
            choix = 'Q';                        // fin de la saisie (Ctrl+D) : on quitte

        switch (choix) {

            case 'A': case 'a':
                snprintf(message, sizeof(message), "VOIR");
                break;

            case 'B': case 'b':
                lire_valide("Plaque (ex : GG-999-ZZ) : ", v1, valide_plaque, "format attendu AA-123-BB (majuscules)");
                lire_valide("Niveau de batterie (entre 0 et 1, ex : 0.75) : ", v2, valide_batterie, "nombre entre 0 et 1");
                snprintf(message, sizeof(message), "AJOUTER;%s;%s", v1, v2);
                break;

            case 'C': case 'c':
                lire_valide("Plaque (ex : AA-101-BB) : ", v1, valide_plaque, "format attendu AA-123-BB (majuscules)");
                lire_valide("Description de la panne : ", v2, valide_texte, "description vide");
                lire_valide("Garage (ex : G00001) : ", v3, valide_id, "identifiant invalide");
                snprintf(message, sizeof(message), "PANNE;%s;%s;%s", v1, v2, v3);
                break;

            case 'D': case 'd':
                lire_valide("Plaque (ex : AA-101-BB) : ", v1, valide_plaque, "format attendu AA-123-BB (majuscules)");
                lire_valide("Nouveau niveau de batterie (entre 0 et 1) : ", v2, valide_batterie, "nombre entre 0 et 1");
                snprintf(message, sizeof(message), "BATTERIE;%s;%s", v1, v2);
                break;

            case 'E': case 'e':
                lire_valide("Plaque de la voiture réparée : ", v1, valide_plaque, "format attendu AA-123-BB (majuscules)");
                snprintf(message, sizeof(message), "REPARER;%s", v1);
                break;

            case 'F': case 'f':
                lire_valide("Plaque (ex : AA-101-BB) : ", v1, valide_plaque, "format attendu AA-123-BB (majuscules)");
                lire_valide("Station (ex : S00001) : ", v2, valide_id, "identifiant invalide");
                snprintf(message, sizeof(message), "RECHARGER;%s;%s", v1, v2);
                break;

            case 'G': case 'g':
                snprintf(message, sizeof(message), "VOIR_RES");
                break;

            case 'H': case 'h':
                lire_valide("Identifiant client (ex : C00000001) : ", v1, valide_id, "identifiant invalide");
                lire_valide("Plaque de la voiture (ex : GG-404-HH) : ", v2, valide_plaque, "format attendu AA-123-BB (majuscules)");
                lire_valide("Date et heure (AAAA-MM-JJ HH:MM) : ", v3, valide_date, "format attendu AAAA-MM-JJ HH:MM");
                lire_valide("Départ : ", v4, valide_texte, "départ vide");
                lire_valide("Arrivée : ", v5, valide_texte, "arrivée vide");
                lire_valide("Distance en km : ", v6, valide_distance, "nombre positif attendu");
                snprintf(message, sizeof(message), "RESERVER;%s;%s;%s;%s;%s;%s",
                         v1, v2, v3, v4, v5, v6);
                break;

            case 'I': case 'i':
                lire_valide("Numéro de réservation (ex : RES0000001) : ", v1, valide_id, "identifiant invalide");
                snprintf(message, sizeof(message), "ANNULER;%s", v1);
                break;

            case 'J': case 'j':
                lire_valide("Numéro de réservation (ex : RES0000001) : ", v1, valide_id, "identifiant invalide");
                snprintf(message, sizeof(message), "TERMINER;%s", v1);
                break;

            case 'K': case 'k':
                lire_valide("Nom : ", v1, valide_texte, "nom vide");
                lire_valide("Prénom : ", v2, valide_texte, "prénom vide");
                lire_valide("Email : ", v3, valide_email, "email invalide (ex : nom@exemple.com)");
                lire_valide("Téléphone (ex : 0612345678) : ", v4, valide_telephone, "10 chiffres commençant par 0");
                lire_valide("Adresse : ", v5, valide_texte, "adresse vide");
                snprintf(message, sizeof(message), "CLIENT;%s;%s;%s;%s;%s",
                         v1, v2, v3, v4, v5);
                break;

            case 'L': case 'l':
                lire_valide("Identifiant utilisateur (ex : U00000001) : ", v1, valide_id, "identifiant invalide");
                snprintf(message, sizeof(message), "Q1;%s", v1);
                break;

            case 'M': case 'm':
                lire_valide("Numéro de réservation (ex : RES0000001) : ", v1, valide_id, "identifiant invalide");
                snprintf(message, sizeof(message), "Q2;%s", v1);
                break;

            case 'N': case 'n':
                lire_valide("Identifiant utilisateur (ex : U00000001) : ", v1, valide_id, "identifiant invalide");
                snprintf(message, sizeof(message), "Q3;%s", v1);
                break;

            case 'O': case 'o':
                lire_valide("Identifiant client (ex : C00000001) : ", v1, valide_id, "identifiant invalide");
                lire_valide("Date et heure (AAAA-MM-JJ HH:MM) : ", v2, valide_date, "format attendu AAAA-MM-JJ HH:MM");
                snprintf(message, sizeof(message), "Q4;%s;%s", v1, v2);
                break;

            case 'P': case 'p':
                lire_valide("Identifiant client (ex : C00000001) : ", v1, valide_id, "identifiant invalide");
                snprintf(message, sizeof(message), "Q5;%s", v1);
                break;

            case 'R': case 'r':
                lire_valide("Identifiant client (ex : C00000001) : ", v1, valide_id, "identifiant invalide");
                lire_valide("Numéro de carte (16 chiffres) : ", v2, valide_carte, "16 chiffres attendus");
                snprintf(message, sizeof(message), "Q6;%s;%s", v1, v2);
                break;

            case 'S': case 's':
                snprintf(message, sizeof(message), "Q7");
                break;

            case 'T': case 't':
                snprintf(message, sizeof(message), "Q8");
                break;

            case 'U': case 'u':
                lire_valide("Plaque (ex : AA-101-BB) : ", v1, valide_plaque, "format attendu AA-123-BB (majuscules)");
                snprintf(message, sizeof(message), "Q9;%s", v1);
                break;

            case 'V': case 'v':
                lire_valide("Plaque (ex : EE-303-FF) : ", v1, valide_plaque, "format attendu AA-123-BB (majuscules)");
                snprintf(message, sizeof(message), "Q10;%s", v1);
                break;

            case 'W': case 'w':
                snprintf(message, sizeof(message), "Q11");
                break;

            case 'X': case 'x':
                snprintf(message, sizeof(message), "Q12");
                break;

            case 'Y': case 'y':
                snprintf(message, sizeof(message), "Q13");
                break;

            case 'Q': case 'q':
                // ----- Fin propre : on prévient le serveur avant de fermer -----
                if (echanger(sock, "QUIT", buffer, sizeof(buffer)) == 0)
                    printf("Réponse du serveur : %s", buffer);
                printf("Déconnexion...\n");
                close(sock);
                return 0;

            default:
                printf("Erreur : choix invalide !\n");
                continue;
        }

        if (fin_saisie) {                       // Ctrl+D pendant une saisie : on quitte proprement
            if (echanger(sock, "QUIT", buffer, sizeof(buffer)) == 0)
                printf("\nRéponse du serveur : %s", buffer);
            close(sock);
            return 0;
        }

        // Envoyer le message et afficher la réponse
        if (echanger(sock, message, buffer, sizeof(buffer)) < 0)
            break;

        printf("Réponse du serveur :\n%s", buffer);

        // Réservation : le serveur propose un prix, la suite dépend de la réponse du client
        if (strncmp(buffer, "PROPOSITION", 11) == 0) {
            lire_valide("Votre réponse (oui/non) : ", v1, valide_oui_non, "répondez oui ou non");
            snprintf(message, sizeof(message), "CONFIRMER;%s", fin_saisie ? "non" : v1);
            if (echanger(sock, message, buffer, sizeof(buffer)) < 0)
                break;
            printf("Réponse du serveur :\n%s", buffer);
        }
    }

    close(sock);
    return 1;     // on arrive ici seulement si la connexion a été perdue
}
