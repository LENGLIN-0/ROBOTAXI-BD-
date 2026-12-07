<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

if (!isset($_SESSION['id_admin'])) {
    header('Location: connexion.php');
    exit;
}
$erreur = '';

if (isset($_POST['terminer']) || isset($_POST['annuler'])) {
    if (isset($_POST['terminer'])) {
        $id_res = $_POST['terminer'];
        $nouveau_statut = 'Terminee';
    } else {
        $id_res = $_POST['annuler'];
        $nouveau_statut = 'Annulee';
    }
    $req = $bd->prepare("UPDATE Reservation SET statut_reservation = ?
                          WHERE id_res = ? AND statut_reservation = 'Confirmee'");
    $req->execute([$nouveau_statut, $id_res]);
    if ($req->rowCount() == 1) {
        $_SESSION['message'] = "Réservation $id_res : statut passé à $nouveau_statut.";
    } else {
        $erreur = "Impossible : la réservation $id_res n'est plus confirmée.";
    }
}

$filtre = $_GET['statut'] ?? '';
$sql = 'SELECT R.*, U.nom, U.prenom
          FROM Reservation R
          JOIN Client C ON C.id_client = R.id_client
          JOIN Utilisateur U ON U.id_util = C.id_util';
if ($filtre == 'Confirmee' || $filtre == 'Terminee' || $filtre == 'Annulee') {
    $req = $bd->prepare($sql . ' WHERE R.statut_reservation = ? ORDER BY R.date_heure_rdv DESC');
    $req->execute([$filtre]);
} else {
    $req = $bd->prepare($sql . ' ORDER BY R.date_heure_rdv DESC');
    $req->execute();
}
$reservations = $req->fetchAll();

$titre = 'Réservations';
$page = 'reservations.php';
include 'haut.php';
?>

<h1>Réservations</h1>
<?php if ($erreur != '') { echo '<p class="message message-erreur">' . protege($erreur) . '</p>'; } ?>

<form method="get" class="filtres">
  <div class="champ">
    <label for="statut">Statut</label>
    <select id="statut" name="statut">
      <option value="">Tous</option>
      <option value="Confirmee" <?php if ($filtre == 'Confirmee') { echo 'selected'; } ?>>Confirmées</option>
      <option value="Terminee" <?php if ($filtre == 'Terminee') { echo 'selected'; } ?>>Terminées</option>
      <option value="Annulee" <?php if ($filtre == 'Annulee') { echo 'selected'; } ?>>Annulées</option>
    </select>
  </div>
  <button type="submit" class="bouton-secondaire">Filtrer</button>
</form>

<div class="table-defile">
  <table class="tableau">
    <tr>
      <th>N°</th><th>Rendez-vous</th><th>Client</th><th>Trajet</th>
      <th class="nombre">Distance</th><th>Voiture</th><th>Statut</th><th></th>
    </tr>
    <?php foreach ($reservations as $r) { ?>
      <tr>
        <td><?php echo $r['id_res']; ?></td>
        <td><?php echo date_heure_fr($r['date_heure_rdv']); ?></td>
        <td><?php echo protege($r['prenom'] . ' ' . $r['nom']); ?></td>
        <td><?php echo protege($r['depart']) . ' vers ' . protege($r['arrivee']); ?></td>
        <td class="nombre"><?php echo $r['distance_km']; ?> km</td>
        <td><?php echo afficher_plaque($r['plaque_immatriculation']); ?></td>
        <td><?php echo afficher_statut($r['statut_reservation']); ?></td>
        <td class="actions">
          <?php if ($r['statut_reservation'] == 'Confirmee') { ?>
            <form method="post">
              <button type="submit" name="terminer" value="<?php echo $r['id_res']; ?>" class="bouton-secondaire petit">Terminer</button>
              <button type="submit" name="annuler" value="<?php echo $r['id_res']; ?>" class="bouton-danger petit">Annuler</button>
            </form>
          <?php } ?>
        </td>
      </tr>
    <?php } ?>
  </table>
</div>

<?php include 'bas.php'; ?>
