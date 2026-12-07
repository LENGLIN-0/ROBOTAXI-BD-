SELECT *
FROM Utilisateur
WHERE id_util = 'U00000001';

SELECT depart, arrivee
FROM Reservation
WHERE depart <> arrivee
  AND id_res = 'RES0000001';

SELECT U.id_util, 'Admin' AS role
FROM Utilisateur U
JOIN Admin A ON U.id_util = A.id_util
WHERE U.id_util = 'U00000001'
UNION
SELECT U.id_util, 'Client' AS role
FROM Utilisateur U
JOIN Client C ON U.id_util = C.id_util
WHERE U.id_util = 'U00000001';

SELECT *
FROM Reservation
WHERE id_client = 'C00000001'
  AND date_heure_rdv = '2026-10-25 14:30:00'
  AND statut_reservation <> 'Annulee';

SELECT R.id_res, R.date_heure_rdv, R.statut_reservation, R.depart, R.arrivee,
       R.distance_km, R.plaque_immatriculation
FROM Reservation R
WHERE R.id_client = 'C00000001'
ORDER BY R.date_heure_rdv DESC;

SELECT id_client, carte_bank
FROM Client
WHERE id_client = 'C00000001'
  AND carte_bank = '1234567812345678';

SELECT R.id_res, R.date_heure_rdv, U.nom, U.prenom
FROM Reservation R
JOIN Client C ON R.id_client = C.id_client
JOIN Utilisateur U ON C.id_util = U.id_util
WHERE R.statut_reservation = 'Annulee';

SELECT V.plaque_immatriculation, V.nom_modele,
       V.niveau_batterie * 100 AS batterie_pourcentage,
       CASE
           WHEN S.id_SUV IS NOT NULL THEN 'SUV'
           WHEN C.id_cita IS NOT NULL THEN 'Citadine'
       END AS categorie
FROM Voiture V
LEFT JOIN SUV S ON V.plaque_immatriculation = S.plaque_immatriculation
LEFT JOIN Citadine C ON V.plaque_immatriculation = C.plaque_immatriculation
WHERE V.detection_panne = FALSE
  AND V.niveau_batterie > 0;

SELECT plaque_immatriculation, nom_modele,
       niveau_batterie * 100 AS batterie_pourcentage
FROM Voiture
WHERE plaque_immatriculation = 'AA-101-BB';

SELECT V.plaque_immatriculation, V.nom_modele, P.id_panne, P.cause,
       P.statut_panne, G.id_garage, G.adresse
FROM Voiture V
JOIN Panne P ON V.plaque_immatriculation = P.plaque_immatriculation
JOIN Garage G ON P.id_garage = G.id_garage
WHERE V.plaque_immatriculation = 'EE-303-FF'
  AND V.detection_panne = TRUE
ORDER BY P.date_de_demande DESC;

SELECT U.nom, U.prenom,
       COUNT(R.id_res)    AS nb_reservations,
       SUM(R.distance_km) AS km_total
FROM Client C
JOIN Utilisateur U ON U.id_util = C.id_util
LEFT JOIN Reservation R ON R.id_client = C.id_client
GROUP BY U.nom, U.prenom
ORDER BY nb_reservations DESC;

SELECT plaque_immatriculation, nom_modele
FROM Voiture
WHERE plaque_immatriculation NOT IN (SELECT plaque_immatriculation FROM Reservation);

SELECT plaque_immatriculation, nom_modele, niveau_batterie
FROM Voiture
WHERE niveau_batterie > (SELECT AVG(niveau_batterie) FROM Voiture)
ORDER BY niveau_batterie DESC;
