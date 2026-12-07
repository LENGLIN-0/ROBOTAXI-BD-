<?php
require '../commun/connexion_bd.php';

unset($_SESSION['id_admin']);
unset($_SESSION['nom_admin']);
$_SESSION['message'] = 'Vous êtes déconnecté.';
header('Location: connexion.php');
exit;
