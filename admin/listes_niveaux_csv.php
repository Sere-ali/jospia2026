<?php
/**
 * Export CSV (ouvrable dans Excel) « Séminaristes par niveau » : niveau, N°, matricule, nom et prénom(s).
 * Même ordre que le PDF par niveau. Séparateur « ; », encodage UTF-8 avec BOM pour Excel.
 */
require_once __DIR__ . '/../includes/init.php';
exigerRole(['scientifique', 'admin', 'superadmin']);

$st = $pdo->query("SELECT matricule, nom_prenoms, niveau_affecte FROM seminaristes ORDER BY nom_prenoms");
$tous = $st->fetchAll(PDO::FETCH_ASSOC);

$groupes = [];
foreach ($tous as $r) {
    $n = trim((string)($r['niveau_affecte'] ?? ''));
    $groupes[$n === '' ? 'Sans niveau' : $n][] = $r;
}
$ordre = array_merge(array_values(array_filter(nomsNiveaux(), fn($n) => isset($groupes[$n]))), ['Pépinière', 'Sans niveau']);
$ordre = array_values(array_unique(array_filter($ordre, fn($n) => isset($groupes[$n]))));
foreach (array_keys($groupes) as $n) { if (!in_array($n, $ordre, true)) $ordre[] = $n; }

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="seminaristes_par_niveau_jospia2026.csv"');
$o = fopen('php://output', 'w');
fwrite($o, "\xEF\xBB\xBF");
fputcsv($o, ['Niveau', 'N°', 'Matricule', 'Nom et prénom(s)'], ';');
foreach ($ordre as $niveau) {
    foreach ($groupes[$niveau] as $i => $r) {
        fputcsv($o, [$niveau, $i + 1, $r['matricule'], $r['nom_prenoms']], ';');
    }
}
fclose($o);
exit;
