<?php
/**
 * Liens signés vers la base de chaque commission (lecture seule, sans compte).
 * La clé de signature est une variable d'environnement (COMMISSIONS_CLE) : elle n'est jamais dans le code.
 * Le lien ne contient qu'une signature : la page retrouve la commission en la comparant à la liste officielle.
 */
function commissionCle() {
    return trim((string)getenv('COMMISSIONS_CLE'));
}

function commissionSignature($sigle) {
    $cle = commissionCle();
    if ($cle === '') return null;
    return substr(hash_hmac('sha256', mb_strtoupper(trim((string)$sigle), 'UTF-8'), $cle), 0, 24);
}

function commissionLien($sigle) {
    $sig = commissionSignature($sigle);
    return $sig === null ? '' : urlSite() . '/commission/' . $sig;
}

/** Retrouve la commission correspondant à une signature, ou null. */
function commissionDepuisSignature($sig) {
    if (commissionCle() === '' || !is_string($sig) || $sig === '') return null;
    foreach (listeCommissions() as $c) {
        if (hash_equals(commissionSignature($c), $sig)) {
            return mb_strtoupper(trim($c), 'UTF-8');
        }
    }
    return null;
}
