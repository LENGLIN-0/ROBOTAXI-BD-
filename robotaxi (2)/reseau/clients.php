<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

if (!isset($_SESSION['id_admin'])) {
    header('Location: connexion.php');
    exit;
}

$clients = $bd->query('SELECT C.id_client, U.nom, U.prenom, U.email, C.numero,
                              COUNT(R.id_res) AS nb_reservations,
                              SUM(R.distance_km) AS km_total
                         FROM Client C
                         JOIN Utilisateur U ON U.id_util = C.id_util
                         LEFT JOIN Reservation R ON R.id_client = C.id_client
                        GROUP BY C.id_client, U.nom, U.prenom, U.email, C.numero
                        ORDER BY nb_reservations DESC, U.nom')->fetchAll();

$titre = 'Clients';
$page = 'clients.php';
include 'haut.php';
?>

<h1>Clients</h1>
<p class="discret"><?php echo count($clients); ?> client(s).</p>

<div class="table-defile">
  <table class="tableau">
    <tr>
      <th>Identifiant</th><th>Nom</th><th>Email</th><th>Téléphone</th>
      <th class="nombre">Réservations</th><th class="nombre">Kilomètres</th>
    </tr>
    <?php foreach ($clients as $c) { ?>
      <tr>
        <td><?php echo $c['id_client']; ?></td>
        <td><?php echo protege($c['prenom'] . ' ' . $c['nom']); ?></td>
        <td><?php echo protege($c['email']); ?></td>
        <td><?php echo $c['numero']; ?></td>
        <td class="nombre"><?php echo $c['nb_reservations']; ?></td>
        <td class="nombre"><?php echo $c['km_total'] ?? 0; ?></td>
      </tr>
    <?php } ?>
  </table>
</div>

<?php include 'bas.php'; ?>
