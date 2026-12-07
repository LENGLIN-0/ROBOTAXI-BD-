<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

$erreur = '';

if (isset($_POST['email'])) {
    $nom = trim($_POST['nom']);
    $prenom = trim($_POST['prenom']);
    $email = trim($_POST['email']);
    $tel = str_replace(' ', '', $_POST['tel']);
    $adresse = trim($_POST['adresse']);
    $carte = str_replace(' ', '', $_POST['carte']);
    $mdp = $_POST['mdp'];
    $mdp2 = $_POST['mdp2'];

    $req = $bd->prepare('SELECT id_util FROM Utilisateur WHERE email = ?');
    $req->execute([$email]);
    $email_pris = $req->fetch();

    if ($nom == '' || $prenom == '' || strlen($nom) > 50 || strlen($prenom) > 50) {
        $erreur = 'Indiquez votre nom et votre prénom (50 caractères au plus).';
    } elseif (!preg_match('/^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/', $email)) {
        $erreur = "L'adresse email n'est pas valide.";
    } elseif ($email_pris) {
        $erreur = 'Cette adresse email est déjà utilisée.';
    } elseif (!preg_match('/^0[1-9][0-9]{8}$/', $tel)) {
        $erreur = 'Le téléphone doit avoir 10 chiffres (ex : 0612345678).';
    } elseif ($carte != '' && !preg_match('/^[0-9]{16}$/', $carte)) {
        $erreur = 'La carte bancaire doit avoir 16 chiffres.';
    } elseif (strlen($mdp) < 8) {
        $erreur = 'Le mot de passe doit faire au moins 8 caractères.';
    } elseif ($mdp != $mdp2) {
        $erreur = 'Les deux mots de passe ne sont pas identiques.';
    } else {
        if ($adresse == '') {
            $adresse = null;
        }
        if ($carte == '') {
            $carte = null;
        }
        try {
            $bd->beginTransaction();
            $id_util = nouvel_id($bd, 'Utilisateur', 'id_util', 'U', 8);
            $id_client = nouvel_id($bd, 'Client', 'id_client', 'C', 8);

            $req = $bd->prepare('INSERT INTO Utilisateur (id_util, nom, prenom, email, mdp) VALUES (?, ?, ?, ?, ?)');
            $req->execute([$id_util, $nom, $prenom, $email, password_hash($mdp, PASSWORD_DEFAULT)]);

            $req = $bd->prepare("INSERT INTO Client (id_client, numero, adresse, carte_bank, localisation, id_util)
                                 VALUES (?, ?, ?, ?, '49.0369, 2.0761', ?)");
            $req->execute([$id_client, $tel, $adresse, $carte, $id_util]);

            $bd->commit();

            session_regenerate_id(true);
            $_SESSION['id_client'] = $id_client;
            $_SESSION['message'] = "Bienvenue $prenom, votre compte client $id_client est créé.";
            header('Location: index.php');
            exit;
        } catch (PDOException $e) {
            $bd->rollBack();
            $erreur = 'La base de données a refusé ces informations.';
        }
    }
}

$titre = 'Créer un compte';
$page = 'inscription.php';
include 'haut.php';
?>

<div class="colonne">
  <h1>Créer un compte</h1>
  <?php if ($erreur != '') { echo '<p class="message message-erreur">' . protege($erreur) . '</p>'; } ?>

  <form method="post" class="formulaire panneau">
    <div class="rangee">
      <div class="champ">
        <label for="prenom">Prénom</label>
        <input type="text" id="prenom" name="prenom" maxlength="50" required value="<?php echo protege($_POST['prenom'] ?? ''); ?>">
      </div>
      <div class="champ">
        <label for="nom">Nom</label>
        <input type="text" id="nom" name="nom" maxlength="50" required value="<?php echo protege($_POST['nom'] ?? ''); ?>">
      </div>
    </div>
    <div class="rangee">
      <div class="champ">
        <label for="email">Adresse email</label>
        <input type="email" id="email" name="email" required value="<?php echo protege($_POST['email'] ?? ''); ?>">
      </div>
      <div class="champ">
        <label for="tel">Téléphone</label>
        <input type="text" id="tel" name="tel" placeholder="0612345678" required value="<?php echo protege($_POST['tel'] ?? ''); ?>">
      </div>
    </div>
    <div class="champ">
      <label for="adresse">Adresse <span class="discret">(facultatif)</span></label>
      <input type="text" id="adresse" name="adresse" maxlength="255" value="<?php echo protege($_POST['adresse'] ?? ''); ?>">
    </div>
    <div class="champ">
      <label for="carte">Carte bancaire <span class="discret">(facultatif, nécessaire pour confirmer une réservation)</span></label>
      <input type="text" id="carte" name="carte" placeholder="16 chiffres" value="<?php echo protege($_POST['carte'] ?? ''); ?>">
    </div>
    <div class="rangee">
      <div class="champ">
        <label for="mdp">Mot de passe <span class="discret">(8 caractères au moins)</span></label>
        <input type="password" id="mdp" name="mdp" required>
      </div>
      <div class="champ">
        <label for="mdp2">Confirmation du mot de passe</label>
        <input type="password" id="mdp2" name="mdp2" required>
      </div>
    </div>
    <div class="boutons">
      <button type="submit" class="bouton">Créer mon compte</button>
      <a href="connexion.php">J'ai déjà un compte</a>
    </div>
  </form>
</div>

<?php include 'bas.php'; ?>
