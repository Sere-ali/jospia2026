<?php
require_once __DIR__ . '/../includes/init.php';
$PARTAGE = !empty($PARTAGE); // vrai quand la page est ouverte par le lien secret /l/CODE (sans compte)
if (!$PARTAGE) exigerProtocole();
date_default_timezone_set('Africa/Abidjan');
require_once __DIR__ . '/../includes/protocole.php';
protocolePreparer($pdo);
$titrePage = "Commission Protocole - Officiels";
$erreurs = []; $succes = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'supprimer' && $id && estSuperAdmin()) { // suppression réservée au super administrateur, même via le lien partagé
        $pdo->prepare("DELETE FROM officiels_protocole WHERE id = ?")->execute([$id]);
        journaliser($pdo, 'Officiel supprimé', '#' . $id);
        $succes = "Officiel supprimé.";
    }
}

$vue = in_array($_GET['genre'] ?? '', ['Homme', 'Femme'], true) ? $_GET['genre'] : '';
$q = trim($_GET['q'] ?? '');
$where = ['1=1']; $params = [];
if ($vue) { $where[] = 'genre = ?'; $params[] = $vue; }
if ($q !== '') { $where[] = '(nom_prenoms LIKE ? OR profession LIKE ? OR contact LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
$st = $pdo->prepare("SELECT * FROM officiels_protocole WHERE " . implode(' AND ', $where) . " ORDER BY nom_prenoms, id");
$st->execute($params);
$liste = $st->fetchAll();
$stats = $pdo->query("SELECT COUNT(*) total, SUM(genre='Homme') h, SUM(genre='Femme') f FROM officiels_protocole")->fetch();

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="officiels_protocole_jospia2026' . ($vue ? '_' . ($vue === 'Homme' ? 'hommes' : 'femmes') : '') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['N°', 'Nom et prénom(s)', 'Profession', 'Genre', 'Contact'], ';');
    foreach ($liste as $i => $r) fputcsv($o, [$i + 1, $r['nom_prenoms'], $r['profession'], $r['genre'], $r['contact']], ';');
    exit;
}
if (($_GET['ok'] ?? '') === 'modifie') $succes = "Officiel modifié.";

require_once __DIR__ . '/../includes/header.php';
if (!$PARTAGE && estAdmin()) require_once __DIR__ . '/../includes/admin_nav.php';
$base = $PARTAGE ? BASE_URL . '/l/' . $CODE_PARTAGE : BASE_URL . '/protocole/officiels';
$urlForm = $PARTAGE ? $base . '?p=enregistrer' : BASE_URL . '/protocole/enregistrer';
?>
<section class="section">
    <div class="container">
        <div class="section-titre no-print"><span class="eyebrow">Commission Protocole</span><h2>Base des officiels</h2></div>
        <?php foreach ($erreurs as $err): ?><div class="alert alert-erreur"><?= e($err) ?></div><?php endforeach; ?>
        <?php if ($succes): ?><div class="alert alert-succes"><?= e($succes) ?></div><?php endif; ?>

        <div class="grid grid-3 no-print" style="margin-bottom:20px;">
            <div class="carte" style="text-align:center;"><div class="label">Total des officiels</div><div class="valeur" style="font-size:2rem;color:var(--vert);"><?= (int)$stats['total'] ?></div></div>
            <div class="carte" style="text-align:center;"><div class="label">Hommes</div><div class="valeur" style="font-size:2rem;"><?= (int)$stats['h'] ?></div></div>
            <div class="carte" style="text-align:center;"><div class="label">Femmes</div><div class="valeur" style="font-size:2rem;color:var(--orange-fonce);"><?= (int)$stats['f'] ?></div></div>
        </div>

        <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;align-items:center;">
            <a href="<?= $base ?>" class="btn btn-sm <?= $vue === '' ? 'btn-primaire' : 'btn-outline' ?>">Tous</a>
            <a href="<?= $base ?>?genre=Homme" class="btn btn-sm <?= $vue === 'Homme' ? 'btn-primaire' : 'btn-outline' ?>">Hommes (<?= (int)$stats['h'] ?>)</a>
            <a href="<?= $base ?>?genre=Femme" class="btn btn-sm <?= $vue === 'Femme' ? 'btn-primaire' : 'btn-outline' ?>">Femmes (<?= (int)$stats['f'] ?>)</a>
            <form method="get" style="display:flex;gap:8px;margin:0;">
                <?php if ($vue): ?><input type="hidden" name="genre" value="<?= e($vue) ?>"><?php endif; ?>
                <input type="text" name="q" placeholder="Nom, profession ou contact..." value="<?= e($q) ?>" style="max-width:240px;">
                <button class="btn btn-outline btn-sm">Rechercher</button>
            </form>
            <a href="<?= $urlForm ?>" class="btn btn-primaire btn-sm">+ Enregistrer un officiel</a>
            <a href="<?= $base ?>?csv=1<?= $vue ? '&genre=' . $vue : '' ?>" class="btn btn-or btn-sm">Télécharger (Excel / CSV)</a>
            <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">Imprimer</button>
        </div>

        <h3 id="off-titre" style="margin:10px 0;">Officiels — Séminaire JOSPIA 2026<?= $vue ? ' · ' . ($vue === 'Homme' ? 'Hommes' : 'Femmes') : '' ?> (<?= count($liste) ?>)</h3>
        <div class="table-wrap" id="off-liste"><table>
            <thead><tr><th>N°</th><th>Nom et prénom(s)</th><th>Profession</th><th>Genre</th><th>Contact</th><th class="no-print">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($liste as $i => $r): ?>
                <tr><td><?= $i + 1 ?></td><td><strong><?= e($r['nom_prenoms']) ?></strong></td><td><?= e($r['profession']) ?></td><td><?= e($r['genre']) ?></td><td class="mono"><?= e($r['contact']) ?></td>
                <td class="no-print" style="white-space:nowrap;"><a href="<?= $urlForm . ($PARTAGE ? '&' : '?') ?>modifier=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline">Modifier</a>
                    <?php if (estSuperAdmin()): ?><form method="post" style="display:inline;" onsubmit="return confirm('Supprimer cet officiel ?');"><input type="hidden" name="action" value="supprimer"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-danger">Supprimer</button></form><?php endif; ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$liste): ?><tr><td colspan="6" class="text-center">Aucun officiel enregistré.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </div>
</section>
<script>
// Mise à jour automatique de la base toutes les 5 secondes (sans recharger la page).
(function () {
    var busy = false;
    function maj() {
        if (busy || document.hidden || document.activeElement && document.activeElement.tagName === 'INPUT') return;
        busy = true;
        fetch(location.href, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.text(); }).then(function (t) {
            var d = new DOMParser().parseFromString(t, 'text/html');
            ['off-titre', 'off-liste'].forEach(function (id) { var n = d.getElementById(id), c = document.getElementById(id); if (n && c && n.innerHTML !== c.innerHTML) c.innerHTML = n.innerHTML; });
        }).catch(function () {}).then(function () { busy = false; });
    }
    setInterval(maj, 5000);
})();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
