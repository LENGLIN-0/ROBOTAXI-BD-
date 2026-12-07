<?php
require '../commun/connexion_bd.php';
require '../commun/fonctions.php';

if (!isset($_SESSION['id_client'])) {
    header('Location: connexion.php');
    exit;
}
$id_client = $_SESSION['id_client'];
$erreur = '';
$etape = $_POST['etape'] ?? '';

if ($etape == 'prix') {
    $depart = trim($_POST['depart']);
    $arrivee = trim($_POST['arrivee']);
    $plaque = $_POST['plaque'] ?? '';
    $distance = str_replace(',', '.', $_POST['distance']);
    $date = str_replace('T', ' ', $_POST['date_heure']) . ':00';

    if ($depart == '' || $arrivee == '') {
        $erreur = "Indiquez le départ et l'arrivée.";
    } elseif ($depart == $arrivee) {
        $erreur = "Le départ et l'arrivée doivent être différents.";
    } elseif (!is_numeric($distance) || $distance <= 0 || $distance > 99999) {
        $erreur = 'La distance doit être un nombre de kilomètres positif.';
    } elseif (strtotime($date) === false || strtotime($date) <= time()) {
        $erreur = 'Choisissez une date et une heure dans le futur.';
    } else {
        $req = $bd->prepare("SELECT V.nom_modele, COALESCE(S.coef_tarif, C.coef_tarif, 1) AS coef_tarif
                               FROM Voiture V
                               LEFT JOIN SUV S      ON S.plaque_immatriculation = V.plaque_immatriculation
                               LEFT JOIN Citadine C ON C.plaque_immatriculation = V.plaque_immatriculation
                              WHERE V.plaque_immatriculation = ?
                                AND V.detection_panne = FALSE AND V.niveau_batterie > 0");
        $req->execute([$plaque]);
        $voiture = $req->fetch();

        $req = $bd->prepare("SELECT id_res FROM Reservation
                              WHERE id_client = ? AND date_heure_rdv = ? AND statut_reservation <> 'Annulee'");
        $req->execute([$id_client, date('Y-m-d H:i:s', strtotime($date))]);
        $deja_reserve = $req->fetch();

        if (!$voiture) {
            $erreur = "Cette voiture n'est pas disponible, choisissez-en une autre.";
        } elseif ($deja_reserve) {
            $erreur = 'Vous avez déjà une réservation à cette date et à cette heure.';
        } else {
            $_SESSION['attente'] = [
                'depart'   => $depart,
                'arrivee'  => $arrivee,
                'date'     => date('Y-m-d H:i:s', strtotime($date)),
                'distance' => round($distance, 2),
                'plaque'   => $plaque,
                'modele'   => $voiture['nom_modele'],
                'coef'     => $voiture['coef_tarif'],
                'prix'     => calculer_prix($distance, $voiture['coef_tarif']),
            ];
        }
    }
}

if ($etape == 'abandonner') {
    unset($_SESSION['attente']);
    $_SESSION['message'] = "Réservation abandonnée, rien n'a été enregistré.";
    header('Location: reserver.php');
    exit;
}

if ($etape == 'confirmer' && isset($_SESSION['attente'])) {
    $attente = $_SESSION['attente'];
    $carte = str_replace(' ', '', $_POST['carte']);

    $req = $bd->prepare('SELECT id_client FROM Client WHERE id_client = ? AND carte_bank = ?');
    $req->execute([$id_client, $carte]);

    if (!$req->fetch()) {
        $erreur = 'Ce numéro de carte ne correspond pas à la carte enregistrée sur votre compte.';
    } else {
        try {
            $bd->beginTransaction();
            $id_res = nouvel_id($bd, 'Reservation', 'id_res', 'RES', 7);
            $req = $bd->prepare("INSERT INTO Reservation (id_res, date_heure_rdv, statut_reservation, depart, arrivee,
                                                          distance_km, id_client, plaque_immatriculation)
                                 VALUES (?, ?, 'Confirmee', ?, ?, ?, ?, ?)");
            $req->execute([$id_res, $attente['date'], $attente['depart'], $attente['arrivee'],
                           $attente['distance'], $id_client, $attente['plaque']]);
            $bd->commit();

            unset($_SESSION['attente']);
            $_SESSION['message'] = "Réservation $id_res confirmée, montant : " . euros($attente['prix']) . '.';
            header('Location: mes_reservations.php');
            exit;
        } catch (PDOException $e) {
            $bd->rollBack();
            $erreur = 'La base de données a refusé cette réservation.';
        }
    }
}

$req = $bd->prepare('SELECT carte_bank FROM Client WHERE id_client = ?');
$req->execute([$id_client]);
$carte_client = $req->fetch()['carte_bank'];

$voitures = voitures_disponibles($bd);

$titre = 'Réserver un taxi';
$page = 'reserver.php';
include 'haut.php';

if ($erreur != '') {
    echo '<p class="message message-erreur">' . protege($erreur) . '</p>';
}

if (isset($_SESSION['attente'])) {
    $a = $_SESSION['attente'];
    ?>
    <h1>Votre trajet</h1>
    <p class="discret">Vérifiez le trajet et le prix, puis confirmez.</p>

    <div class="billet">
      <div class="trajet">
        <div class="trajet-lieu"><span>Départ</span><strong><?php echo protege($a['depart']); ?></strong></div>
        <div class="trajet-voie"></div>
        <div class="trajet-lieu"><span>Arrivée</span><strong><?php echo protege($a['arrivee']); ?></strong></div>
      </div>
      <div class="billet-corps">
        <dl class="billet-details">
          <div><dt>Rendez-vous</dt><dd><?php echo date_heure_fr($a['date']); ?></dd></div>
          <div><dt>Voiture</dt><dd><?php echo protege($a['modele']); ?></dd></div>
          <div><dt>Plaque</dt><dd><?php echo afficher_plaque($a['plaque']); ?></dd></div>
          <div><dt>Distance</dt><dd><?php echo $a['distance']; ?> km</dd></div>
        </dl>
        <div class="billet-prix">
          <span><?php echo $a['distance']; ?> km × 1,50 € × coefficient <?php echo $a['coef']; ?></span>
          <strong><?php echo euros($a['prix']); ?></strong>
        </div>

        <?php if ($carte_client == null) { ?>
          <p class="message message-attention">Aucune carte n'est enregistrée sur votre compte :
            <a href="profil.php">ajoutez une carte dans votre profil</a>, puis revenez confirmer.</p>
        <?php } ?>

        <form method="post" class="formulaire">
          <div class="champ">
            <label for="carte">Numéro de votre carte enregistrée (<?php echo cacher_carte($carte_client); ?>)</label>
            <input type="text" id="carte" name="carte" placeholder="16 chiffres">
          </div>
          <div class="boutons">
            <button type="submit" name="etape" value="confirmer" class="bouton">Confirmer et payer <?php echo euros($a['prix']); ?></button>
            <button type="submit" name="etape" value="abandonner" class="bouton-secondaire">Abandonner</button>
          </div>
        </form>
      </div>
    </div>
    <?php
} else {
    ?>
    <h1>Réserver un taxi</h1>
    <form method="post" class="formulaire panneau colonne">
      <input type="hidden" name="etape" value="prix">
      <div class="rangee">
        <div class="champ">
          <label for="depart">Départ</label>
          <input type="text" id="depart" name="depart" maxlength="255" required
                 value="<?php echo protege($_POST['depart'] ?? $_GET['depart'] ?? ''); ?>">
        </div>
        <div class="champ">
          <label for="arrivee">Arrivée</label>
          <input type="text" id="arrivee" name="arrivee" maxlength="255" required
                 value="<?php echo protege($_POST['arrivee'] ?? $_GET['arrivee'] ?? ''); ?>">
        </div>
      </div>
      <div class="rangee">
        <div class="champ">
          <label for="date_heure">Date et heure du rendez-vous</label>
          <input type="datetime-local" id="date_heure" name="date_heure" required
                 value="<?php echo protege($_POST['date_heure'] ?? date('Y-m-d\TH:00', time() + 3600)); ?>">
        </div>
        <div class="champ">
          <label for="distance">Distance (km)</label>
          <input type="text" id="distance" name="distance" required value="<?php echo protege($_POST['distance'] ?? ''); ?>">
        </div>
      </div>
      <div class="champ">
        <label for="plaque">Voiture</label>
        <select id="plaque" name="plaque" required>
          <?php foreach ($voitures as $v) { ?>
            <option value="<?php echo $v['plaque_immatriculation']; ?>"<?php if (($_POST['plaque'] ?? '') == $v['plaque_immatriculation']) { echo ' selected'; } ?>>
              <?php echo protege($v['plaque_immatriculation'] . ' - ' . $v['nom_modele'] . ' (' . $v['categorie'] . ', '
                    . $v['nb_place'] . ' places, ' . euros(1.50 * $v['coef_tarif']) . ' / km)'); ?>
            </option>
          <?php } ?>
        </select>
      </div>
      <div class="boutons">
        <button type="submit" class="bouton">Calculer le prix</button>
      </div>
    </form>
    <?php
}

include 'bas.php';
