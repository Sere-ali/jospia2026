<?php
/**
 * Détoure en arrière-plan toutes les photos existantes (séminaristes et membres) qui ne le sont pas encore.
 * Lancé au démarrage du conteneur (docker-entrypoint.sh). Idempotent : les photos déjà traitées sont ignorées.
 * Usage : php tools/detourer_lot.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

// Un seul traitement à la fois
$verrou = fopen(sys_get_temp_dir() . '/jospia_detourage.lock', 'c');
if (!$verrou || !flock($verrou, LOCK_EX | LOCK_NB)) { fwrite(STDERR, "Détourage déjà en cours.\n"); exit(0); }

$total = 0; $ok = 0; $echecs = 0;
$lots = 0;
while (true) {
    $enAttente = photosEnAttenteDetourage($pdo);
    if (!$enAttente) break;
    $lots++;
    foreach (array_slice($enAttente, 0, 6) as $nom) {
        $total++;
        photoDetourerExistante($pdo, $nom) ? $ok++ : $echecs++;
    }
    fwrite(STDOUT, date('H:i:s') . " lot $lots : $ok détourée(s), $echecs échec(s)\n");
}
// Une photo en échec est notée et non réessayée en boucle : la boucle s'arrête quand tout est traité
fwrite(STDOUT, "Terminé : $total photo(s) traitée(s), $ok réussie(s), $echecs en échec.\n");
