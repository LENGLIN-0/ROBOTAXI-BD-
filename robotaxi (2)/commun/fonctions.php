<?php

function protege($texte)
{
    return htmlspecialchars((string) $texte);
}

function calculer_prix($distance, $coef)
{
    return round($distance * 1.50 * $coef, 2);
}

function nouvel_id($bd, $table, $colonne, $prefixe, $nb_chiffres)
{
    $max = 0;
    $req = $bd->query("SELECT $colonne FROM $table");
    while ($ligne = $req->fetch(PDO::FETCH_NUM)) {
        $id = $ligne[0];
        $debut = substr($id, 0, strlen($prefixe));
        $reste = substr($id, strlen($prefixe));
        if ($debut == $prefixe && ctype_digit($reste) && (int) $reste > $max) {
            $max = (int) $reste;
        }
    }
    return $prefixe . str_pad($max + 1, $nb_chiffres, '0', STR_PAD_LEFT);
}

function verifier_mdp($bd, $mdp_saisi, $id_util, $mdp_base)
{
    if (password_verify($mdp_saisi, $mdp_base)) {
        return true;
    }
    $deja_hache = (substr($mdp_base, 0, 4) == '$2y$');
    if (!$deja_hache && $mdp_base != 'a_definir' && $mdp_saisi === $mdp_base) {
        $req = $bd->prepare('UPDATE Utilisateur SET mdp = ? WHERE id_util = ?');
        $req->execute([password_hash($mdp_saisi, PASSWORD_DEFAULT), $id_util]);
        return true;
    }
    return false;
}

function voitures_disponibles($bd)
{
    $req = $bd->query("
        SELECT V.plaque_immatriculation, V.nom_modele, V.nb_place, V.niveau_batterie,
               CASE WHEN S.id_SUV IS NOT NULL THEN 'SUV' ELSE 'Citadine' END AS categorie,
               COALESCE(S.coef_tarif, C.coef_tarif, 1) AS coef_tarif
          FROM Voiture V
          LEFT JOIN SUV S      ON S.plaque_immatriculation = V.plaque_immatriculation
          LEFT JOIN Citadine C ON C.plaque_immatriculation = V.plaque_immatriculation
         WHERE V.detection_panne = FALSE AND V.niveau_batterie > 0
         ORDER BY categorie, V.plaque_immatriculation");
    return $req->fetchAll();
}

function afficher_plaque($plaque)
{
    return '<span class="plaque"><span class="plaque-ue">F</span>' . protege($plaque) . '</span>';
}

function afficher_batterie($niveau)
{
    $pourcent = round($niveau * 100);
    if ($pourcent < 30) {
        $couleur = 'faible';
    } elseif ($pourcent < 60) {
        $couleur = 'moyenne';
    } else {
        $couleur = 'bonne';
    }
    return '<span class="batterie batterie-' . $couleur . '"><span class="batterie-corps">'
         . '<span class="batterie-niveau" style="width:' . $pourcent . '%"></span></span>'
         . '<span class="batterie-texte">' . $pourcent . ' %</span></span>';
}

function afficher_statut($statut)
{
    if ($statut == 'Confirmee') {
        return '<span class="pastille pastille-info">Confirmée</span>';
    } elseif ($statut == 'Terminee') {
        return '<span class="pastille pastille-ok">Terminée</span>';
    } else {
        return '<span class="pastille pastille-neutre">Annulée</span>';
    }
}

function date_heure_fr($date)
{
    return date('d/m/Y à H:i', strtotime($date));
}

function date_fr($date)
{
    if ($date == null) {
        return '';
    }
    return date('d/m/Y', strtotime($date));
}

function euros($montant)
{
    return number_format($montant, 2, ',', ' ') . ' €';
}

function cacher_carte($carte)
{
    if ($carte == null) {
        return 'aucune carte enregistrée';
    }
    return '•••• ' . substr($carte, -4);
}
