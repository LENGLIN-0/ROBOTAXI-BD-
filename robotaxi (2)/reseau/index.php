<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

if (!isset($_SESSION['id_admin'])) {
    header('Location: connexion.php');
    exit;
}

$nb_voitures = $bd->query('SELECT COUNT(*) FROM Voiture')->fetchColumn();
$nb_dispo = $bd->query('SELECT COUNT(*) FROM Voiture WHERE detection_panne = FALSE AND niveau_batterie > 0')->fetchColumn();
$nb_en_panne = $bd->query('SELECT COUNT(*) FROM Voiture WHERE detection_panne = TRUE')->fetchColumn();
$batterie_moy = $bd->query('SELECT AVG(niveau_batterie) FROM Voiture')->fetchColumn();

$par_statut = $bd->query('SELECT statut_reservation, COUNT(*) AS nb
                            FROM Reservation
                           GROUP BY statut_reservation
                           ORDER BY statut_reservation')->fetchAll();

$pannes = $bd->query('SELECT P.id_panne, P.cause, P.date_de_demande, P.plaque_immatriculation, G.id_garage
                        FROM Panne P JOIN Garage G ON G.id_garage = P.id_garage
                       WHERE P.statut_panne = FALSE
                       ORDER BY P.date_de_demande')->fetchAll();

$batteries_faibles = $bd->query('SELECT plaque_immatriculation, nom_modele, niveau_batterie
                                   FROM Voiture WHERE niveau_batterie < 0.30
                                  ORDER BY niveau_batterie')->fetchAll();

$titre = 'Tableau de bord';
$page = 'index.php';
include 'haut.php';
?>

<h1>Tableau de bord</h1>

<dl class="chiffres">
  <div><dt>Voitures</dt><dd><?php echo $nb_voitures; ?></dd></div>
  <div><dt>Disponibles</dt><dd><?php echo $nb_dispo; ?></dd></div>
  <div><dt>Panne détectée</dt><dd><?php echo $nb_en_panne; ?></dd></div>
  <div><dt>Batterie moyenne</dt><dd><?php echo round($batterie_moy * 100); ?> %</dd></div>
</dl>

<div class="deux-colonnes">
  <section>
    <h2>Réservations par statut</h2>
    <div class="table-defile">
      <table class="tableau">
        <tr><th>Statut</th><th class="nombre">Nombre</th></tr>
        <?php foreach ($par_statut as $s) { ?>
          <tr>
            <td><?php echo afficher_statut($s['statut_reservation']); ?></td>
            <td class="nombre"><?php echo $s['nb']; ?></td>
          </tr>
        <?php } ?>
      </table>
    </div>

    <h2>Batteries sous 30 %</h2>
    <?php if (count($batteries_faibles) == 0) { ?>
      <p class="discret">Aucune voiture n'a une batterie faible.</p>
    <?php } else { ?>
      <div class="table-defile">
        <table class="tableau">
          <?php foreach ($batteries_faibles as $v) { ?>
            <tr>
              <td><a href="voiture.php?plaque=<?php echo $v['plaque_immatriculation']; ?>"><?php echo afficher_plaque($v['plaque_immatriculation']); ?></a></td>
              <td><?php echo protege($v['nom_modele']); ?></td>
              <td><?php echo afficher_batterie($v['niveau_batterie']); ?></td>
            </tr>
          <?php } ?>
        </table>
      </div>
    <?php } ?>
  </section>

  <section>
    <h2>Pannes en cours au garage</h2>
    <?php if (count($pannes) == 0) { ?>
      <p class="discret">Aucune panne en cours.</p>
    <?php } else { ?>
      <div class="table-defile">
        <table class="tableau">
          <tr><th>Voiture</th><th>Cause</th><th>Garage</th></tr>
          <?php foreach ($pannes as $p) { ?>
            <tr>
              <td><?php echo afficher_plaque($p['plaque_immatriculation']); ?></td>
              <td><?php echo protege($p['cause']); ?></td>
              <td><?php echo $p['id_garage']; ?><br><span class="discret">depuis le <?php echo date_fr($p['date_de_demande']); ?></span></td>
            </tr>
          <?php } ?>
        </table>
      </div>
    <?php } ?>
  </section>
</div>

<?php include 'bas.php'; ?>
