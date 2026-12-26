<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/test_sortie.php';
exigerRole(['scientifique', 'admin', 'superadmin']);
testSortiePreparer($pdo);

$succes = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'basculer') {
    $ouvrir = ($_POST['ouvert'] ?? '0') === '1';
    testSortieDefinirOuvert($pdo, $ouvrir);
    journaliser($pdo, $ouvrir ? 'Test de sortie ouvert' : 'Test de sortie fermé', '');
    redirect('/admin/test_sortie' . ($ouvrir ? '?ouvert=1' : '?ferme=1'));
}

// Liste : une ligne par séminariste classé dans un niveau
$lignes = $pdo->query("SELECT s.id, s.nom_prenoms, s.niveau_affecte, t.debut, t.soumis_at, t.note
    FROM seminaristes s
    LEFT JOIN tentatives_sortie t ON t.seminariste_id = s.id
    WHERE s.niveau_affecte IS NOT NULL AND s.niveau_affecte <> '' AND s.niveau_affecte <> 'Pépinière'
    ORDER BY s.niveau_affecte, s.nom_prenoms")->fetchAll();

function statutTestSortie($l) {
    if (empty($l['debut'])) return 'Pas commencé';
    if (empty($l['soumis_at'])) return 'En cours';
    return 'Remis';
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="test_sortie_resultats.csv"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['Niveau', 'Nom et prénom(s)', 'Statut', 'Début', 'Remis le', 'Note /20'], ';');
    foreach ($lignes as $l) {
        fputcsv($o, [$l['niveau_affecte'], $l['nom_prenoms'], statutTestSortie($l), $l['debut'] ?? '', $l['soumis_at'] ?? '', $l['note'] !== null ? number_format((float)$l['note'], 2, ',', '') : ''], ';');
    }
    fclose($o);
    exit;
}

$ouvert = testSortieOuvert($pdo);
$titrePage = "Test de sortie";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
?>
<section class="section">
    <div class="container">
        <div class="section-titre">
            <h2>Test de sortie</h2>
            <p>30 questions par niveau, 15 minutes, une seule tentative. La note est visible ici seulement (administration et commission scientifique).</p>
        </div>

        <?php if (isset($_GET['ouvert'])): ?><div class="alert alert-succes">Le test de sortie est <strong>ouvert</strong> aux séminaristes.</div><?php endif; ?>
        <?php if (isset($_GET['ferme'])): ?><div class="alert alert-succes">Le test de sortie est <strong>fermé</strong>.</div><?php endif; ?>

        <div class="carte" style="margin-bottom:20px;display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;">
            <div>
                <strong>État :</strong>
                <span class="pill <?= $ouvert ? 'pill-vert' : '' ?>"><?= $ouvert ? 'Ouvert' : 'Fermé' ?></span>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <form method="post" style="display:inline;">
                    <input type="hidden" name="_csrf" value="<?= e(csrfJeton()) ?>">
                    <input type="hidden" name="action" value="basculer">
                    <input type="hidden" name="ouvert" value="<?= $ouvert ? '0' : '1' ?>">
                    <button type="submit" class="btn <?= $ouvert ? 'btn-outline' : 'btn-or' ?>"><?= $ouvert ? 'Fermer le test' : 'Ouvrir le test aux séminaristes' ?></button>
                </form>
                <a href="<?= BASE_URL ?>/admin/test_sortie?export=csv" class="btn btn-outline">Excel (CSV)</a>
            </div>
        </div>

        <div class="carte" style="overflow-x:auto;">
            <table class="table">
                <thead><tr><th>Niveau</th><th>Nom et prénom(s)</th><th>Statut</th><th>Remis le</th><th>Note /20</th></tr></thead>
                <tbody>
                <?php foreach ($lignes as $l): ?>
                    <tr>
                        <td><?= e($l['niveau_affecte']) ?></td>
                        <td><?= e($l['nom_prenoms']) ?></td>
                        <td><?= e(statutTestSortie($l)) ?></td>
                        <td><?= $l['soumis_at'] ? e(dateHeureAffiche($l['soumis_at'])) : '—' ?></td>
                        <td><?= $l['note'] !== null ? e(number_format((float)$l['note'], 2, ',', ' ')) : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$lignes): ?><tr><td colspan="5">Aucun séminariste classé par niveau pour le moment.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
