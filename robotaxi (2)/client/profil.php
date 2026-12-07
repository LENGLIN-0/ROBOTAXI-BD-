<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

if (!isset($_SESSION['id_client'])) {
    header('Location: connexion.php');
    exit;
}
$id_client = $_SESSION['id_client'];
$erreur = '';

$req = $bd->prepare('SELECT C.*, U.nom, U.prenom, U.email, U.mdp
                       FROM Client C JOIN Utilisateur U ON U.id_util = C.id_util
                      WHERE C.id_client = ?');
$req->execute([$id_client]);
$client = $req->fetch();

if (isset($_POST['tel'])) {
    $tel = str_replace(' ', '', $_POST['tel']);
    $adresse = trim($_POST['adresse']);
    if (!preg_match('/^0[1-9][0-9]{8}$/', $tel)) {
        $erreur = 'Le téléphone doit avoir 10 chiffres (ex : 0612345678).';
    } elseif (strlen($adresse) > 255) {
        $erreur = "L'adresse est trop longue (255 caractères au plus).";
    } else {
        $req = $bd->prepare('UPDATE Client SET numero = ?, adresse = ? WHERE id_client = ?');
        $req->execute([$tel, $adresse, $id_client]);
        $_SESSION['message'] = 'Vos coordonnées sont enregistrées.';
        header('Location: profil.php');
        exit;
    }
}

if (isset($_POST['carte'])) {
    $carte = str_replace(' ', '', $_POST['carte']);
    if (!preg_match('/^[0-9]{16}$/', $carte)) {
        $erreur = 'La carte bancaire doit avoir 16 chiffres.';
    } else {
        $req = $bd->prepare('UPDATE Client SET carte_bank = ? WHERE id_client = ?');
        $req->execute([$carte, $id_client]);
        $_SESSION['message'] = 'Votre carte est enregistrée.';
        header('Location: profil.php');
        exit;
    }
}

if (isset($_POST['nouveau_mdp'])) {
    if (!verifier_mdp($bd, $_POST['ancien_mdp'], $client['id_util'], $client['mdp'])) {
        $erreur = 'Le mot de passe actuel est incorrect.';
    } elseif (strlen($_POST['nouveau_mdp']) < 8) {
        $erreur = 'Le nouveau mot de passe doit faire au moins 8 caractères.';
    } elseif ($_POST['nouveau_mdp'] != $_POST['confirmation']) {
        $erreur = 'Les deux nouveaux mots de passe ne sont pas identiques.';
    } else {
        $req = $bd->prepare('UPDATE Utilisateur SET mdp = ? WHERE id_util = ?');
        $req->execute([password_hash($_POST['nouveau_mdp'], PASSWORD_DEFAULT), $client['id_util']]);
        $_SESSION['message'] = 'Votre mot de passe est modifié.';
        header('Location: profil.php');
        exit;
    }
}

$titre = 'Mon profil';
$page = 'profil.php';
include 'haut.php';
?>

<h1>Mon profil</h1>
<?php if ($erreur != '') { echo '<p class="message message-erreur">' . protege($erreur) . '</p>'; } ?>

<dl class="fiche">
  <dt>Nom</dt><dd><?php echo protege($client['prenom'] . ' ' . $client['nom']); ?></dd>
  <dt>Identifiant client</dt><dd><?php echo $client['id_client']; ?></dd>
  <dt>Email</dt><dd><?php echo protege($client['email']); ?></dd>
  <dt>Carte bancaire</dt><dd><?php echo cacher_carte($client['carte_bank']); ?></dd>
</dl>

<div class="deux-colonnes espace-haut">
  <section>
    <h2>Coordonnées</h2>
    <form method="post" class="formulaire panneau">
      <div class="champ">
        <label for="tel">Téléphone</label>
        <input type="text" id="tel" name="tel" required value="<?php echo protege(trim($client['numero'])); ?>">
      </div>
      <div class="champ">
        <label for="adresse">Adresse</label>
        <input type="text" id="adresse" name="adresse" maxlength="255" value="<?php echo protege($client['adresse']); ?>">
      </div>
      <div class="boutons"><button type="submit" class="bouton">Enregistrer</button></div>
    </form>

    <h2>Carte bancaire</h2>
    <form method="post" class="formulaire panneau">
      <div class="champ">
        <label for="carte">Nouvelle carte</label>
        <input type="text" id="carte" name="carte" placeholder="16 chiffres" required>
      </div>
      <div class="boutons"><button type="submit" class="bouton">Enregistrer la carte</button></div>
    </form>
  </section>

  <section>
    <h2>Mot de passe</h2>
    <form method="post" class="formulaire panneau">
      <div class="champ">
        <label for="ancien_mdp">Mot de passe actuel</label>
        <input type="password" id="ancien_mdp" name="ancien_mdp" required>
      </div>
      <div class="champ">
        <label for="nouveau_mdp">Nouveau mot de passe</label>
        <input type="password" id="nouveau_mdp" name="nouveau_mdp" required>
      </div>
      <div class="champ">
        <label for="confirmation">Confirmation</label>
        <input type="password" id="confirmation" name="confirmation" required>
      </div>
      <div class="boutons"><button type="submit" class="bouton">Changer le mot de passe</button></div>
    </form>
  </section>
</div>

<?php include 'bas.php'; ?>
