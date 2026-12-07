<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

if (!isset($_SESSION['id_admin'])) {
    header('Location: connexion.php');
    exit;
}
$erreur = '';

if (isset($_POST['plaque'])) {
    $plaque = strtoupper(trim($_POST['plaque']));
    $modele = trim($_POST['modele']);
    $places = (int) $_POST['places'];
    $batterie = (int) $_POST['batterie'];
    $categorie = $_POST['categorie'];
    $coef = str_replace(',', '.', $_POST['coef']);
    $coffres = (int) $_POST['coffres'];

    $req = $bd->prepare('SELECT plaque_immatriculation FROM Voiture WHERE plaque_immatriculation = ?');
    $req->execute([$plaque]);
    $existe = $req->fetch();

    if (!preg_match('/^[A-Z]{2}-[0-9]{3}-[A-Z]{2}$/', $plaque)) {
        $erreur = 'Plaque invalide (format AB-123-CD).';
    } elseif ($existe) {
        $erreur = "La voiture $plaque existe déjà.";
    } elseif ($modele == '') {
        $erreur = 'Indiquez le modèle.';
    } elseif ($places < 2 || $places > 7) {
        $erreur = 'Le nombre de places doit être entre 2 et 7.';
    } elseif ($batterie < 0 || $batterie > 100) {
        $erreur = 'La batterie doit être entre 0 et 100 %.';
    } elseif (!is_numeric($coef) || $coef < 1 || $coef > 2) {
        $erreur = 'Le coefficient de tarif doit être entre 1 et 2.';
    } elseif ($categorie == 'SUV' && ($coffres < 1 || $coffres > 5)) {
        $erreur = 'Un SUV doit avoir entre 1 et 5 coffres.';
    } else {
        try {
            $bd->beginTransaction();

            $req = $bd->prepare("INSERT INTO Voiture (plaque_immatriculation, nom_modele, nb_place, niveau_batterie,
                                                      detection_panne, localisation)
                                 VALUES (?, ?, ?, ?, FALSE, '49.0369, 2.0761')");
            $req->execute([$plaque, $modele, $places, $batterie / 100]);

            if ($categorie == 'SUV') {
                $id = nouvel_id($bd, 'SUV', 'id_SUV', 'SUV', 12);
                $req = $bd->prepare('INSERT INTO SUV (id_SUV, nb_coffre, coef_tarif, plaque_immatriculation) VALUES (?, ?, ?, ?)');
                $req->execute([$id, $coffres, $coef, $plaque]);
            } else {
                $id = nouvel_id($bd, 'Citadine', 'id_cita', 'CIT', 12);
                $req = $bd->prepare('INSERT INTO Citadine (id_cita, coef_tarif, plaque_immatriculation) VALUES (?, ?, ?)');
                $req->execute([$id, $coef, $plaque]);
            }

            $req = $bd->prepare('INSERT INTO Gere (id_admin, plaque_immatriculation) VALUES (?, ?)');
            $req->execute([$_SESSION['id_admin'], $plaque]);

            $bd->commit();
            $_SESSION['message'] = "Voiture $plaque ajoutée ($categorie).";
            header('Location: voitures.php');
            exit;
        } catch (PDOException $e) {
            $bd->rollBack();
            $erreur = 'La base de données a refusé cette voiture.';
        }
    }
}

$voitures = $bd->query("SELECT V.*,
                               CASE WHEN S.id_SUV IS NOT NULL THEN 'SUV' ELSE 'Citadine' END AS categorie,
                               COALESCE(S.coef_tarif, C.coef_tarif, 1) AS coef_tarif
                          FROM Voiture V
                          LEFT JOIN SUV S      ON S.plaque_immatriculation = V.plaque_immatriculation
                          LEFT JOIN Citadine C ON C.plaque_immatriculation = V.plaque_immatriculation
                         ORDER BY V.plaque_immatriculation")->fetchAll();

$titre = 'Voitures';
$page = 'voitures.php';
include 'haut.php';
?>

<h1>Voitures</h1>
<?php if ($erreur != '') { echo '<p class="message message-erreur">' . protege($erreur) . '</p>'; } ?>

<div class="table-defile">
  <table class="tableau">
    <tr>
      <th>Plaque</th><th>Modèle</th><th>Catégorie</th><th class="nombre">Places</th>
      <th>Batterie</th><th>État</th><th class="nombre">Coef.</th><th></th>
    </tr>
    <?php foreach ($voitures as $v) { ?>
      <tr>
        <td><?php echo afficher_plaque($v['plaque_immatriculation']); ?></td>
        <td><?php echo protege($v['nom_modele']); ?></td>
        <td><?php echo $v['categorie']; ?></td>
        <td class="nombre"><?php echo $v['nb_place']; ?></td>
        <td><?php echo afficher_batterie($v['niveau_batterie']); ?></td>
        <td>
          <?php if ($v['detection_panne']) { ?>
            <span class="pastille pastille-alerte">En panne</span>
          <?php } else { ?>
            <span class="pastille pastille-ok">Disponible</span>
          <?php } ?>
        </td>
        <td class="nombre"><?php echo $v['coef_tarif']; ?></td>
        <td><a href="voiture.php?plaque=<?php echo $v['plaque_immatriculation']; ?>">Gérer</a></td>
      </tr>
    <?php } ?>
  </table>
</div>

<h2>Ajouter une voiture</h2>
<form method="post" class="formulaire panneau colonne">
  <div class="rangee">
    <div class="champ">
      <label for="plaque">Plaque</label>
      <input type="text" id="plaque" name="plaque" placeholder="AB-123-CD" required>
    </div>
    <div class="champ">
      <label for="modele">Modèle</label>
      <input type="text" id="modele" name="modele" maxlength="50" placeholder="Tesla Model 3" required>
    </div>
  </div>
  <div class="rangee">
    <div class="champ">
      <label for="categorie">Catégorie</label>
      <select id="categorie" name="categorie">
        <option value="Citadine">Citadine</option>
        <option value="SUV">SUV</option>
      </select>
    </div>
    <div class="champ">
      <label for="coffres">Coffres <span class="discret">(SUV seulement)</span></label>
      <input type="number" id="coffres" name="coffres" min="0" max="5" value="3">
    </div>
    <div class="champ">
      <label for="places">Places</label>
      <input type="number" id="places" name="places" min="2" max="7" value="5" required>
    </div>
  </div>
  <div class="rangee">
    <div class="champ">
      <label for="coef">Coefficient de tarif (1 à 2)</label>
      <input type="text" id="coef" name="coef" value="1.00" required>
    </div>
    <div class="champ">
      <label for="batterie">Batterie (%)</label>
      <input type="number" id="batterie" name="batterie" min="0" max="100" value="100" required>
    </div>
  </div>
  <div class="boutons"><button type="submit" class="bouton">Ajouter la voiture</button></div>
</form>

<?php include 'bas.php'; ?>
