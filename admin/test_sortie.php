<?php
// Diagnostic : toute erreur PHP de cette page est consignée dans les journaux du serveur
error_reporting(E_ALL);
set_error_handler(function ($no, $msg, $file, $line) { error_log("TEST_SORTIE_DIAG: $msg in $file on line $line"); return false; });
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e) { error_log('TEST_SORTIE_DIAG fatal: ' . $e['message'] . ' in ' . $e['file'] . ' on line ' . $e['line']); }
});
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/test_sortie.php';
exigerRole(['scientifique', 'admin', 'superadmin']);
testSortiePreparer($pdo);

$succes = null;
// Réinitialisation d'une tentative : réservée au super admin principal (supprime la tentative et ses réponses)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reinitialiser') {
    if (!estSuperAdminPrincipal()) { http_response_code(403); exit('Action réservée au super administrateur principal.'); }
    $tid = (int)($_POST['tentative_id'] ?? 0);
    if ($tid > 0) {
        $info = $pdo->prepare("SELECT s.nom_prenoms, t.niveau FROM tentatives_sortie t JOIN seminaristes s ON s.id = t.seminariste_id WHERE t.id = ?");
        $info->execute([$tid]);
        if ($row = $info->fetch()) {
            $pdo->prepare("DELETE FROM reponses_sortie WHERE tentative_id = ?")->execute([$tid]);
            $pdo->prepare("DELETE FROM tentatives_sortie WHERE id = ?")->execute([$tid]);
            journaliser($pdo, 'Test de sortie réinitialisé', $row['nom_prenoms'] . ' - ' . $row['niveau']);
        }
    }
    redirect('/admin/test_sortie?reinitialise=1');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'basculer') {
    $ouvrir = ($_POST['ouvert'] ?? '0') === '1';
    testSortieDefinirOuvert($pdo, $ouvrir);
    journaliser($pdo, $ouvrir ? 'Test de sortie ouvert' : 'Test de sortie fermé', '');
    redirect('/admin/test_sortie' . ($ouvrir ? '?ouvert=1' : '?ferme=1'));
}

// Liste : une ligne par séminariste classé dans un niveau
$lignes = $pdo->query("SELECT s.id, s.nom_prenoms, s.niveau_affecte, t.id AS tentative_id, t.debut, t.soumis_at, t.note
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
        fputcsv($o, [$l['niveau_affecte'], $l['nom_prenoms'], statutTestSortie($l), $l['debut'] ?? '', $l['soumis_at'] ?? '', $l['note'] !== null ? number_format((float)testSortieNoteAjustee($l['note']), 2, ',', '') : ''], ';');
    }
    fclose($o);
    exit;
}

$ouvert = testSortieOuvert($pdo);
$testsListe = []; $testsErreur = null;
try {
    $testsListe = $pdo->query("SELECT t.id AS tentative_id, t.niveau, t.debut, t.soumis_at, t.note, s.nom_prenoms, s.matricule
        FROM tentatives_sortie t JOIN seminaristes s ON s.id = t.seminariste_id ORDER BY t.debut DESC")->fetchAll();
} catch (Throwable $ex) { $testsErreur = $ex->getMessage(); }
$stock = [];
try {
    $stock = $pdo->query("SELECT s.niveau_affecte, s.genre, COUNT(*) AS total,
            SUM(CASE WHEN t.soumis_at IS NOT NULL THEN 1 ELSE 0 END) AS remis,
            SUM(CASE WHEN t.id IS NOT NULL AND t.soumis_at IS NULL THEN 1 ELSE 0 END) AS en_cours
        FROM seminaristes s LEFT JOIN tentatives_sortie t ON t.seminariste_id = s.id
        WHERE s.niveau_affecte IS NOT NULL AND s.niveau_affecte <> '' AND s.niveau_affecte <> 'Pépinière'
        GROUP BY s.niveau_affecte, s.genre ORDER BY s.niveau_affecte, s.genre")->fetchAll();
} catch (Throwable $ex) { $stock = []; }
$titrePage = "Test de sortie";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
?>
<div class="jos-doc"><section class="section">
    <div class="container">
        <div class="section-titre">
            <h2>Test de sortie</h2>
            <p>30 questions par niveau, 8 minutes, une seule tentative. La note est visible ici seulement (administration et commission scientifique).</p>
        </div>

        <?php if (isset($_GET['ouvert'])): ?><div class="alert alert-succes">Le test de sortie est <strong>ouvert</strong> aux séminaristes.</div><?php endif; ?>
        <?php if (isset($_GET['reinitialise'])): ?><div class="alert alert-succes">La tentative a été réinitialisée : le séminariste peut refaire son test.</div><?php endif; ?>
        <?php if (isset($_GET['ferme'])): ?><div class="alert alert-succes">Le test de sortie est <strong>fermé</strong>.</div><?php endif; ?>

        <div class="carte" style="margin-bottom:20px;overflow-x:auto;">
            <h3 style="margin-top:0;">Effectifs par niveau et par genre</h3>
            <table class="table">
                <thead><tr><th>Niveau</th><th>Genre</th><th>Séminaristes</th><th>Tests remis</th><th>En cours</th><th>Non commencés</th></tr></thead>
                <tbody>
                <?php foreach ($stock as $r): ?>
                    <tr>
                        <td><?= e($r['niveau_affecte']) ?></td>
                        <td><?= e($r['genre'] !== '' ? $r['genre'] : 'Non précisé') ?></td>
                        <td><?= (int)$r['total'] ?></td>
                        <td><?= (int)$r['remis'] ?></td>
                        <td><?= (int)$r['en_cours'] ?></td>
                        <td><?= (int)$r['total'] - (int)$r['remis'] - (int)$r['en_cours'] ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$stock): ?><tr><td colspan="6">Aucun séminariste classé par niveau.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php
        $tests = $testsListe;
        $principal = estSuperAdminPrincipal();
        $u_role = (utilisateurCourant()['role'] ?? '');
        ?>
        <div class="carte" style="margin-bottom:20px;">
            <h3 style="margin-top:0;">Tests commencés ou remis (<?= count($tests) ?>)</h3>
            <p style="font-size:0.9em;color:#555;">Connecté : <?= e($u_role ?? '') ?><?= $principal ? ' · super administrateur principal' : '' ?></p>
            <?php if ($testsErreur !== null): ?>
                <div class="alert alert-erreur">Erreur de lecture des tests : <?= e($testsErreur) ?></div>
            <?php elseif (!$tests): ?>
                <p>Aucun test n'a encore été commencé.</p>
            <?php else: ?>
            <input type="search" id="filtre-tests" placeholder="Rechercher un séminariste (nom ou matricule)" style="width:100%;max-width:420px;margin-bottom:10px;">
            <div style="overflow-x:auto;">
            <table class="table" id="table-tests">
                <thead><tr><th>Nom et prénom(s)</th><th>Matricule</th><th>Niveau</th><th>Commencé le</th><th>Statut</th><th>Note /20</th><?php if ($principal): ?><th></th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ($tests as $t): ?>
                    <tr>
                        <td><?= e($t['nom_prenoms']) ?></td>
                        <td><?= e($t['matricule'] ?? '') ?></td>
                        <td><?= e($t['niveau']) ?></td>
                        <td><?= $t['debut'] ? e(dateHeureAffiche($t['debut'])) : '—' ?></td>
                        <td><?= $t['soumis_at'] ? 'Remis' : 'En cours' ?></td>
                        <td><?= $t['note'] !== null ? e(number_format((float)testSortieNoteAjustee($t['note']), 2, ',', ' ')) : '—' ?></td>
                        <?php if ($principal): ?>
                        <td>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Supprimer le test de <?= e(addslashes($t['nom_prenoms'])) ?> ? Il pourra le refaire.');">
                                <input type="hidden" name="_csrf" value="<?= e(csrfJeton()) ?>">
                                <input type="hidden" name="action" value="reinitialiser">
                                <input type="hidden" name="tentative_id" value="<?= (int)$t['tentative_id'] ?>">
                                <button type="submit" class="btn btn-outline btn-sm">Supprimer</button>
                            </form>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php endif; ?>
            <script>
            document.getElementById('filtre-tests') && document.getElementById('filtre-tests').addEventListener('input', function () {
                var q = this.value.trim().toLowerCase();
                document.querySelectorAll('#table-tests tbody tr').forEach(function (tr) {
                    tr.style.display = tr.textContent.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
                });
            });
            </script>
        </div>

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
                <thead><tr><th>Niveau</th><th>Nom et prénom(s)</th><th>Statut</th><th>Remis le</th><th>Note /20</th><?php if (estSuperAdminPrincipal()): ?><th></th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ($lignes as $l): ?>
                    <tr>
                        <td><?= e($l['niveau_affecte']) ?></td>
                        <td><?= e($l['nom_prenoms']) ?></td>
                        <td><?= e(statutTestSortie($l)) ?></td>
                        <td><?= $l['soumis_at'] ? e(dateHeureAffiche($l['soumis_at'])) : '—' ?></td>
                        <td><?= $l['note'] !== null ? e(number_format((float)testSortieNoteAjustee($l['note']), 2, ',', ' ')) : '—' ?></td>
                        <?php if (estSuperAdminPrincipal()): ?>
                        <td>
                            <?php if (!empty($l['tentative_id'])): ?>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Réinitialiser le test de <?= e(addslashes($l['nom_prenoms'])) ?> ? Ses réponses seront supprimées.');">
                                <input type="hidden" name="_csrf" value="<?= e(csrfJeton()) ?>">
                                <input type="hidden" name="action" value="reinitialiser">
                                <input type="hidden" name="tentative_id" value="<?= (int)$l['tentative_id'] ?>">
                                <button type="submit" class="btn btn-outline btn-sm">Refaire le test</button>
                            </form>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$lignes): ?><tr><td colspan="6">Aucun séminariste classé par niveau pour le moment.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="carte" style="margin-bottom:20px;">
            <h3 style="margin-top:0;">QR codes d'accès par niveau</h3>
            <p>À imprimer et afficher dans la salle : chaque séminariste scanne le QR de son niveau, saisit son matricule et ses nom et prénom(s), puis compose.</p>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:18px;">
                <?php foreach (['IQRA', 'ILM', 'BASĪRA', 'HIKMA'] as $n): ?>
                    <div style="text-align:center;border:2px solid #0F4D26;border-radius:10px;padding:14px;">
                        <strong style="display:block;margin-bottom:8px;color:#0F4D26;">Niveau <?= e($n) ?></strong>
                        <div id="qr-<?= e(strtolower(strtr($n, ['Ī' => 'i']))) ?>" data-niveau="<?= e($n) ?>" style="display:inline-block;"></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <p style="margin-top:14px;"><button type="button" class="btn btn-outline" onclick="window.print()">Imprimer</button></p>
        </div>
        <script defer src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof QRCode === 'undefined') { return; }
            document.querySelectorAll('[data-niveau]').forEach(function (el) {
                var url = location.origin + '<?= BASE_URL ?>/test_sortie_acces?niveau=' + encodeURIComponent(el.dataset.niveau);
                new QRCode(el, { text: url, width: 180, height: 180, colorDark: '#0F4D26', colorLight: '#ffffff' });
            });
        });
        </script>

    </div>
</section></div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
