<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

if (!isset($_SESSION['id_admin'])) {
    header('Location: connexion.php');
    exit;
}

$questions = [
    1 => ["Est-ce que l'utilisateur existe dans la BD ?",
          "SELECT id_util, nom, prenom, email FROM Utilisateur WHERE id_util = ?",
          ['Identifiant utilisateur'], ['U00000001']],
    2 => ["Est-ce que l'utilisateur demande un trajet cohérent ?",
          "SELECT depart, arrivee FROM Reservation WHERE depart <> arrivee AND id_res = ?",
          ['N° de réservation'], ['RES0000001']],
    3 => ["Quel est le rôle de l'utilisateur (admin ou client) ?",
          "SELECT U.id_util, 'Admin' AS role FROM Utilisateur U JOIN Admin A ON U.id_util = A.id_util WHERE U.id_util = ?
UNION
SELECT U.id_util, 'Client' AS role FROM Utilisateur U JOIN Client C ON U.id_util = C.id_util WHERE U.id_util = ?",
          ['Identifiant utilisateur'], ['U00000001']],
    4 => ["Le client a-t-il déjà une réservation à cette date et heure ?",
          "SELECT * FROM Reservation WHERE id_client = ? AND date_heure_rdv = ? AND statut_reservation <> 'Annulee'",
          ['Identifiant client', 'Date et heure'], ['C00000001', '2026-10-25 14:30:00']],
    5 => ["Quel est l'historique des réservations d'un client donné ?",
          "SELECT R.id_res, R.date_heure_rdv, R.statut_reservation, R.depart, R.arrivee, R.distance_km, R.plaque_immatriculation
FROM Reservation R WHERE R.id_client = ? ORDER BY R.date_heure_rdv DESC",
          ['Identifiant client'], ['C00000001']],
    6 => ["Est-ce que les informations bancaires correspondent au bon compte ?",
          "SELECT id_client, carte_bank FROM Client WHERE id_client = ? AND carte_bank = ?",
          ['Identifiant client', 'Numéro de carte'], ['C00000001', '1234567812345678']],
    7 => ["Quelles sont les réservations qui ont été annulées et par qui ?",
          "SELECT R.id_res, R.date_heure_rdv, U.nom, U.prenom
FROM Reservation R JOIN Client C ON R.id_client = C.id_client JOIN Utilisateur U ON C.id_util = U.id_util
WHERE R.statut_reservation = 'Annulee'",
          [], []],
    8 => ["Y a-t-il une voiture (citadine / SUV) disponible et sans panne ?",
          "SELECT V.plaque_immatriculation, V.nom_modele, V.niveau_batterie * 100 AS batterie_pourcentage,
       CASE WHEN S.id_SUV IS NOT NULL THEN 'SUV' WHEN C.id_cita IS NOT NULL THEN 'Citadine' END AS categorie
FROM Voiture V
LEFT JOIN SUV S ON V.plaque_immatriculation = S.plaque_immatriculation
LEFT JOIN Citadine C ON V.plaque_immatriculation = C.plaque_immatriculation
WHERE V.detection_panne = FALSE AND V.niveau_batterie > 0",
          [], []],
    9 => ["Quel est le niveau de batterie actuel du véhicule sélectionné ?",
          "SELECT plaque_immatriculation, nom_modele, niveau_batterie * 100 AS batterie_pourcentage
FROM Voiture WHERE plaque_immatriculation = ?",
          ['Plaque'], ['AA-101-BB']],
    10 => ["Dans quel garage la panne du véhicule est-elle traitée ?",
          "SELECT V.plaque_immatriculation, V.nom_modele, P.id_panne, P.cause, P.statut_panne, G.id_garage, G.adresse
FROM Voiture V
JOIN Panne P ON V.plaque_immatriculation = P.plaque_immatriculation
JOIN Garage G ON P.id_garage = G.id_garage
WHERE V.plaque_immatriculation = ? AND V.detection_panne = TRUE
ORDER BY P.date_de_demande DESC",
          ['Plaque'], ['EE-303-FF']],
    11 => ["Combien de réservations et de kilomètres pour chaque client ? (GROUP BY)",
          "SELECT U.nom, U.prenom, COUNT(R.id_res) AS nb_reservations, SUM(R.distance_km) AS km_total
FROM Client C
JOIN Utilisateur U ON U.id_util = C.id_util
LEFT JOIN Reservation R ON R.id_client = C.id_client
GROUP BY U.nom, U.prenom
ORDER BY nb_reservations DESC",
          [], []],
    12 => ["Quelles voitures n'ont jamais été réservées ? (requête imbriquée)",
          "SELECT plaque_immatriculation, nom_modele FROM Voiture
WHERE plaque_immatriculation NOT IN (SELECT plaque_immatriculation FROM Reservation)",
          [], []],
    13 => ["Quelles voitures ont une batterie supérieure à la moyenne ? (requête imbriquée + AVG)",
          "SELECT plaque_immatriculation, nom_modele, niveau_batterie FROM Voiture
WHERE niveau_batterie > (SELECT AVG(niveau_batterie) FROM Voiture)
ORDER BY niveau_batterie DESC",
          [], []],
];

$num = (int) ($_GET['num'] ?? 1);
if (!isset($questions[$num])) {
    $num = 1;
}
$texte = $questions[$num][0];
$sql = $questions[$num][1];
$noms = $questions[$num][2];
$valeurs = $questions[$num][3];
for ($i = 0; $i < count($valeurs); $i++) {
    if (isset($_GET['valeur' . $i])) {
        $valeurs[$i] = trim($_GET['valeur' . $i]);
    }
}
if ($num == 3) {
    $valeurs[1] = $valeurs[0];
}

$resultat = [];
$erreur = '';
try {
    $req = $bd->prepare($sql);
    $req->execute($valeurs);
    $resultat = $req->fetchAll();
} catch (PDOException $e) {
    $erreur = 'La base a refusé une des valeurs (vérifiez le format, par exemple la date).';
}

$titre = 'Requêtes du rapport';
$page = 'requetes.php';
include 'haut.php';
?>

<h1>Requêtes du rapport</h1>

<form method="get" class="filtres">
  <div class="champ">
    <label for="num">Question</label>
    <select id="num" name="num" onchange="this.form.submit()">
      <?php foreach ($questions as $n => $q) { ?>
        <option value="<?php echo $n; ?>" <?php if ($n == $num) { echo 'selected'; } ?>>Q<?php echo $n . '. ' . protege($q[0]); ?></option>
      <?php } ?>
    </select>
  </div>
  <button type="submit" class="bouton-secondaire">Afficher</button>
</form>

<section class="panneau">
  <h2>Q<?php echo $num . '. ' . protege($texte); ?></h2>

  <?php if (count($noms) > 0) { ?>
    <form method="get" class="filtres">
      <input type="hidden" name="num" value="<?php echo $num; ?>">
      <?php for ($i = 0; $i < count($noms); $i++) { ?>
        <div class="champ">
          <label for="valeur<?php echo $i; ?>"><?php echo $noms[$i]; ?></label>
          <input type="text" id="valeur<?php echo $i; ?>" name="valeur<?php echo $i; ?>" value="<?php echo protege($valeurs[$i]); ?>">
        </div>
      <?php } ?>
      <button type="submit" class="bouton">Exécuter</button>
    </form>
  <?php } ?>

  <pre class="code-sql"><?php echo protege($sql); ?></pre>
  <?php if (count($valeurs) > 0) { ?>
    <p class="discret">Valeurs utilisées à la place des ? : <?php echo protege(implode(' ; ', $valeurs)); ?></p>
  <?php } ?>

  <?php if ($erreur != '') { ?>
    <p class="message message-erreur"><?php echo $erreur; ?></p>
  <?php } elseif (count($resultat) == 0) { ?>
    <p class="message message-info">Aucun résultat (0 ligne).</p>
  <?php } else { ?>
    <div class="table-defile">
      <table class="tableau">
        <tr>
          <?php foreach (array_keys($resultat[0]) as $colonne) { echo '<th>' . protege($colonne) . '</th>'; } ?>
        </tr>
        <?php foreach ($resultat as $ligne) { ?>
          <tr>
            <?php foreach ($ligne as $colonne => $valeur) {
                if ($colonne == 'carte_bank') {
                    $valeur = cacher_carte($valeur);
                } elseif ($valeur === true) {
                    $valeur = 'Oui';
                } elseif ($valeur === false) {
                    $valeur = 'Non';
                } elseif ($valeur === null) {
                    $valeur = 'NULL';
                }
                echo '<td>' . protege($valeur) . '</td>';
            } ?>
          </tr>
        <?php } ?>
      </table>
    </div>
    <p class="discret"><?php echo count($resultat); ?> ligne(s)</p>
  <?php } ?>
</section>

<?php include 'bas.php'; ?>
