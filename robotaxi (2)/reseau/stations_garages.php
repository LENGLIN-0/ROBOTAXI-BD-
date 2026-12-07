<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

if (!isset($_SESSION['id_admin'])) {
    header('Location: connexion.php');
    exit;
}
$erreur = '';
$format_gps = '/^-?[0-9]+\.[0-9]+, ?-?[0-9]+\.[0-9]+$/';

if (isset($_POST['nom_station'])) {
    $nom = trim($_POST['nom_station']);
    $adresse = trim($_POST['adresse']);
    $gps = trim($_POST['gps']);
    if ($nom == '' || $adresse == '') {
        $erreur = "Indiquez le nom et l'adresse de la station.";
    } elseif (!preg_match($format_gps, $gps)) {
        $erreur = 'Coordonnées GPS invalides (exemple : 49.0369, 2.0761).';
    } else {
        try {
            $id = nouvel_id($bd, 'Station', 'id_station', 'S', 5);
            $req = $bd->prepare('INSERT INTO Station (id_station, nom_station, localisation, adresse) VALUES (?, ?, ?, ?)');
            $req->execute([$id, $nom, $gps, $adresse]);
            $_SESSION['message'] = "Station $id ajoutée.";
        } catch (PDOException $e) {
            $erreur = 'La base de données a refusé cette station.';
        }
    }
}

if (isset($_POST['adresse_garage'])) {
    $adresse = trim($_POST['adresse_garage']);
    $gps = trim($_POST['gps']);
    $capacite = (int) $_POST['capacite'];
    if ($adresse == '') {
        $erreur = "Indiquez l'adresse du garage.";
    } elseif (!preg_match($format_gps, $gps)) {
        $erreur = 'Coordonnées GPS invalides (exemple : 49.0369, 2.0761).';
    } elseif ($capacite < 0 || $capacite > 50) {
        $erreur = 'Le nombre de voitures doit être entre 0 et 50.';
    } else {
        try {
            $id = nouvel_id($bd, 'Garage', 'id_garage', 'G', 5);
            $req = $bd->prepare('INSERT INTO Garage (id_garage, adresse, localisation, nb_voitures) VALUES (?, ?, ?, ?)');
            $req->execute([$id, $adresse, $gps, $capacite]);
            $_SESSION['message'] = "Garage $id ajouté.";
        } catch (PDOException $e) {
            $erreur = 'La base de données a refusé ce garage.';
        }
    }
}

$stations = $bd->query('SELECT S.id_station, S.nom_station, S.adresse, S.localisation,
                               COUNT(Ch.plaque_immatriculation) AS nb_voitures
                          FROM Station S
                          LEFT JOIN Cherche Ch ON Ch.id_station = S.id_station
                         GROUP BY S.id_station, S.nom_station, S.adresse, S.localisation
                         ORDER BY S.id_station')->fetchAll();

$garages = $bd->query('SELECT G.id_garage, G.adresse, G.localisation, G.nb_voitures,
                              COUNT(P.id_panne) AS nb_pannes
                         FROM Garage G
                         LEFT JOIN Panne P ON P.id_garage = G.id_garage
                        GROUP BY G.id_garage, G.adresse, G.localisation, G.nb_voitures
                        ORDER BY G.id_garage')->fetchAll();

$titre = 'Stations et garages';
$page = 'stations_garages.php';
include 'haut.php';
?>

<h1>Stations et garages</h1>
<?php if ($erreur != '') { echo '<p class="message message-erreur">' . protege($erreur) . '</p>'; } ?>

<h2>Stations de recharge</h2>
<div class="table-defile">
  <table class="tableau">
    <tr><th>N°</th><th>Nom</th><th>Adresse</th><th>Position GPS</th><th class="nombre">Voitures passées</th></tr>
    <?php foreach ($stations as $s) { ?>
      <tr>
        <td><?php echo $s['id_station']; ?></td>
        <td><?php echo protege($s['nom_station']); ?></td>
        <td><?php echo protege($s['adresse']); ?></td>
        <td><?php echo protege($s['localisation']); ?></td>
        <td class="nombre"><?php echo $s['nb_voitures']; ?></td>
      </tr>
    <?php } ?>
  </table>
</div>

<form method="post" class="formulaire panneau espace-haut">
  <h3>Ajouter une station</h3>
  <div class="rangee">
    <div class="champ"><label for="nom_station">Nom</label><input type="text" id="nom_station" name="nom_station" maxlength="50" required></div>
    <div class="champ"><label for="adresse">Adresse</label><input type="text" id="adresse" name="adresse" maxlength="255" required></div>
    <div class="champ"><label for="gps_station">Position GPS</label><input type="text" id="gps_station" name="gps" placeholder="49.0369, 2.0761" required></div>
  </div>
  <div class="boutons"><button type="submit" class="bouton">Ajouter la station</button></div>
</form>

<h2>Garages</h2>
<div class="table-defile">
  <table class="tableau">
    <tr><th>N°</th><th>Adresse</th><th>Position GPS</th><th class="nombre">Capacité</th><th class="nombre">Pannes traitées</th></tr>
    <?php foreach ($garages as $g) { ?>
      <tr>
        <td><?php echo $g['id_garage']; ?></td>
        <td><?php echo protege($g['adresse']); ?></td>
        <td><?php echo protege($g['localisation']); ?></td>
        <td class="nombre"><?php echo $g['nb_voitures']; ?></td>
        <td class="nombre"><?php echo $g['nb_pannes']; ?></td>
      </tr>
    <?php } ?>
  </table>
</div>

<form method="post" class="formulaire panneau espace-haut">
  <h3>Ajouter un garage</h3>
  <div class="rangee">
    <div class="champ"><label for="adresse_garage">Adresse</label><input type="text" id="adresse_garage" name="adresse_garage" maxlength="255" required></div>
    <div class="champ"><label for="gps_garage">Position GPS</label><input type="text" id="gps_garage" name="gps" placeholder="49.0369, 2.0761" required></div>
    <div class="champ"><label for="capacite">Capacité (0 à 50)</label><input type="number" id="capacite" name="capacite" min="0" max="50" value="10" required></div>
  </div>
  <div class="boutons"><button type="submit" class="bouton">Ajouter le garage</button></div>
</form>

<?php include 'bas.php'; ?>
