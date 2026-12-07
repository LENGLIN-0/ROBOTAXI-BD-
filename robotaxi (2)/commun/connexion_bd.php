<?php

$hote = 'postgresql-nidhal-ouardani.alwaysdata.net';
$port = '5432';
$nom_base = 'nidhal-ouardani_robotaxi';
$utilisateur = 'nidhal-ouardani';
$mot_de_passe = 'Nini2004';

try {
    $bd = new PDO("pgsql:host=$hote;port=$port;dbname=$nom_base", $utilisateur, $mot_de_passe);
} catch (PDOException $e) {
    try {
        $serveur = new PDO("pgsql:host=$hote;port=$port;dbname=postgres", $utilisateur, $mot_de_passe);
        $serveur->exec("CREATE DATABASE $nom_base ENCODING 'UTF8' TEMPLATE template0");
        $bd = new PDO("pgsql:host=$hote;port=$port;dbname=$nom_base", $utilisateur, $mot_de_passe);
    } catch (PDOException $e2) {
        die('Connexion à PostgreSQL impossible : ' . $e2->getMessage()
            . '<br>Le service PostgreSQL est-il démarré ? '
            . 'Le mot de passe est-il le bon dans commun/connexion_bd.php ?');
    }
}

$bd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$bd->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$bd->exec("SET client_encoding TO 'UTF8'");

$nb_tables = $bd->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_name = 'voiture'")->fetchColumn();
if ($nb_tables == 0) {
    $bd->exec(file_get_contents(__DIR__ . '/../bd/robotaxi.sql'));
}

date_default_timezone_set('Europe/Paris');

session_start();
