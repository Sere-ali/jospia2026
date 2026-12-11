<?php
/** Base d'une commission : liste de ses membres inscrits, en lecture seule, sans compte (lien signé). */
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/commissions_liens.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$lien = commissionDepuisLien($_GET['sig'] ?? '', $_GET['exp'] ?? '', $pdo);
if (isset($lien['erreur'])) {
    http_response_code(404);
    $message = $lien['erreur'] === 'expire'
        ? 'Ce lien a expiré (il est valable 24 heures). Demandez un nouveau lien à l\'administration.'
        : 'Ce lien n\'est pas valide. Demandez un nouveau lien à l\'administration.';
    die('<div style="font-family:sans-serif;padding:40px;text-align:center;color:#8a1f1f;"><h2>Lien ' . ($lien['erreur'] === 'expire' ? 'expiré' : 'invalide') . '</h2><p>' . e($message) . '</p></div>');
}
$sigle = $lien['sigle'];

$st = $pdo->prepare("SELECT nom_prenoms, contact, matricule FROM membres_commission WHERE UPPER(commission) = ? ORDER BY nom_prenoms");
$st->execute([$sigle]);
$liste = $st->fetchAll();

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="commission_' . preg_replace('/[^A-Za-z0-9]+/', '_', $sigle) . '.csv"');
    echo "\xEF\xBB\xBF";
    $f = fopen('php://output', 'w');
    fputcsv($f, ['N°', 'Nom et prénoms', 'Contact', 'Matricule'], ';');
    foreach ($liste as $i => $m) { fputcsv($f, [$i + 1, $m['nom_prenoms'], $m['contact'], $m['matricule']], ';'); }
    exit;
}

$libelle = nomCommissionComplet($sigle);
$titrePage = 'Commission ' . $sigle;
require __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="container" style="max-width:820px;">
    <div class="section-titre"><span class="eyebrow">JOSPIA 2026</span><h2>Commission <?= e($sigle) ?></h2><p><?= e($libelle) ?></p></div>
    <p class="no-print" style="text-align:center;"><?= count($liste) ?> membre(s) inscrit(s) &middot; <a href="?sig=<?= e(rawurlencode((string)$_GET['sig'])) ?>&amp;exp=<?= (int)$_GET['exp'] ?>&amp;export=1" class="btn btn-outline btn-sm">Exporter en Excel</a> <a href="#" onclick="window.print();return false;" class="btn btn-outline btn-sm">Imprimer</a></p>
    <div class="table-wrap">
        <table>
            <thead><tr><th>N°</th><th>Nom et prénoms</th><th>Contact</th><th>Matricule</th></tr></thead>
            <tbody>
            <?php foreach ($liste as $i => $m): ?>
                <tr><td><?= $i + 1 ?></td><td><?= e($m['nom_prenoms']) ?></td><td><?= e($m['contact']) ?></td><td><?= e($m['matricule']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$liste): ?><tr><td colspan="4" style="text-align:center;">Aucun membre inscrit pour le moment.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
