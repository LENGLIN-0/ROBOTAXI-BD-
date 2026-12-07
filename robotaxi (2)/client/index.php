<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

$voitures = voitures_disponibles($bd);

$titre = 'Accueil';
$page = 'index.php';
include 'haut.php';
?>

<section class="accueil">
  <div>
    <h1>Où allez-vous&nbsp;?</h1>
    <p>Un taxi autonome vient vous chercher. Indiquez votre trajet : le prix s'affiche avant que vous confirmiez.</p>
  </div>
  <form method="get" action="reserver.php" class="formulaire">
    <div class="champ">
      <label for="depart">Départ</label>
      <input type="text" id="depart" name="depart" placeholder="Cergy" required>
    </div>
    <div class="champ">
      <label for="arrivee">Arrivée</label>
      <input type="text" id="arrivee" name="arrivee" placeholder="Paris" required>
    </div>
    <div class="boutons">
      <button type="submit" class="bouton">Choisir une voiture</button>
    </div>
  </form>
</section>

<h2>Voitures disponibles maintenant</h2>
<p class="discret">Prix : 1,50 € par km, multiplié par le coefficient de la voiture.</p>

<?php if (count($voitures) == 0) { ?>
  <p class="discret">Aucune voiture n'est disponible pour le moment.</p>
<?php } else { ?>
  <div class="table-defile">
    <table class="tableau">
      <tr>
        <th>Plaque</th><th>Modèle</th><th>Catégorie</th><th class="nombre">Places</th>
        <th>Batterie</th><th class="nombre">Prix au km</th>
      </tr>
      <?php foreach ($voitures as $v) { ?>
        <tr>
          <td><?php echo afficher_plaque($v['plaque_immatriculation']); ?></td>
          <td><?php echo protege($v['nom_modele']); ?></td>
          <td><?php echo $v['categorie']; ?></td>
          <td class="nombre"><?php echo $v['nb_place']; ?></td>
          <td><?php echo afficher_batterie($v['niveau_batterie']); ?></td>
          <td class="nombre"><?php echo euros(1.50 * $v['coef_tarif']); ?></td>
        </tr>
      <?php } ?>
    </table>
  </div>
<?php } ?>

<?php include 'bas.php'; ?>
