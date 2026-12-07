<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

if (!isset($_SESSION['id_admin'])) {
    header('Location: connexion.php');
    exit;
}
$plaque = $_GET['plaque'] ?? '';
$erreur = '';

if (isset($_POST['batterie'])) {
    $batterie = (int) $_POST['batterie'];
    if ($batterie < 0 || $batterie > 100) {
        $erreur = 'La batterie doit être entre 0 et 100 %.';
    } else {
        $req = $bd->prepare('UPDATE Voiture SET niveau_batterie = ? WHERE plaque_immatriculation = ?');
        $req->execute([$batterie / 100, $plaque]);
        $_SESSION['message'] = "Batterie de $plaque mise à $batterie %.";
    }
}

if (isset($_POST['station'])) {
    try {
        $bd->beginTransaction();
        $req = $bd->prepare('UPDATE Voiture SET niveau_batterie = 1.00 WHERE plaque_immatriculation = ?');
        $req->execute([$plaque]);
        $req = $bd->prepare('INSERT INTO Cherche (id_station, plaque_immatriculation) VALUES (?, ?) ON CONFLICT DO NOTHING');
        $req->execute([$_POST['station'], $plaque]);
        $bd->commit();
        $_SESSION['message'] = "Voiture $plaque rechargée à 100 %.";
    } catch (PDOException $e) {
        $bd->rollBack();
        $erreur = 'La base de données a refusé la recharge.';
    }
}

if (isset($_POST['supprimer'])) {
    $req = $bd->prepare('SELECT COUNT(*) FROM Reservation WHERE plaque_immatriculation = ?');
    $req->execute([$plaque]);
    $nb_resa = $req->fetchColumn();
    $req = $bd->prepare('SELECT COUNT(*) FROM Panne WHERE plaque_immatriculation = ?');
    $req->execute([$plaque]);
    $nb_pannes = $req->fetchColumn();

    if ($nb_resa > 0 || $nb_pannes > 0) {
        $erreur = "Suppression impossible : la voiture a $nb_resa réservation(s) et $nb_pannes panne(s) dans l'historique.";
    } else {
        try {
            $bd->beginTransaction();
            $bd->prepare('DELETE FROM Cherche WHERE plaque_immatriculation = ?')->execute([$plaque]);
            $bd->prepare('DELETE FROM Localise WHERE plaque_immatriculation = ?')->execute([$plaque]);
            $bd->prepare('DELETE FROM Gere WHERE plaque_immatriculation = ?')->execute([$plaque]);
            $bd->prepare('DELETE FROM SUV WHERE plaque_immatriculation = ?')->execute([$plaque]);
            $bd->prepare('DELETE FROM Citadine WHERE plaque_immatriculation = ?')->execute([$plaque]);
            $bd->prepare('DELETE FROM Voiture WHERE plaque_immatriculation = ?')->execute([$plaque]);
            $bd->commit();
            $_SESSION['message'] = "La voiture $plaque a été supprimée.";
            header('Location: voitures.php');
            exit;
        } catch (PDOException $e) {
            $bd->rollBack();
            $erreur = 'La base de données a refusé la suppression.';
        }
    }
}

$req = $bd->prepare("SELECT V.*, S.id_SUV, S.nb_coffre, C.id_cita,
                            COALESCE(S.coef_tarif, C.coef_tarif, 1) AS coef_tarif
                       FROM Voiture V
                       LEFT JOIN SUV S      ON S.plaque_immatriculation = V.plaque_immatriculation
                       LEFT JOIN Citadine C ON C.plaque_immatriculation = V.plaque_immatriculation
                      WHERE V.plaque_immatriculation = ?");
$req->execute([$plaque]);
$voiture = $req->fetch();

if (!$voiture) {
    $_SESSION['message'] = 'Voiture introuvable.';
    header('Location: voitures.php');
    exit;
}

$req = $bd->prepare('SELECT R.*, U.nom, U.prenom
                       FROM Reservation R
                       JOIN Client C ON C.id_client = R.id_client
                       JOIN Utilisateur U ON U.id_util = C.id_util
                      WHERE R.plaque_immatriculation = ?
                      ORDER BY R.date_heure_rdv DESC');
$req->execute([$plaque]);
$reservations = $req->fetchAll();

$req = $bd->prepare('SELECT * FROM Panne WHERE plaque_immatriculation = ? ORDER BY date_de_demande DESC');
$req->execute([$plaque]);
$pannes = $req->fetchAll();

$stations = $bd->query('SELECT id_station, nom_station FROM Station ORDER BY nom_station')->fetchAll();

$titre = $plaque;
$page = 'voitures.php';
include 'haut.php';
?>

<p><a href="voitures.php">Retour à la liste des voitures</a></p>
<h1><?php echo protege($voiture['nom_modele']) . ' ' . afficher_plaque($plaque); ?></h1>
<?php if ($erreur != '') { echo '<p class="message message-erreur">' . protege($erreur) . '</p>'; } ?>

<div class="deux-colonnes">
  <dl class="fiche panneau">
    <dt>Catégorie</dt>
    <dd><?php if ($voiture['id_suv'] != null) { echo 'SUV (' . $voiture['nb_coffre'] . ' coffres)'; } else { echo 'Citadine'; } ?></dd>
    <dt>Places</dt><dd><?php echo $voiture['nb_place']; ?></dd>
    <dt>Coefficient de tarif</dt><dd><?php echo $voiture['coef_tarif']; ?></dd>
    <dt>Batterie</dt><dd><?php echo afficher_batterie($voiture['niveau_batterie']); ?></dd>
    <dt>Panne détectée</dt><dd><?php echo $voiture['detection_panne'] ? 'Oui' : 'Non'; ?></dd>
    <dt>Position</dt><dd><?php echo protege($voiture['localisation']); ?></dd>
  </dl>

  <div class="formulaire">
    <form method="post" class="panneau form-ligne">
      <label for="batterie"><b>Batterie mesurée (%)</b></label>
      <input type="number" id="batterie" name="batterie" min="0" max="100" value="<?php echo round($voiture['niveau_batterie'] * 100); ?>">
      <button type="submit" class="bouton-secondaire petit">Modifier</button>
    </form>

    <form method="post" class="panneau form-ligne">
      <label for="station"><b>Recharger à</b></label>
      <select id="station" name="station">
        <?php foreach ($stations as $s) { ?>
          <option value="<?php echo $s['id_station']; ?>"><?php echo protege($s['nom_station']); ?></option>
        <?php } ?>
      </select>
      <button type="submit" class="bouton petit">Recharger à 100 %</button>
    </form>

    <form method="post" class="panneau" onsubmit="return confirm('Supprimer définitivement cette voiture ?');">
      <button type="submit" name="supprimer" value="1" class="bouton-danger">Supprimer la voiture</button>
      <p class="aide">Possible seulement si la voiture n'a jamais été réservée ni en panne.</p>
    </form>
  </div>
</div>

<h2>Réservations de cette voiture</h2>
<?php if (count($reservations) == 0) { ?>
  <p class="discret">Cette voiture n'a jamais été réservée.</p>
<?php } else { ?>
  <div class="table-defile">
    <table class="tableau">
      <tr><th>N°</th><th>Rendez-vous</th><th>Client</th><th>Trajet</th><th>Statut</th></tr>
      <?php foreach ($reservations as $r) { ?>
        <tr>
          <td><?php echo $r['id_res']; ?></td>
          <td><?php echo date_heure_fr($r['date_heure_rdv']); ?></td>
          <td><?php echo protege($r['prenom'] . ' ' . $r['nom']); ?></td>
          <td><?php echo protege($r['depart']) . ' vers ' . protege($r['arrivee']); ?></td>
          <td><?php echo afficher_statut($r['statut_reservation']); ?></td>
        </tr>
      <?php } ?>
    </table>
  </div>
<?php } ?>

<h2>Pannes de cette voiture</h2>
<?php if (count($pannes) == 0) { ?>
  <p class="discret">Aucune panne enregistrée.</p>
<?php } else { ?>
  <div class="table-defile">
    <table class="tableau">
      <tr><th>N°</th><th>Cause</th><th>Garage</th><th>Demande</th><th>Retour</th><th>Statut</th></tr>
      <?php foreach ($pannes as $p) { ?>
        <tr>
          <td><?php echo $p['id_panne']; ?></td>
          <td><?php echo protege($p['cause']); ?></td>
          <td><?php echo $p['id_garage']; ?></td>
          <td><?php echo date_fr($p['date_de_demande']); ?></td>
          <td><?php echo date_fr($p['date_de_retour']); ?></td>
          <td><?php echo $p['statut_panne'] ? 'Réparée' : 'En cours'; ?></td>
        </tr>
      <?php } ?>
    </table>
  </div>
<?php } ?>

<?php include 'bas.php'; ?>
