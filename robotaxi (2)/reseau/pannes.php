<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

if (!isset($_SESSION['id_admin'])) {
    header('Location: connexion.php');
    exit;
}
$erreur = '';

if (isset($_POST['cause'])) {
    $plaque = $_POST['plaque'];
    $cause = trim($_POST['cause']);
    $garage = $_POST['garage'];

    $req = $bd->prepare('SELECT id_panne FROM Panne WHERE plaque_immatriculation = ? AND statut_panne = FALSE');
    $req->execute([$plaque]);

    if ($cause == '' || strlen($cause) > 255) {
        $erreur = 'Décrivez la panne (255 caractères au plus).';
    } elseif ($req->fetch()) {
        $erreur = "Une panne est déjà en cours pour $plaque.";
    } else {
        try {
            $bd->beginTransaction();
            $id_panne = nouvel_id($bd, 'Panne', 'id_panne', 'PANN', 6);

            $req = $bd->prepare('UPDATE Voiture SET detection_panne = TRUE WHERE plaque_immatriculation = ?');
            $req->execute([$plaque]);

            $req = $bd->prepare('INSERT INTO Panne (id_panne, cause, statut_panne, date_de_demande, date_de_retour,
                                                    id_garage, plaque_immatriculation)
                                 VALUES (?, ?, FALSE, CURRENT_DATE, NULL, ?, ?)');
            $req->execute([$id_panne, $cause, $garage, $plaque]);

            $req = $bd->prepare('INSERT INTO Localise (id_garage, plaque_immatriculation) VALUES (?, ?) ON CONFLICT DO NOTHING');
            $req->execute([$garage, $plaque]);

            $bd->commit();
            $_SESSION['message'] = "Panne $id_panne enregistrée pour $plaque, envoyée au garage $garage.";
        } catch (PDOException $e) {
            $bd->rollBack();
            $erreur = 'La base de données a refusé cette panne.';
        }
    }
}

if (isset($_POST['reparer'])) {
    $plaque = $_POST['reparer'];
    try {
        $bd->beginTransaction();
        $req = $bd->prepare('UPDATE Voiture SET detection_panne = FALSE WHERE plaque_immatriculation = ?');
        $req->execute([$plaque]);
        $req = $bd->prepare('UPDATE Panne SET statut_panne = TRUE, date_de_retour = GREATEST(CURRENT_DATE, date_de_demande)
                              WHERE plaque_immatriculation = ? AND statut_panne = FALSE');
        $req->execute([$plaque]);
        $bd->commit();
        $_SESSION['message'] = "Voiture $plaque réparée.";
    } catch (PDOException $e) {
        $bd->rollBack();
        $erreur = 'La base de données a refusé la réparation.';
    }
}

$en_cours = $bd->query('SELECT P.*, G.adresse FROM Panne P JOIN Garage G ON G.id_garage = P.id_garage
                         WHERE P.statut_panne = FALSE ORDER BY P.date_de_demande')->fetchAll();
$reparees = $bd->query('SELECT P.*, G.adresse FROM Panne P JOIN Garage G ON G.id_garage = P.id_garage
                         WHERE P.statut_panne = TRUE ORDER BY P.date_de_demande DESC')->fetchAll();

$detectees = $bd->query('SELECT plaque_immatriculation, nom_modele FROM Voiture
                          WHERE detection_panne = TRUE
                            AND plaque_immatriculation NOT IN (SELECT plaque_immatriculation FROM Panne
                                                                WHERE statut_panne = FALSE)')->fetchAll();

$voitures = $bd->query('SELECT plaque_immatriculation, nom_modele FROM Voiture ORDER BY plaque_immatriculation')->fetchAll();
$garages = $bd->query('SELECT id_garage, adresse FROM Garage ORDER BY id_garage')->fetchAll();

$titre = 'Pannes';
$page = 'pannes.php';
include 'haut.php';
?>

<h1>Pannes</h1>
<?php if ($erreur != '') { echo '<p class="message message-erreur">' . protege($erreur) . '</p>'; } ?>

<?php if (count($detectees) > 0) { ?>
  <p class="message message-attention">
    Panne détectée par le capteur, à envoyer au garage :
    <?php foreach ($detectees as $d) { echo afficher_plaque($d['plaque_immatriculation']) . ' '; } ?>
  </p>
<?php } ?>

<h2>En cours au garage</h2>
<?php if (count($en_cours) == 0) { ?>
  <p class="discret">Aucune panne en cours.</p>
<?php } else { ?>
  <div class="table-defile">
    <table class="tableau">
      <tr><th>N°</th><th>Voiture</th><th>Cause</th><th>Garage</th><th>Depuis le</th><th></th></tr>
      <?php foreach ($en_cours as $p) { ?>
        <tr>
          <td><?php echo $p['id_panne']; ?></td>
          <td><?php echo afficher_plaque($p['plaque_immatriculation']); ?></td>
          <td><?php echo protege($p['cause']); ?></td>
          <td><?php echo $p['id_garage']; ?> <span class="discret"><?php echo protege($p['adresse']); ?></span></td>
          <td><?php echo date_fr($p['date_de_demande']); ?></td>
          <td>
            <form method="post">
              <button type="submit" name="reparer" value="<?php echo $p['plaque_immatriculation']; ?>" class="bouton petit">Réparée</button>
            </form>
          </td>
        </tr>
      <?php } ?>
    </table>
  </div>
<?php } ?>

<h2>Signaler une panne</h2>
<form method="post" class="formulaire panneau colonne">
  <div class="rangee">
    <div class="champ">
      <label for="plaque">Voiture</label>
      <select id="plaque" name="plaque">
        <?php foreach ($voitures as $v) { ?>
          <option value="<?php echo $v['plaque_immatriculation']; ?>"><?php echo $v['plaque_immatriculation'] . ' - ' . protege($v['nom_modele']); ?></option>
        <?php } ?>
      </select>
    </div>
    <div class="champ">
      <label for="garage">Garage</label>
      <select id="garage" name="garage">
        <?php foreach ($garages as $g) { ?>
          <option value="<?php echo $g['id_garage']; ?>"><?php echo $g['id_garage'] . ' - ' . protege($g['adresse']); ?></option>
        <?php } ?>
      </select>
    </div>
  </div>
  <div class="champ">
    <label for="cause">Cause de la panne</label>
    <input type="text" id="cause" name="cause" maxlength="255" placeholder="Capteur lidar défectueux" required>
  </div>
  <div class="boutons"><button type="submit" class="bouton">Envoyer au garage</button></div>
</form>

<h2>Pannes réparées</h2>
<div class="table-defile">
  <table class="tableau">
    <tr><th>N°</th><th>Voiture</th><th>Cause</th><th>Garage</th><th>Demande</th><th>Retour</th></tr>
    <?php foreach ($reparees as $p) { ?>
      <tr>
        <td><?php echo $p['id_panne']; ?></td>
        <td><?php echo afficher_plaque($p['plaque_immatriculation']); ?></td>
        <td><?php echo protege($p['cause']); ?></td>
        <td><?php echo $p['id_garage']; ?></td>
        <td><?php echo date_fr($p['date_de_demande']); ?></td>
        <td><?php echo date_fr($p['date_de_retour']); ?></td>
      </tr>
    <?php } ?>
  </table>
</div>

<?php include 'bas.php'; ?>
