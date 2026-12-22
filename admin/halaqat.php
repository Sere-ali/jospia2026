<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/ressources_sci.php';
require_once __DIR__ . '/../includes/halaqat.php';
$PARTAGE = !empty($PARTAGE); // vrai quand la page est ouverte par le lien secret /l/CODE (sans compte)
if (!$PARTAGE) exigerRole(['scientifique', 'admin', 'superadmin']);
halaqatPreparer($pdo);

function halaqatJson(array $d, int $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---- 1. Recherche par nom, prénoms ou matricule ---- */
if (($_GET['action'] ?? '') === 'search') {
    $q = trim($_GET['q'] ?? '');
    if (mb_strlen($q) < 2) halaqatJson([]);
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q) . '%';
    // Recherche par matricule, nom et prénoms, ou numéro de ticket (NS71 ou NS071 trouvent la même personne)
    $ticket = ticketNormaliser($q);
    $st = $pdo->prepare("SELECT id, matricule, ticket_code, nom_prenoms, note_test, test_complete, niveau_coran
        FROM seminaristes WHERE matricule LIKE ? OR nom_prenoms LIKE ? OR ticket_code LIKE ? OR ticket_code = ?
        ORDER BY nom_prenoms LIMIT 10");
    $st->execute([$like, $like, $like, $ticket]);
    halaqatJson($st->fetchAll(PDO::FETCH_ASSOC));
}

/* ---- 2. Affectation du niveau de Coran ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign') {
    if (!hash_equals(resJeton(), (string)($_POST['jeton'] ?? ''))) halaqatJson(['ok' => false, 'message' => 'Page expirée : rechargez la page.'], 400);
    $id = (int)($_POST['id'] ?? 0);
    $niveau = (int)($_POST['niveau'] ?? 0);
    if ($id <= 0 || !isset(HALAQAT_NIVEAUX[$niveau])) halaqatJson(['ok' => false, 'message' => 'Données invalides.'], 422);
    $s = $pdo->prepare("SELECT nom_prenoms FROM seminaristes WHERE id = ?");
    $s->execute([$id]);
    $nom = $s->fetchColumn();
    if ($nom === false) halaqatJson(['ok' => false, 'message' => 'Séminariste introuvable.'], 404);
    $u = $PARTAGE ? null : utilisateurCourant();
    $par = $PARTAGE ? 'Lien partagé' : (string)($u['nom_affiche'] ?? $u['identifiant'] ?? ('compte#' . ($u['id'] ?? '')));
    $pdo->prepare("UPDATE seminaristes SET niveau_coran = ?, niveau_coran_date = NOW(), niveau_coran_par = ? WHERE id = ?")->execute([$niveau, mb_substr($par, 0, 120), $id]);
    if (!$PARTAGE) journaliser($pdo, 'Niveau de Coran affecté', $nom . ' : ' . HALAQAT_NIVEAUX[$niveau]);
    halaqatJson(['ok' => true, 'message' => 'Niveau « ' . HALAQAT_NIVEAUX[$niveau] . ' » enregistré pour ' . $nom . '.', 'niveau' => $niveau]);
}

/* ---- 3. Récapitulatif et export ---- */
$filtre = (int)($_GET['niveau'] ?? 0);
$aucun = ($_GET['niveau'] ?? '') === 'aucun';
$params = [];
if ($aucun) { $where = 'niveau_coran IS NULL'; }
elseif ($filtre >= 1 && $filtre <= 4) { $where = 'niveau_coran = ?'; $params[] = $filtre; }
else { $where = 'niveau_coran IS NOT NULL'; }
$st = $pdo->prepare("SELECT matricule, nom_prenoms, note_test, niveau_coran, niveau_coran_date, niveau_coran_par FROM seminaristes WHERE $where ORDER BY niveau_coran, nom_prenoms");
$st->execute($params);
$liste = $st->fetchAll(PDO::FETCH_ASSOC);
$cpt = array_fill(1, 4, 0);
foreach ($pdo->query("SELECT niveau_coran n, COUNT(*) c FROM seminaristes WHERE niveau_coran IS NOT NULL GROUP BY niveau_coran") as $r) $cpt[(int)$r['n']] = (int)$r['c'];
$sans = (int)$pdo->query("SELECT COUNT(*) FROM seminaristes WHERE niveau_coran IS NULL")->fetchColumn();

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="halaqat_niveaux_coran_jospia2026.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['N°', 'Matricule', 'Nom et prénom(s)', 'Note du test', 'Niveau de Coran', 'Date', 'Par'], ';');
    foreach ($liste as $i => $r) fputcsv($o, [$i + 1, $r['matricule'], $r['nom_prenoms'], $r['note_test'], $r['niveau_coran'] ? HALAQAT_NIVEAUX[(int)$r['niveau_coran']] : '', $r['niveau_coran_date'], $r['niveau_coran_par']], ';');
    exit;
}

$titrePage = "Halaqât at-Ta'lîm - Niveau de Coran";
require_once __DIR__ . '/../includes/header.php';
if (!$PARTAGE) require_once __DIR__ . '/../includes/admin_nav.php';
$base = $PARTAGE ? BASE_URL . '/l/' . $CODE_PARTAGE : BASE_URL . '/admin/halaqat';
?>
<section class="section">
    <div class="container">
        <div class="section-titre"><span class="eyebrow">Commission scientifique</span><h2>Halaqât at-Ta'lîm : niveau de Coran</h2></div>

        <div class="grid grid-4 no-print" style="margin-bottom:18px;">
            <?php foreach (HALAQAT_NIVEAUX as $k => $nm): ?>
                <a class="carte" href="<?= $base ?>?niveau=<?= $k ?>" style="text-align:center;text-decoration:none;color:inherit;"><div class="label"><?= e($nm) ?></div><div class="valeur" style="font-size:2rem;color:var(--vert);"><?= $cpt[$k] ?></div></a>
            <?php endforeach; ?>
        </div>

        <div class="carte no-print" style="margin-bottom:20px;">
            <h3>Affecter un niveau</h3>
            <p class="text-muted" style="margin:4px 0 10px;">Tapez le nom, le matricule ou le numéro de ticket du séminariste, choisissez-le, puis touchez son niveau.</p>
            <input type="search" id="hq" placeholder="Nom, prénoms, matricule ou ticket…" autocomplete="off" style="width:100%;font-size:1.1rem;padding:.8em 1em;">
            <div id="hqRes" style="margin-top:10px;display:flex;flex-direction:column;gap:8px;"></div>
            <div id="hqMsg" role="status" style="margin-top:10px;"></div>
        </div>

        <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;align-items:center;">
            <a href="<?= $base ?>" class="btn btn-sm <?= !$filtre && ($_GET['niveau'] ?? '') !== 'aucun' ? 'btn-primaire' : 'btn-outline' ?>">Tous les affectés</a>
            <?php foreach (HALAQAT_NIVEAUX as $k => $nm): ?><a href="<?= $base ?>?niveau=<?= $k ?>" class="btn btn-sm <?= $filtre === $k ? 'btn-primaire' : 'btn-outline' ?>"><?= e($nm) ?> (<?= $cpt[$k] ?>)</a><?php endforeach; ?>
            <a href="<?= $base ?>?niveau=aucun" class="btn btn-sm <?= ($_GET['niveau'] ?? '') === 'aucun' ? 'btn-primaire' : 'btn-outline' ?>">Sans niveau (<?= $sans ?>)</a>
            <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">Imprimer</button>
        </div>
        <div class="table-wrap"><table>
            <thead><tr><th>N°</th><th>Matricule</th><th>Nom et prénom(s)</th><th>Note du test</th><th>Niveau de Coran</th><th>Affecté par</th></tr></thead>
            <tbody>
            <?php foreach ($liste as $i => $r): ?>
                <tr><td><?= $i + 1 ?></td><td class="mono"><?= e($r['matricule']) ?></td><td><strong><?= e($r['nom_prenoms']) ?></strong></td><td><?= $r['note_test'] !== null ? e($r['note_test']) . ' / 20' : '—' ?></td><td><?= $r['niveau_coran'] ? e(HALAQAT_NIVEAUX[(int)$r['niveau_coran']]) : '—' ?></td><td><?= e($r['niveau_coran_par']) ?><?= $r['niveau_coran_date'] ? ' · ' . e(date('d/m H:i', strtotime($r['niveau_coran_date']))) : '' ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$liste): ?><tr><td colspan="6" class="text-center">Aucun séminariste dans cette liste.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </div>
</section>
<script>
(function () {
    var NIV = <?= json_encode(HALAQAT_NIVEAUX, JSON_UNESCAPED_UNICODE) ?>, JETON = <?= json_encode(resJeton()) ?>, URL_ = <?= json_encode($base) ?>;
    var inp = document.getElementById('hq'), res = document.getElementById('hqRes'), msg = document.getElementById('hqMsg'), t = null, seq = 0;
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
    function carte(s) {
        var b = '';
        Object.keys(NIV).forEach(function (k) {
            var on = String(s.niveau_coran) === k;
            b += '<button type="button" class="btn btn-sm ' + (on ? 'btn-primaire' : 'btn-outline') + '" data-id="' + s.id + '" data-n="' + k + '">' + esc(NIV[k]) + '</button> ';
        });
        var note = (s.note_test !== null && s.note_test !== '') ? ' · test : <strong>' + esc(s.note_test) + ' / 20</strong>' : ' · test non composé';
        var actuel = s.niveau_coran ? ' · niveau actuel : <strong>' + esc(NIV[s.niveau_coran]) + '</strong>' : '';
        return '<div class="carte" style="padding:12px 14px;"><div style="margin-bottom:8px;"><strong>' + esc(s.nom_prenoms) + '</strong><br><small>' + esc(s.matricule) + (s.ticket_code ? ' · ticket : <strong>' + esc(s.ticket_code) + '</strong>' : '') + note + actuel + '</small></div><div style="display:flex;gap:6px;flex-wrap:wrap;">' + b + '</div></div>';
    }
    function chercher() {
        var q = inp.value.trim(), n = ++seq;
        if (q.length < 2) { res.innerHTML = ''; return; }
        fetch(URL_ + '?action=search&q=' + encodeURIComponent(q), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
            if (n !== seq) return;
            res.innerHTML = d.length ? d.map(carte).join('') : '<p class="text-muted">Aucun séminariste trouvé.</p>';
        }).catch(function () { res.innerHTML = '<p class="text-muted">Erreur de recherche.</p>'; });
    }
    inp.addEventListener('input', function () { clearTimeout(t); t = setTimeout(chercher, 250); });
    res.addEventListener('click', function (e) {
        var b = e.target.closest('button[data-n]'); if (!b) return;
        var fd = new FormData(); fd.append('action', 'assign'); fd.append('id', b.dataset.id); fd.append('niveau', b.dataset.n); fd.append('jeton', JETON);
        b.disabled = true;
        fetch(URL_, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
            msg.innerHTML = '<div class="alert ' + (d.ok ? 'alert-succes' : 'alert-erreur') + '">' + esc(d.message) + '</div>';
            if (d.ok) { chercher(); setTimeout(function () { location.reload(); }, 1500); }
            else b.disabled = false;
        }).catch(function () { msg.innerHTML = '<div class="alert alert-erreur">Erreur serveur.</div>'; b.disabled = false; });
    });
})();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
