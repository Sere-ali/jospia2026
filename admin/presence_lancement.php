<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['admin', 'superadmin', 'mg']);
require_once __DIR__ . '/../includes/ressources_sci.php';
require_once __DIR__ . '/../includes/presence_lancement.php';
presencePreparer($pdo);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'supprimer' && estSuperAdmin()) {
    if (!hash_equals(resJeton(), (string)($_POST['jeton'] ?? ''))) { http_response_code(400); exit('Formulaire expiré, rechargez la page.'); }
    $pdo->prepare("DELETE FROM presence_lancement WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
    redirect(BASE_URL . '/admin/presence_lancement');
}
$toutes = $pdo->query("SELECT * FROM presence_lancement ORDER BY created_at, id")->fetchAll();
$vue = $_GET['genre'] ?? '';
if (!in_array($vue, ['Homme', 'Femme'], true)) $vue = '';
$parGenre = ['Homme' => [], 'Femme' => [], '' => []];
foreach ($toutes as $r) $parGenre[in_array($r['genre'], ['Homme', 'Femme'], true) ? $r['genre'] : ''][] = $r;
$liste = $vue ? $parGenre[$vue] : $toutes;
$titresGenre = ['Homme' => 'Liste des hommes', 'Femme' => 'Liste des femmes', '' => 'Genre non précisé'];
if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="liste_presence_lancement_jospia2026' . ($vue ? '_' . ($vue === 'Homme' ? 'hommes' : 'femmes') : '') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['N°', 'Nom et prénom(s)', 'Genre', 'Profession', 'Contact', 'Heure d\'enregistrement'], ';');
    foreach ($liste as $i => $r) fputcsv($o, [$i + 1, $r['nom_prenoms'], $r['genre'], $r['profession'], $r['contact'], date('d/m/Y H:i', strtotime($r['created_at']))], ';');
    exit;
}
$titrePage = "Liste de présence du lancement";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
$lienForm = urlSite() . '/presence_lancement';
?>
<section class="section">
    <div class="container">
        <div class="section-titre no-print"><span class="eyebrow">Cérémonie de lancement</span><h2>Liste de présence</h2>
            <p id="pl-total"><strong><?= count($toutes) ?></strong> participant(s) : <strong><?= count($parGenre['Homme']) ?></strong> homme(s) · <strong><?= count($parGenre['Femme']) ?></strong> femme(s)<?= $parGenre[''] ? ' · ' . count($parGenre['']) . ' non précisé(s)' : '' ?>.</p></div>
        <div class="carte no-print" style="margin-bottom:18px;">
            <p>Lien du formulaire (à scanner via le QR code imprimé) : <a href="<?= e($lienForm) ?>" target="_blank" class="mono"><?= e($lienForm) ?></a></p>
            <p style="margin-top:10px;"><strong>Afficher :</strong>
                <a href="<?= BASE_URL ?>/admin/presence_lancement" class="btn btn-sm <?= $vue === '' ? 'btn-primaire' : 'btn-outline' ?>">Les deux listes</a>
                <a href="<?= BASE_URL ?>/admin/presence_lancement?genre=Homme" class="btn btn-sm <?= $vue === 'Homme' ? 'btn-primaire' : 'btn-outline' ?>">Hommes (<?= count($parGenre['Homme']) ?>)</a>
                <a href="<?= BASE_URL ?>/admin/presence_lancement?genre=Femme" class="btn btn-sm <?= $vue === 'Femme' ? 'btn-primaire' : 'btn-outline' ?>">Femmes (<?= count($parGenre['Femme']) ?>)</a></p>
            <a href="<?= BASE_URL ?>/admin/presence_lancement?csv=1<?= $vue ? '&genre=' . $vue : '' ?>" class="btn btn-primaire btn-sm">Télécharger (Excel / CSV)</a>
            <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">Imprimer la liste</button>
            
        </div>
        <div id="pl-listes">
        <?php
        $groupes = $vue ? [$vue => $liste] : ['Homme' => $parGenre['Homme'], 'Femme' => $parGenre['Femme']];
        if (!$vue && $parGenre['']) $groupes[''] = $parGenre[''];
        foreach ($groupes as $g => $rows): ?>
        <h3 style="margin:22px 0 8px;<?= $g !== array_key_first($groupes) ? 'page-break-before:always;' : '' ?>"><?= e($titresGenre[$g]) ?> — Lancement officiel des JOSPIA 2026 (<?= count($rows) ?>)</h3>
        <div class="table-wrap"><table>
            <thead><tr><th>N°</th><th>Nom et prénom(s)</th><th>Profession</th><th>Contact</th><th>Heure</th><?php if (estAdmin()): ?><th class="no-print"></th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach ($rows as $i => $r): ?>
                <tr><td><?= $i + 1 ?></td><td><strong><?= e($r['nom_prenoms']) ?></strong></td><td><?= e($r['profession']) ?></td><td class="mono"><?= e($r['contact']) ?></td><td><?= date('H:i', strtotime($r['created_at'])) ?></td>
                <?php if (estSuperAdmin()): ?><td class="no-print"><form method="post" onsubmit="return confirm('Supprimer cette ligne ?');" style="margin:0;"><input type="hidden" name="action" value="supprimer"><input type="hidden" name="jeton" value="<?= e(resJeton()) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-outline btn-sm">Supprimer</button></form></td><?php endif; ?></tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="6" class="text-center">Aucun participant enregistré pour le moment.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
        <?php endforeach; ?>
        </div>
    </div>
</section>
<script>
// Mise à jour automatique : la liste se rafraîchit toute seule toutes les 5 secondes.
(function () {
    var busy = false;
    function maj() {
        if (busy || document.hidden) return;
        busy = true;
        fetch(location.href, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.text(); })
            .then(function (t) {
                var d = new DOMParser().parseFromString(t, 'text/html');
                ['pl-total', 'pl-listes'].forEach(function (id) {
                    var n = d.getElementById(id), c = document.getElementById(id);
                    if (n && c && n.innerHTML !== c.innerHTML) c.innerHTML = n.innerHTML;
                });
            })
            .catch(function () {})
            .then(function () { busy = false; });
    }
    setInterval(maj, 5000);
    document.addEventListener('visibilitychange', maj);
})();
</script>
<style>@media print{.print-only{display:block!important}}</style>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
