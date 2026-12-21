<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['admin', 'superadmin']);
require_once __DIR__ . '/../includes/arrivee.php';
arriveePreparer($pdo);

// Base des parents / tuteurs : construite à partir des inscriptions des séminaristes, regroupée par numéro du parent
// (un parent qui a inscrit plusieurs enfants n'apparaît qu'une fois).
$q = trim((string)($_GET['q'] ?? ''));
$filtre = $_GET['filtre'] ?? '';
$lignes = $pdo->query("SELECT id, nom_prenoms, ticket_code, dortoir, parent_nom, parent_lien, parent_contact, arrivee_camp FROM seminaristes ORDER BY parent_nom, nom_prenoms")->fetchAll();

$parents = [];
foreach ($lignes as $r) {
    $cle = numeroLocal($r['parent_contact']) ?: ('sans-numero-' . $r['id']);
    if (!isset($parents[$cle])) $parents[$cle] = ['nom' => $r['parent_nom'], 'lien' => $r['parent_lien'], 'contact' => $r['parent_contact'], 'enfants' => []];
    $parents[$cle]['enfants'][] = $r;
}
if ($q !== '') {
    $m = mb_strtolower($q, 'UTF-8');
    $parents = array_filter($parents, function ($p) use ($m) {
        if (mb_strpos(mb_strtolower($p['nom'] . ' ' . $p['contact'], 'UTF-8'), $m) !== false) return true;
        foreach ($p['enfants'] as $e) { if (mb_strpos(mb_strtolower($e['nom_prenoms'] . ' ' . $e['ticket_code'], 'UTF-8'), $m) !== false) return true; }
        return false;
    });
}
if ($filtre === 'attendus') {
    $parents = array_filter($parents, fn($p) => (bool)array_filter($p['enfants'], fn($e) => !$e['arrivee_camp']));
}

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="parents_tuteurs_' . date('Y-m-d') . '.csv"');
    $f = fopen('php://output', 'w');
    fwrite($f, "\xEF\xBB\xBF"); // pour qu'Excel lise les accents
    fputcsv($f, ['Parent / tuteur', 'Lien', 'Contact', 'Séminariste', 'Ticket', 'Dortoir', 'Arrivée sur le camp'], ';');
    foreach ($parents as $p) {
        foreach ($p['enfants'] as $e) {
            fputcsv($f, [$p['nom'], $p['lien'], $p['contact'], $e['nom_prenoms'], $e['ticket_code'], $e['dortoir'], $e['arrivee_camp'] ? dateHeureAffiche($e['arrivee_camp']) : ''], ';');
        }
    }
    exit;
}

$titrePage = "Parents et tuteurs";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
?>
<section class="section">
    <div class="container">
        <div class="section-titre"><span class="eyebrow">Administration</span><h2>Parents et tuteurs</h2></div>
        <p style="color:var(--texte-doux);"><?= count($parents) ?> parent(s) ou tuteur(s). Ces informations viennent du formulaire d'inscription ; pour corriger un numéro, modifiez la fiche du séminariste.</p>
        <form method="get" class="carte" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
            <div class="form-group" style="flex:1;min-width:200px;margin:0;"><label>Rechercher (parent, numéro, séminariste, ticket)</label><input type="text" name="q" value="<?= e($q) ?>"></div>
            <div class="form-group" style="margin:0;"><label>Afficher</label>
                <select name="filtre"><option value="">Tous</option><option value="attendus" <?= $filtre === 'attendus' ? 'selected' : '' ?>>Enfant pas encore arrivé</option></select></div>
            <button type="submit" class="btn btn-primaire">Filtrer</button>
            <a href="?<?= e(http_build_query(['q' => $q, 'filtre' => $filtre, 'export' => 'csv'])) ?>" class="btn btn-outline">Exporter (Excel)</a>
        </form>
        <div class="carte" style="margin-top:14px;overflow-x:auto;">
            <table class="table">
                <thead><tr><th>Parent / tuteur</th><th>Contact</th><th>Séminariste(s)</th></tr></thead>
                <tbody>
                <?php foreach ($parents as $p): ?>
                    <tr>
                        <td><?= e($p['nom']) ?><?= $p['lien'] ? '<br><small>' . e($p['lien']) . '</small>' : '' ?></td>
                        <td class="mono"><?= e($p['contact']) ?></td>
                        <td>
                            <?php foreach ($p['enfants'] as $en): ?>
                                <div><a href="<?= BASE_URL ?>/admin/seminariste_detail?id=<?= (int)$en['id'] ?>"><?= e($en['nom_prenoms']) ?></a>
                                    <?php if ($en['ticket_code']): ?><small class="mono">(<?= e($en['ticket_code']) ?>)</small><?php endif; ?>
                                    <?php if ($en['arrivee_camp']): ?><span class="pill pill-vert">Arrivé le <?= e(dateHeureAffiche($en['arrivee_camp'])) ?></span><?php else: ?><span class="pill pill-gris">Pas encore arrivé</span><?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$parents): ?><tr><td colspan="3">Aucun parent ne correspond.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
