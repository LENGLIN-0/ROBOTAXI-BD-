<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

$erreur = '';

if (isset($_POST['email'])) {
    $email = trim($_POST['email']);
    $mdp = $_POST['mdp'];
    $cle = trim($_POST['cle_admin']);

    $req = $bd->prepare('SELECT U.id_util, U.nom, U.prenom, U.mdp, A.id_admin, A.cle_admin
                           FROM Utilisateur U
                           JOIN Admin A ON A.id_util = U.id_util
                          WHERE U.email = ?');
    $req->execute([$email]);
    $admin = $req->fetch();

    if ($admin && $cle == $admin['cle_admin'] && verifier_mdp($bd, $mdp, $admin['id_util'], $admin['mdp'])) {
        session_regenerate_id(true);
        $_SESSION['id_admin'] = $admin['id_admin'];
        $_SESSION['nom_admin'] = $admin['prenom'] . ' ' . $admin['nom'];
        $_SESSION['message'] = 'Bonjour ' . $admin['prenom'] . ', vous êtes connecté à la gestion du réseau.';
        header('Location: index.php');
        exit;
    }
    $erreur = "Identifiants incorrects, ou ce compte n'est pas administrateur.";
}

$titre = 'Connexion';
$page = 'connexion.php';
include 'haut.php';
?>

<div class="page-seule">
  <h1>Gestion du réseau</h1>
  <p class="discret">Espace réservé aux administrateurs de la flotte RoboTaxi.</p>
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
    <div class="champ">
      <label for="cle_admin">Clé administrateur</label>
      <input type="password" id="cle_admin" name="cle_admin" required>
    </div>
    <div class="boutons"><button type="submit" class="bouton">Se connecter</button></div>
  </form>
  <p class="discret espace-haut"><a href="../client/index.php">Aller au site client</a></p>
</div>

<?php include 'bas.php'; ?>
