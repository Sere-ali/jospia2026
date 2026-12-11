<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['admin', 'superadmin']);
date_default_timezone_set('Africa/Abidjan');
require_once __DIR__ . '/../includes/formateurs.php';
formateursPreparer($pdo);
$titrePage = "Formateurs";
$erreurs = []; $succes = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'supprimer' && (int)($_POST['id'] ?? 0) && estSuperAdmin()) {
    $id = (int)$_POST['id'];
    $pdo->prepare("DELETE FROM formateurs WHERE id = ?")->execute([$id]);
    journaliser($pdo, 'Formateur supprimé', '#' . $id);
    $succes = "Formateur supprimé.";
}

$q = trim($_GET['q'] ?? '');
$vue = in_array($_GET['fonction'] ?? '', ['Formateur', 'Imam'], true) ? $_GET['fonction'] : '';
$where = '1=1'; $params = [];
if ($vue) { $where .= ' AND fonction = ?'; $params[] = $vue; }
if ($q !== '') { $where .= ' AND (nom LIKE ? OR prenoms LIKE ? OR contact LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
$st = $pdo->prepare("SELECT * FROM formateurs WHERE $where ORDER BY nom, prenoms, id");
$st->execute($params);
$liste = $st->fetchAll();
$stats = $pdo->query("SELECT COUNT(*) total, SUM(fonction='Formateur') f, SUM(fonction='Imam') i FROM formateurs")->fetch();
$total = (int)$stats['total'];

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="formateurs_jospia2026.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['N°', 'Nom', 'Prénoms', 'Fonction', 'Contact', 'Inscrit le'], ';');
    foreach ($liste as $i => $r) fputcsv($o, [$i + 1, $r['nom'], $r['prenoms'], $r['fonction'], $r['contact'], $r['created_at']], ';');
    exit;
}

require_once __DIR__ . '/../includes/header.php';
if (estAdmin()) require_once __DIR__ . '/../includes/admin_nav.php';
$lien = rtrim((isset($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? ''), '/') . BASE_URL . '/inscription_formateur';
?>
<section class="section">
    <div class="container">
        <div class="section-titre no-print"><span class="eyebrow">Commission administration</span><h2>Base des formateurs</h2></div>
        <?php foreach ($erreurs as $err): ?><div class="alert alert-erreur"><?= e($err) ?></div><?php endforeach; ?>
        <?php if ($succes): ?><div class="alert alert-succes"><?= e($succes) ?></div><?php endif; ?>

        <div class="carte no-print" style="margin-bottom:16px;">
            <strong>Lien du formulaire à envoyer aux formateurs :</strong><br>
            <input type="text" id="lien-formateur" readonly value="<?= e($lien) ?>" onclick="this.select()" style="max-width:520px;margin:8px 0;">
            <button type="button" class="btn btn-outline btn-sm" onclick="var i=document.getElementById('lien-formateur');i.select();navigator.clipboard&&navigator.clipboard.writeText(i.value);this.textContent='Copié ✓'">Copier le lien</button>
        </div>

        <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;align-items:center;">
            <a href="?" class="btn btn-sm <?= $vue === '' ? 'btn-primaire' : 'btn-outline' ?>">Tous (<?= $total ?>)</a>
            <a href="?fonction=Formateur" class="btn btn-sm <?= $vue === 'Formateur' ? 'btn-primaire' : 'btn-outline' ?>">Formateurs (<?= (int)$stats['f'] ?>)</a>
            <a href="?fonction=Imam" class="btn btn-sm <?= $vue === 'Imam' ? 'btn-primaire' : 'btn-outline' ?>">Imams (<?= (int)$stats['i'] ?>)</a>
            <form method="get" style="display:flex;gap:8px;margin:0;">
                <?php if ($vue): ?><input type="hidden" name="fonction" value="<?= e($vue) ?>"><?php endif; ?>
                <input type="text" name="q" placeholder="Nom, prénoms ou contact..." value="<?= e($q) ?>" style="max-width:240px;">
                <button class="btn btn-outline btn-sm">Rechercher</button>
            </form>
            <a href="?csv=1<?= $vue ? '&fonction=' . $vue : '' ?>" class="btn btn-or btn-sm">Télécharger (Excel / CSV)</a>
            <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">Imprimer</button>
        </div>

        <h3 id="for-titre" style="margin:10px 0;">Formateurs et imams inscrits (<?= count($liste) ?><?= $q !== '' ? ' sur ' . $total : '' ?>)</h3>
        <div class="table-wrap" id="for-liste"><table>
            <thead><tr><th>N°</th><th>Nom</th><th>Prénoms</th><th>Fonction</th><th>Contact</th><th>Inscrit le</th><th class="no-print">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($liste as $i => $r): ?>
                <tr><td><?= $i + 1 ?></td><td><strong><?= e($r['nom']) ?></strong></td><td><?= e($r['prenoms']) ?></td><td><?= e($r['fonction']) ?></td><td class="mono"><?= e($r['contact']) ?></td><td><?= e(dateHeureAffiche($r['created_at'])) ?></td>
                <td class="no-print"><?php if (estSuperAdmin()): ?><form method="post" style="display:inline;" onsubmit="return confirm('Supprimer ce formateur ?');"><input type="hidden" name="action" value="supprimer"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline" style="color:#b3261e;">Supprimer</button></form><?php endif; ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$liste): ?><tr><td colspan="7" class="text-center">Aucun formateur enregistré pour le moment.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </div>
</section>
<script>
// Mise à jour automatique de la liste toutes les 5 secondes.
(function () {
    var busy = false;
    function maj() {
        if (busy || document.hidden || (document.activeElement && document.activeElement.tagName === 'INPUT')) return;
        busy = true;
        fetch(location.href, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.text(); }).then(function (t) {
            var d = new DOMParser().parseFromString(t, 'text/html');
            ['for-titre', 'for-liste'].forEach(function (id) { var n = d.getElementById(id), c = document.getElementById(id); if (n && c && n.innerHTML !== c.innerHTML) c.innerHTML = n.innerHTML; });
        }).catch(function () {}).then(function () { busy = false; });
    }
    setInterval(maj, 5000);
})();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
