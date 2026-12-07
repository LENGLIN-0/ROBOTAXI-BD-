<?php
require '../commun/connexion_bd.php';

unset($_SESSION['id_client']);
unset($_SESSION['attente']);
$_SESSION['message'] = 'Vous êtes déconnecté. À bientôt.';
header('Location: index.php');
exit;
