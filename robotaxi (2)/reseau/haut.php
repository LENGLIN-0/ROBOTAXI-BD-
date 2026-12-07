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
<title><?php echo protege($titre); ?> - RoboTaxi Réseau</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow:wght@400;500;600&family=Barlow+Semi+Condensed:wght@500;600;700&display=swap">
<link rel="stylesheet" href="../style/style.css">
</head>
<body class="site-reseau">
<div class="cadre-reseau">

<aside class="barre">
  <a class="barre-marque" href="index.php">
    <span class="logo"><span class="logo-feu">Robo</span>taxi</span>
    <span class="barre-sous-titre">Gestion du réseau</span>
  </a>
  <?php if (isset($_SESSION['id_admin'])) { ?>
    <nav class="barre-nav">
      <?php
      lien_menu('index.php', 'Tableau de bord', $page);
      lien_menu('voitures.php', 'Voitures', $page);
      lien_menu('pannes.php', 'Pannes', $page);
      lien_menu('reservations.php', 'Réservations', $page);
      lien_menu('clients.php', 'Clients', $page);
      lien_menu('stations_garages.php', 'Stations et garages', $page);
      lien_menu('requetes.php', 'Requêtes du rapport', $page);
      ?>
    </nav>
    <div class="barre-compte">
      <p><?php echo protege($_SESSION['nom_admin']); ?><br><span class="discret">Admin <?php echo $_SESSION['id_admin']; ?></span></p>
      <a href="deconnexion.php">Se déconnecter</a>
    </div>
  <?php } ?>
</aside>

<main class="contenu">
<?php
if (isset($_SESSION['message'])) {
    echo '<p class="message message-succes">' . protege($_SESSION['message']) . '</p>';
    unset($_SESSION['message']);
}
?>
