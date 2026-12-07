<?php

function lien_menu($fichier, $texte, $page)
{
    if ($fichier == $page) {
        echo '<a href="' . $fichier . '" aria-current="page">' . $texte . '</a>';
    } else {
        echo '<a href="' . $fichier . '">' . $texte . '</a>';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo protege($titre); ?> - RoboTaxi</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow:wght@400;500;600&family=Barlow+Semi+Condensed:wght@500;600;700&display=swap">
<link rel="stylesheet" href="../style/style.css">
</head>
<body class="site-client">

<header class="bandeau">
  <a class="bandeau-marque" href="index.php"><span class="logo"><span class="logo-feu">Robo</span>taxi</span></a>
  <nav class="bandeau-nav">
    <?php
    lien_menu('index.php', 'Accueil', $page);
    if (isset($_SESSION['id_client'])) {
        lien_menu('reserver.php', 'Réserver', $page);
        lien_menu('mes_reservations.php', 'Mes réservations', $page);
        lien_menu('profil.php', 'Mon profil', $page);
        lien_menu('deconnexion.php', 'Se déconnecter', $page);
    } else {
        lien_menu('connexion.php', 'Se connecter', $page);
        lien_menu('inscription.php', 'Créer un compte', $page);
    }
    ?>
  </nav>
</header>

<main class="contenu">
<?php
if (isset($_SESSION['message'])) {
    echo '<p class="message message-succes">' . protege($_SESSION['message']) . '</p>';
    unset($_SESSION['message']);
}
?>
