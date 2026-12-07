<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

if (!isset($_SESSION['id_client'])) {
    header('Location: connexion.php');
    exit;
}
$id_client = $_SESSION['id_client'];
$erreur = '';

if (isset($_POST['annuler'])) {
    $id_res = $_POST['annuler'];
    $req = $bd->prepare("UPDATE Reservation SET statut_reservation = 'Annulee'
                          WHERE id_res = ? AND id_client = ? AND statut_reservation = 'Confirmee'");
    $req->execute([$id_res, $id_client]);
    if ($req->rowCount() == 1) {
        $_SESSION['message'] = "La réservation $id_res est annulée.";
    } else {
        $erreur = "La réservation $id_res ne peut pas être annulée.";
    }
}

$req = $bd->prepare("SELECT R.id_res, R.date_heure_rdv, R.statut_reservation, R.depart, R.arrivee,
                            R.distance_km, R.plaque_immatriculation, V.nom_modele,
                            COALESCE(S.coef_tarif, C.coef_tarif, 1) AS coef_tarif
                       FROM Reservation R
                       JOIN Voiture V       ON V.plaque_immatriculation = R.plaque_immatriculation
                       LEFT JOIN SUV S      ON S.plaque_immatriculation = R.plaque_immatriculation
                       LEFT JOIN Citadine C ON C.plaque_immatriculation = R.plaque_immatriculation
                      WHERE R.id_client = ?
                      ORDER BY R.date_heure_rdv DESC");
$req->execute([$id_client]);
$reservations = $req->fetchAll();

$req = $bd->prepare("SELECT COUNT(*) AS nb, SUM(distance_km) AS km FROM Reservation
                      WHERE id_client = ? AND statut_reservation <> 'Annulee'");
$req->execute([$id_client]);
$bilan = $req->fetch();

$titre = 'Mes réservations';
$page = 'mes_reservations.php';
include 'haut.php';
?>

<div class="titre-page">
  <h1>Mes réservations</h1>
  <a class="bouton" href="reserver.php">Réserver un taxi</a>
</div>
<?php if ($erreur != '') { echo '<p class="message message-erreur">' . protege($erreur) . '</p>'; } ?>

<p><?php echo $bilan['nb']; ?> trajet(s), <?php echo round($bilan['km'] ?? 0); ?> km au total (hors annulations).</p>

<?php if (count($reservations) == 0) { ?>
  <p class="discret">Vous n'avez encore aucune réservation. <a href="reserver.php">Réservez votre premier taxi</a>.</p>
<?php } else { ?>
  <div class="table-defile">
    <table class="tableau">
      <tr>
        <th>N°</th><th>Rendez-vous</th><th>Trajet</th><th class="nombre">Distance</th>
        <th>Voiture</th><th class="nombre">Prix</th><th>Statut</th><th></th>
      </tr>
      <?php foreach ($reservations as $r) { ?>
        <tr>
          <td><?php echo $r['id_res']; ?></td>
          <td><?php echo date_heure_fr($r['date_heure_rdv']); ?></td>
          <td><?php echo protege($r['depart']) . ' vers ' . protege($r['arrivee']); ?></td>
          <td class="nombre"><?php echo $r['distance_km']; ?> km</td>
          <td><?php echo afficher_plaque($r['plaque_immatriculation']); ?> <span class="discret"><?php echo protege($r['nom_modele']); ?></span></td>
          <td class="nombre"><?php echo euros(calculer_prix($r['distance_km'], $r['coef_tarif'])); ?></td>
          <td><?php echo afficher_statut($r['statut_reservation']); ?></td>
          <td>
            <?php if ($r['statut_reservation'] == 'Confirmee') { ?>
              <form method="post" onsubmit="return confirm('Annuler cette réservation ?');">
                <button type="submit" name="annuler" value="<?php echo $r['id_res']; ?>" class="bouton-danger petit">Annuler</button>
              </form>
            <?php } ?>
          </td>
        </tr>
      <?php } ?>
    </table>
  </div>
<?php } ?>

<?php include 'bas.php'; ?>
