<?php
// API publique de JOSPIA TV : état de la chaîne et programme (sans données personnelles).
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/tv.php';
date_default_timezone_set('Africa/Abidjan');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, max-age=0');
$d = tvEtat($pdo);
$e = $d['etat'];
echo json_encode([
    'maj' => date('c'),
    'statut' => $e['statut'],
    'statut_libelle' => TV_STATUTS[$e['statut']] ?? 'Hors antenne',
    'titre' => $e['titre'],
    'bandeau' => $e['bandeau'],
    'source_type' => $e['source_type'],
    'source_url' => $e['statut'] === 'direct' ? $e['source_url'] : '',
    'item_id' => $e['item_id'] ?? null,
    'item_type' => $e['item_type'] ?? null,
    // Point atteint dans l'élément en cours : le spectateur qui arrive reprend au même moment que la chaîne.
    'position_secondes' => (int)($e['position_secondes'] ?? 0),
    // Secondes restantes de l'élément de la liste (la page reprend la liste à leur fin).
    'reste_secondes' => ($e['item_type'] ?? null) === 'aleatoire' && !empty($e['aleatoire_fin']) ? max(0, strtotime($e['aleatoire_fin']) - time()) : null,
    'programme' => $d['programme'],
], JSON_UNESCAPED_UNICODE);
