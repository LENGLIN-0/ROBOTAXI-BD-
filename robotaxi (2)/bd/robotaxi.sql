BEGIN;

DROP TABLE IF EXISTS Gere, Localise, Cherche, Reservation, Citadine, SUV,
                     Voiture, Station, Panne, Garage, Admin, Client, Utilisateur CASCADE;
DROP TYPE IF EXISTS statut_res;

CREATE TYPE statut_res AS ENUM ('Confirmee', 'Terminee', 'Annulee');

CREATE TABLE Utilisateur (
    id_util  VARCHAR(9)   NOT NULL PRIMARY KEY,
    nom      VARCHAR(50)  NOT NULL CHECK (LENGTH(nom) > 0 AND nom <> ''),
    prenom   VARCHAR(50)  NOT NULL CHECK (LENGTH(prenom) > 0 AND prenom <> ''),
    email    VARCHAR(255) UNIQUE NOT NULL
             CHECK (email ~ '^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$'),
    mdp      VARCHAR(255) NOT NULL
);

CREATE TABLE Client (
    id_client    VARCHAR(9)  NOT NULL PRIMARY KEY,
    numero       CHAR(10)    NOT NULL CHECK (numero ~ '^0[1-9][0-9]{8}$'),
    adresse      VARCHAR(255),
    carte_bank   VARCHAR(16) CHECK (carte_bank ~ '^[0-9]{16}$'),
    localisation VARCHAR(50) NOT NULL
                 CHECK (localisation ~ '^-?[0-9]+\.[0-9]+,\s*-?[0-9]+\.[0-9]+$'),
    id_util      VARCHAR(9)  UNIQUE NOT NULL,
    FOREIGN KEY (id_util) REFERENCES Utilisateur(id_util)
);

CREATE TABLE Admin (
    id_admin  VARCHAR(9)  NOT NULL PRIMARY KEY,
    cle_admin VARCHAR(30) NOT NULL,
    id_util   VARCHAR(9)  UNIQUE NOT NULL,
    FOREIGN KEY (id_util) REFERENCES Utilisateur(id_util)
);

CREATE TABLE Garage (
    id_garage    VARCHAR(6)   NOT NULL PRIMARY KEY,
    adresse      VARCHAR(255) NOT NULL,
    localisation VARCHAR(50)  NOT NULL
                 CHECK (localisation ~ '^-?[0-9]+\.[0-9]+,\s*-?[0-9]+\.[0-9]+$'),
    nb_voitures  INT          NOT NULL CHECK (nb_voitures >= 0 AND nb_voitures <= 50)
);

CREATE TABLE Station (
    id_station   VARCHAR(6)   NOT NULL PRIMARY KEY,
    nom_station  VARCHAR(50)  NOT NULL,
    localisation VARCHAR(50)  NOT NULL
                 CHECK (localisation ~ '^-?[0-9]+\.[0-9]+,\s*-?[0-9]+\.[0-9]+$'),
    adresse      VARCHAR(255) NOT NULL CHECK (LENGTH(adresse) > 0 AND adresse <> '')
);

CREATE TABLE Voiture (
    plaque_immatriculation VARCHAR(9) PRIMARY KEY
                           CHECK (plaque_immatriculation ~ '^[A-Z]{2}-[0-9]{3}-[A-Z]{2}$'),
    nom_modele      VARCHAR(50)  NOT NULL,
    nb_place        INT          NOT NULL CHECK (nb_place >= 2 AND nb_place <= 7),
    niveau_batterie DECIMAL(3,2) NOT NULL
                    CHECK (niveau_batterie >= 0.00 AND niveau_batterie <= 1.00),
    detection_panne BOOLEAN      NOT NULL DEFAULT FALSE,
    localisation    VARCHAR(50)  NOT NULL
                    CHECK (localisation ~ '^-?[0-9]+\.[0-9]+,\s*-?[0-9]+\.[0-9]+$')
);

CREATE TABLE SUV (
    id_SUV     VARCHAR(15)  NOT NULL PRIMARY KEY,
    nb_coffre  INT          NOT NULL CHECK (nb_coffre >= 1 AND nb_coffre <= 5),
    coef_tarif DECIMAL(3,2) NOT NULL CHECK (coef_tarif >= 1.00 AND coef_tarif <= 2.00),
    plaque_immatriculation VARCHAR(9) UNIQUE NOT NULL,
    FOREIGN KEY (plaque_immatriculation) REFERENCES Voiture(plaque_immatriculation)
);

CREATE TABLE Citadine (
    id_cita    VARCHAR(15)  NOT NULL PRIMARY KEY,
    coef_tarif DECIMAL(3,2) NOT NULL CHECK (coef_tarif BETWEEN 1.00 AND 2.00),
    plaque_immatriculation VARCHAR(9) UNIQUE NOT NULL,
    FOREIGN KEY (plaque_immatriculation) REFERENCES Voiture(plaque_immatriculation)
);

CREATE TABLE Panne (
    id_panne        VARCHAR(10)  NOT NULL PRIMARY KEY,
    cause           VARCHAR(255) NOT NULL,
    statut_panne    BOOLEAN      NOT NULL DEFAULT FALSE,
    date_de_demande DATE         NOT NULL,
    date_de_retour  DATE         CHECK (date_de_retour >= date_de_demande),
    id_garage       VARCHAR(6)   NOT NULL,
    plaque_immatriculation VARCHAR(9) NOT NULL,
    FOREIGN KEY (id_garage) REFERENCES Garage(id_garage),
    FOREIGN KEY (plaque_immatriculation) REFERENCES Voiture(plaque_immatriculation)
);

CREATE TABLE Reservation (
    id_res             VARCHAR(10)  NOT NULL PRIMARY KEY,
    date_heure_rdv     TIMESTAMP    NOT NULL,
    statut_reservation statut_res   NOT NULL DEFAULT 'Confirmee',
    depart             VARCHAR(255) NOT NULL,
    arrivee            VARCHAR(255) NOT NULL CHECK (arrivee <> depart),
    distance_km        DECIMAL(7,2) NOT NULL CHECK (distance_km > 0),
    id_client          VARCHAR(9)   NOT NULL,
    plaque_immatriculation VARCHAR(9) NOT NULL,
    FOREIGN KEY (id_client) REFERENCES Client(id_client),
    FOREIGN KEY (plaque_immatriculation) REFERENCES Voiture(plaque_immatriculation)
);

CREATE TABLE Cherche (
    id_station             VARCHAR(6) NOT NULL,
    plaque_immatriculation VARCHAR(9) NOT NULL,
    PRIMARY KEY (id_station, plaque_immatriculation),
    FOREIGN KEY (id_station) REFERENCES Station(id_station),
    FOREIGN KEY (plaque_immatriculation) REFERENCES Voiture(plaque_immatriculation)
);

CREATE TABLE Localise (
    id_garage              VARCHAR(6) NOT NULL,
    plaque_immatriculation VARCHAR(9) NOT NULL,
    PRIMARY KEY (id_garage, plaque_immatriculation),
    FOREIGN KEY (id_garage) REFERENCES Garage(id_garage),
    FOREIGN KEY (plaque_immatriculation) REFERENCES Voiture(plaque_immatriculation)
);

CREATE TABLE Gere (
    id_admin               VARCHAR(9) NOT NULL,
    plaque_immatriculation VARCHAR(9) NOT NULL,
    PRIMARY KEY (id_admin, plaque_immatriculation),
    FOREIGN KEY (id_admin) REFERENCES Admin(id_admin),
    FOREIGN KEY (plaque_immatriculation) REFERENCES Voiture(plaque_immatriculation)
);

INSERT INTO Utilisateur (id_util, nom, prenom, email, mdp) VALUES
('U00000001', 'Martin',   'Lucas',      'lucas.martin@example.com',        'hash001'),
('U00000002', 'Bernard',  'Emma',       'emma.bernard@example.com',        'hash002'),
('U00000003', 'Petit',    'Hugo',       'hugo.petit@example.com',          'hash003'),
('U00000004', 'Robert',   'Lea',        'lea.robert@example.com',          'hash004'),
('U00000005', 'Richard',  'Adam',       'adam.richard@example.com',        'hash005'),
('WLF-0930',  'Lenglin',  'Thomas',     'thomas.lenglin@example.com',      'motdepasse1234'),
('WLF-0931',  'Anurajan', 'Thenuxshan', 'thenuxshan.anurajan@example.com', 'motdepasse4321');

INSERT INTO Client (id_client, numero, adresse, carte_bank, localisation, id_util) VALUES
('C00000001', '0612345678', '10 rue de Paris, Cergy',       '1234567812345678', '49.0369, 2.0761',  'U00000001'),
('C00000002', '0712345678', '20 avenue Victor Hugo, Paris', '2345678923456789', '48.8566, 2.3522',  'U00000002'),
('C00000003', '0611223344', '5 rue des Fleurs, Lyon',       '3456789034567890', '45.7640, 4.8357',  'U00000003'),
('C00000004', '0912345678', '8 boulevard Gambetta, Lille',  '4567890145678901', '50.6292, 3.0573',  'U00000004'),
('C00000005', '0812345678', '15 rue Nationale, Nantes',     '5678901256789012', '47.2184, -1.5536', 'U00000005'),
('CLI-0001',  '0612345678', '3 avenue Bastille',            '4242424242424242', '48.8566, 2.3522',  'WLF-0930');

INSERT INTO Admin (id_admin, cle_admin, id_util) VALUES
('A00000001', 'CLE_ADMIN_001', 'U00000001'),
('A00000002', 'CLE_ADMIN_002', 'U00000002'),
('A00000003', 'CLE_ADMIN_003', 'U00000003'),
('A00000004', 'CLE_ADMIN_004', 'U00000004'),
('A00000005', 'CLE_ADMIN_005', 'U00000005'),
('ADM-0001',  'ADM-SEC-998',   'WLF-0931');

INSERT INTO Garage (id_garage, adresse, localisation, nb_voitures) VALUES
('G00001', '10 rue des Garages, Cergy',       '49.0369, 2.0761',  10),
('G00002', '20 avenue de Lyon, Paris',        '48.8566, 2.3522',  15),
('G00003', '5 rue du Port, Nantes',           '47.2184, -1.5536',  8),
('G00004', '12 boulevard Victor Hugo, Lille', '50.6292, 3.0573',  12),
('G00005', '30 rue de Marseille, Lyon',       '45.7640, 4.8357',  20),
('GAR-01', '27 rue de la Croix, Cergy',       '49.0351, 2.0697',   8);

INSERT INTO Station (id_station, nom_station, localisation, adresse) VALUES
('S00001', 'Station Cergy',       '49.0369, 2.0761',  'Place des Arts, Cergy'),
('S00002', 'Station Paris',       '48.8566, 2.3522',  'Place de la Republique, Paris'),
('S00003', 'Station Lyon',        '45.7600, 4.8590',  'Gare Part-Dieu, Lyon'),
('S00004', 'Station Lille',       '50.6370, 3.0700',  'Place des Buisses, Lille'),
('S00005', 'Station Nantes',      '47.2184, -1.5536', 'Place du Commerce, Nantes'),
('STA-01', 'Superchargeur Cergy', '49.0382, 2.0754',  '10 Bd de l Hautil, Cergy');

INSERT INTO Voiture (plaque_immatriculation, nom_modele, nb_place, niveau_batterie, detection_panne, localisation) VALUES
('AA-101-BB', 'Tesla Model Y', 5, 0.95, FALSE, '49.0369, 2.0761'),
('CC-202-DD', 'Peugeot 5008',  7, 0.80, FALSE, '48.8566, 2.3522'),
('EE-303-FF', 'BMW X5',        5, 0.65, TRUE,  '45.7640, 4.8357'),
('GG-404-HH', 'Audi Q5',       5, 0.90, FALSE, '50.6292, 3.0573'),
('JJ-505-KK', 'Volvo XC60',    5, 0.75, FALSE, '47.2184, -1.5536'),
('LL-606-MM', 'Renault Clio',  5, 0.85, FALSE, '49.0369, 2.0761'),
('NN-707-PP', 'Peugeot 208',   5, 0.70, FALSE, '48.8566, 2.3522'),
('QQ-808-RR', 'Citroen C3',    5, 0.55, TRUE,  '45.7640, 4.8357'),
('SS-909-TT', 'Toyota Yaris',  5, 0.98, FALSE, '50.6292, 3.0573'),
('UU-111-VV', 'Dacia Sandero', 5, 0.60, FALSE, '47.2184, -1.5536'),
('AB-103-CD', 'SUV',           5, 0.85, TRUE,  '49.0382, 2.0754'),
('EF-456-GH', 'Citadine',      4, 0.92, FALSE, '49.0142, 2.0781');

INSERT INTO Panne (id_panne, cause, statut_panne, date_de_demande, date_de_retour, id_garage, plaque_immatriculation) VALUES
('PANN000001', 'Batterie defectueuse',              TRUE,  '2026-01-10', '2026-01-12', 'G00001', 'AA-101-BB'),
('PANN000002', 'Probleme de freinage',              FALSE, '2026-02-15', NULL,         'G00002', 'CC-202-DD'),
('PANN000003', 'Capteur defectueux',                TRUE,  '2026-03-05', '2026-03-08', 'G00003', 'EE-303-FF'),
('PANN000004', 'Pneu endommage',                    FALSE, '2026-04-20', NULL,         'G00004', 'LL-606-MM'),
('PANN000005', 'Probleme de navigation',            TRUE,  '2026-05-11', '2026-05-14', 'G00005', 'UU-111-VV'),
('PAN-000001', 'Problème de capteur Phare arrière', TRUE,  '2026-09-01', '2026-09-05', 'GAR-01', 'AB-103-CD');

INSERT INTO SUV (id_SUV, nb_coffre, coef_tarif, plaque_immatriculation) VALUES
('SUV000000000001', 3, 1.20, 'AA-101-BB'),
('SUV000000000002', 4, 1.40, 'CC-202-DD'),
('SUV000000000003', 3, 1.50, 'EE-303-FF'),
('SUV000000000004', 4, 1.30, 'GG-404-HH'),
('SUV000000000005', 5, 1.80, 'JJ-505-KK'),
('SUV-001',         3, 1.50, 'AB-103-CD');

INSERT INTO Citadine (id_cita, coef_tarif, plaque_immatriculation) VALUES
('CIT000000000001', 1.00, 'LL-606-MM'),
('CIT000000000002', 1.10, 'NN-707-PP'),
('CIT000000000003', 1.05, 'QQ-808-RR'),
('CIT000000000004', 1.15, 'SS-909-TT'),
('CIT000000000005', 1.00, 'UU-111-VV'),
('CIT-001',         1.15, 'EF-456-GH');

INSERT INTO Reservation (id_res, date_heure_rdv, statut_reservation, depart, arrivee,
                         distance_km, id_client, plaque_immatriculation) VALUES
('RES0000001', '2026-10-25 14:30:00', 'Confirmee', 'Cergy',  'Paris',  35.50, 'C00000001', 'AA-101-BB'),
('RES0000002', '2026-10-25 16:00:00', 'Terminee',  'Paris',  'Cergy',  35.50, 'C00000001', 'LL-606-MM'),
('RES0000003', '2026-10-26 09:00:00', 'Confirmee', 'Lyon',   'Lille', 690.00, 'C00000002', 'CC-202-DD'),
('RES0000004', '2026-10-26 11:00:00', 'Annulee',   'Nantes', 'Cergy', 350.00, 'C00000003', 'SS-909-TT'),
('RES0000005', '2026-10-27 08:30:00', 'Confirmee', 'Lille',  'Paris', 225.00, 'C00000004', 'GG-404-HH');

INSERT INTO Cherche (id_station, plaque_immatriculation) VALUES
('S00001', 'AA-101-BB'),
('S00002', 'CC-202-DD'),
('S00003', 'LL-606-MM'),
('S00004', 'NN-707-PP'),
('S00005', 'UU-111-VV'),
('STA-01', 'AB-103-CD');

INSERT INTO Localise (id_garage, plaque_immatriculation) VALUES
('G00001', 'AA-101-BB'),
('G00002', 'CC-202-DD'),
('G00003', 'EE-303-FF'),
('G00004', 'LL-606-MM'),
('G00005', 'UU-111-VV'),
('GAR-01', 'EF-456-GH');

INSERT INTO Gere (id_admin, plaque_immatriculation) VALUES
('A00000001', 'AA-101-BB'),
('A00000002', 'CC-202-DD'),
('A00000003', 'EE-303-FF'),
('A00000004', 'LL-606-MM'),
('A00000005', 'UU-111-VV'),
('ADM-0001',  'AB-103-CD');

COMMIT;
