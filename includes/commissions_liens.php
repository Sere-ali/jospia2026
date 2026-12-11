<?php
/**
 * Liens signés vers la base de chaque commission (lecture seule, sans compte), valables 24 heures.
 * La clé de signature est une variable d'environnement (COMMISSIONS_CLE) : elle n'est jamais dans le code.
 * Le lien contient la date limite (timestamp) et une signature qui couvre la commission et cette date.
 */
const COMMISSIONS_DUREE = 86400; // 24 heures

function commissionCle() {
    return trim((string)getenv('COMMISSIONS_CLE'));
}

function commissionSignature($sigle, $expire) {
    $cle = commissionCle();
    if ($cle === '') return null;
    return substr(hash_hmac('sha256', mb_strtoupper(trim((string)$sigle), 'UTF-8') . '|' . (int)$expire, $cle), 0, 24);
}

/** Lien valable 24 heures à partir de maintenant (ou de $depuis si fourni). */
function commissionLien($sigle, $depuis = null) {
    $expire = ($depuis ?? time()) + COMMISSIONS_DUREE;
    $sig = commissionSignature($sigle, $expire);
    return $sig === null ? '' : urlSite() . '/commission/' . $sig . '/' . $expire;
}

/**
 * Retrouve la commission correspondant à un lien.
 * Renvoie ['sigle' => ..., 'expire' => ...] si le lien est valide, sinon ['erreur' => 'expire'|'invalide'].
 */
/** Commissions acceptées : la liste du site, plus les noms saisis pour les membres inscrits. */
function commissionsAcceptees($pdo) {
    $noms = listeCommissions();
    try {
        foreach ($pdo->query("SELECT DISTINCT commission FROM membres_commission WHERE commission IS NOT NULL AND commission <> ''")->fetchAll(PDO::FETCH_COLUMN) as $n) {
            $noms[] = $n;
        }
    } catch (Throwable $e) {}
    $resultat = [];
    foreach ($noms as $n) {
        $m = mb_strtoupper(trim((string)$n), 'UTF-8');
        if ($m !== '') $resultat[$m] = true;
    }
    return array_keys($resultat);
}

function commissionDepuisLien($sig, $expire, $pdo) {
    if (commissionCle() === '' || !is_string($sig) || !preg_match('/^[a-f0-9]{24}$/', $sig) || !preg_match('/^\d{10}$/', (string)$expire)) {
        return ['erreur' => 'invalide'];
    }
    foreach (commissionsAcceptees($pdo) as $sigle) {
        if (hash_equals(commissionSignature($sigle, $expire), $sig)) {
            return (int)$expire < time() ? ['erreur' => 'expire'] : ['sigle' => $sigle, 'expire' => (int)$expire];
        }
    }
    return ['erreur' => 'invalide'];
}
