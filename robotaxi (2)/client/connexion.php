<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

$erreur = '';

if (isset($_POST['email'])) {
    $email = trim($_POST['email']);
    $mdp = $_POST['mdp'];

    $req = $bd->prepare('SELECT U.id_util, U.prenom, U.mdp, C.id_client
                           FROM Utilisateur U
                           LEFT JOIN Client C ON C.id_util = U.id_util
                          WHERE U.email = ?');
    $req->execute([$email]);
    $util = $req->fetch();

    if (!$util || !verifier_mdp($bd, $mdp, $util['id_util'], $util['mdp'])) {
        $erreur = 'Email ou mot de passe incorrect.';
    } elseif ($util['id_client'] == null) {
        $erreur = "Ce compte n'est pas un compte client (compte administrateur : utilisez le site réseau).";
    } else {
        session_regenerate_id(true);
        $_SESSION['id_client'] = $util['id_client'];
        $_SESSION['message'] = 'Bonjour ' . $util['prenom'] . ', vous êtes connecté.';
        header('Location: index.php');
        exit;
    }
}

$titre = 'Se connecter';
$page = 'connexion.php';
include 'haut.php';
?>

<div class="page-seule">
  <h1>Se connecter</h1>
  <?php if ($erreur != '') { echo '<p class="message message-erreur">' . protege($erreur) . '</p>'; } ?>

  <form method="post" class="formulaire panneau">
    <div class="champ">
      <label for="email">Adresse email</label>
      <input type="email" id="email" name="email" required>
    </div>
    <div class="champ">
      <label for="mdp">Mot de passe</label>
      <input type="password" id="mdp" name="mdp" required>
    </div>
    <div class="boutons">
      <button type="submit" class="bouton">Se connecter</button>
    </div>
  </form>
  <p class="discret espace-haut">Pas encore de compte ? <a href="inscription.php">Créer un compte</a></p>
</div>

<?php include 'bas.php'; ?>
