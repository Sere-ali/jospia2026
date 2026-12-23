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
    // Chaque mot doit se trouver quelque part (« Fatou Bamba » ou « Bamba Fatou » donnent le même résultat)
    $ticket = ticketNormaliser($q);
    $mots = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY);
    $conditions = []; $params = [];
    foreach ($mots as $mot) {
        $m = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $mot) . '%';
        // Jointure avec le compte de connexion : le nom du compte et l'identifiant comptent aussi
        $conditions[] = "(s.matricule LIKE ? OR s.nom_prenoms LIKE ? OR s.ticket_code LIKE ? OR c.nom_affiche LIKE ? OR c.identifiant LIKE ?)";
        array_push($params, $m, $m, $m, $m, $m);
    }
    $sql = "SELECT s.id, s.matricule, s.ticket_code, s.nom_prenoms, s.note_test, s.test_complete, s.niveau_coran, c.identifiant
        FROM seminaristes s
        LEFT JOIN comptes c ON c.seminariste_id = s.id
        WHERE (" . implode(' AND ', $conditions) . ") OR s.ticket_code = ?
        GROUP BY s.id ORDER BY s.nom_prenoms LIMIT 10";
    $params[] = $ticket;
    $st = $pdo->prepare($sql);
    $st->execute($params);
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

/* ---- 2 bis. Suppression du niveau affecté (la fiche du séminariste reste ; sa suppression est réservée au super administrateur) ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'retirer') {
    if (!hash_equals(resJeton(), (string)($_POST['jeton'] ?? ''))) halaqatJson(['ok' => false, 'message' => 'Page expirée : rechargez la page.'], 400);
    $id = (int)($_POST['id'] ?? 0);
    $s = $pdo->prepare("SELECT nom_prenoms, niveau_coran FROM seminaristes WHERE id = ?");
    $s->execute([$id]);
    $ligne = $s->fetch(PDO::FETCH_ASSOC);
    if (!$ligne) halaqatJson(['ok' => false, 'message' => 'Séminariste introuvable.'], 404);
    if (!$ligne['niveau_coran']) halaqatJson(['ok' => false, 'message' => 'Aucun niveau à supprimer pour ' . $ligne['nom_prenoms'] . '.'], 422);
    $pdo->prepare("UPDATE seminaristes SET niveau_coran = NULL, niveau_coran_date = NULL, niveau_coran_par = NULL WHERE id = ?")->execute([$id]);
    if (!$PARTAGE) journaliser($pdo, 'Niveau de Coran supprimé', $ligne['nom_prenoms']);
    halaqatJson(['ok' => true, 'message' => 'Niveau supprimé pour ' . $ligne['nom_prenoms'] . '.']);
}

/* ---- 3. Récapitulatif et export ---- */
$filtre = (int)($_GET['niveau'] ?? 0);
$aucun = ($_GET['niveau'] ?? '') === 'aucun';
$params = [];
if ($aucun) { $where = 'niveau_coran IS NULL'; }
elseif ($filtre >= 1 && $filtre <= 4) { $where = 'niveau_coran = ?'; $params[] = $filtre; }
else { $where = 'niveau_coran IS NOT NULL'; }
$st = $pdo->prepare("SELECT id, matricule, nom_prenoms, genre, note_test, niveau_coran, niveau_coran_date, niveau_coran_par FROM seminaristes WHERE $where ORDER BY niveau_coran, genre, nom_prenoms");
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
<style>
/* Halaqât : mise en page téléphone et tablette */
.hq-stats { display:grid; grid-template-columns:repeat(4,1fr); gap:14px; margin-bottom:18px; }
.hq-stat { text-align:center; text-decoration:none; color:inherit; border-top:4px solid var(--vert); transition:transform .15s, box-shadow .15s; }
.hq-stat:hover { transform:translateY(-2px); box-shadow:0 10px 24px rgba(15,95,58,.12); }
.hq-stat .label { font-size:.92rem; color:var(--texte-doux, #4b5b53); }
.hq-stat .valeur { font-size:2.2rem; font-weight:700; color:var(--vert); line-height:1.1; margin-top:4px; }
.hq-recherche { margin-bottom:20px; }
.hq-recherche h3 { margin:0 0 4px; }
.hq-input { width:100%; font-size:1.1rem; padding:.8em 1em; border-radius:999px; }
.hq-barre { display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
.hq-barre .hq-input { flex:1 1 220px; width:auto; }
.hq-bouton { min-height:44px; }
.hq-resultat { padding:12px 14px; }
.hq-resultat .nom { font-size:1.05rem; }
.hq-niveaux { display:flex; gap:6px; flex-wrap:wrap; margin-top:8px; }
.hq-niv { border-radius:999px; }
.hq-filtres { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:12px; align-items:center; }
.hq-tableau { border-radius:14px; overflow-x:auto; -webkit-overflow-scrolling:touch; }
@media (max-width: 900px) {
    .hq-stats { grid-template-columns:repeat(2,1fr); }
}
@media (max-width: 640px) {
    .hq-stats { gap:10px; }
    .hq-stat .valeur { font-size:1.8rem; }
    .hq-stat .label { font-size:.85rem; }
    .hq-input { font-size:16px; }
    .hq-niveaux .btn, .hq-filtres .btn { min-height:44px; flex:1 1 auto; }
    .hq-filtres { flex-wrap:nowrap; overflow-x:auto; padding-bottom:6px; }
    .hq-filtres .btn { flex:0 0 auto; white-space:nowrap; }
    .hq-filtres .btn-imprimer { margin-left:0; }
    .hq-tableau table { min-width:560px; }
    .hq-groupe td { background:#E8F3EC; color:var(--vert); padding-top:12px; }
}
</style>
<section class="section">
    <div class="container">
        <div class="section-titre"><span class="eyebrow">Commission scientifique</span><h2>Halaqât at-Ta'lîm : niveau de Coran</h2></div>

        <div class="hq-stats no-print">
            <?php foreach (HALAQAT_NIVEAUX as $k => $nm): ?>
                <a class="carte hq-stat" href="<?= $base ?>?niveau=<?= $k ?>"><div class="label"><?= e($nm) ?></div><div class="valeur"><?= $cpt[$k] ?></div></a>
            <?php endforeach; ?>
        </div>

        <div class="carte hq-recherche no-print">
            <h3>Affecter un niveau</h3>
            <p class="text-muted" style="margin:4px 0 12px;">Tapez le nom, le matricule ou le numéro de ticket du séminariste, choisissez-le, puis touchez son niveau.</p>
            <form id="hqForm" class="hq-barre" onsubmit="return false;">
                <input type="search" id="hq" class="hq-input" placeholder="Nom, prénoms, matricule ou ticket…" autocomplete="off" enterkeyhint="search">
                <button type="submit" class="btn btn-primaire hq-bouton">Chercher</button>
                <button type="button" class="btn btn-outline hq-bouton" id="hqRecharger">Recharger</button>
            </form>
            <div id="hqRes" style="margin-top:12px;display:flex;flex-direction:column;gap:10px;"></div>
            <div id="hqMsg" role="status" style="margin-top:10px;"></div>
        </div>

        <div class="hq-filtres no-print">
            <a href="<?= $base ?>" class="btn btn-sm <?= !$filtre && ($_GET['niveau'] ?? '') !== 'aucun' ? 'btn-primaire' : 'btn-outline' ?>">Tous les affectés</a>
            <?php foreach (HALAQAT_NIVEAUX as $k => $nm): ?><a href="<?= $base ?>?niveau=<?= $k ?>" class="btn btn-sm <?= $filtre === $k ? 'btn-primaire' : 'btn-outline' ?>"><?= e($nm) ?> (<?= $cpt[$k] ?>)</a><?php endforeach; ?>
            <a href="<?= $base ?>?niveau=aucun" class="btn btn-sm <?= ($_GET['niveau'] ?? '') === 'aucun' ? 'btn-primaire' : 'btn-outline' ?>">Sans niveau (<?= $sans ?>)</a>
            <button type="button" class="btn btn-outline btn-sm btn-imprimer" onclick="window.print()">Imprimer</button>
        </div>
        <div class="table-wrap hq-tableau"><table>
            <thead><tr><th>N°</th><th>Matricule</th><th>Nom et prénom(s)</th><th>Note du test</th><th>Niveau de Coran</th><th>Affecté par</th><?php if ($aucun): ?><th>Affecter un niveau</th><?php endif; ?></tr></thead>
            <tbody>
            <?php
            // Dans chaque niveau : les masculins d'abord, puis les féminins, chacun sous son en-tête
            $cleSuivie = null;
            $libelleGenre = function ($g) { $g = (string)$g; return stripos($g, 'f') === 0 ? 'Féminins' : (stripos($g, 'm') === 0 ? 'Masculins' : 'Genre non renseigné'); };
            foreach ($liste as $i => $r):
                $cle = ($r['niveau_coran'] ?: 'sans') . '|' . $libelleGenre($r['genre'] ?? '');
                if ($cle !== $cleSuivie):
                    $cleSuivie = $cle;
                    $nbGroupe = 0;
                    foreach ($liste as $x) { if ((($x['niveau_coran'] ?: 'sans') . '|' . $libelleGenre($x['genre'] ?? '')) === $cle) $nbGroupe++; }
                    $titreNiveau = $r['niveau_coran'] ? HALAQAT_NIVEAUX[(int)$r['niveau_coran']] : 'Sans niveau';
            ?>
                <tr class="hq-groupe"><td colspan="<?= $aucun ? 7 : 6 ?>"><strong><?= e($titreNiveau) ?></strong> — <?= e($libelleGenre($r['genre'] ?? '')) ?> (<?= $nbGroupe ?>)</td></tr>
            <?php endif; ?>
                <tr><td><?= $i + 1 ?></td><td class="mono"><?= e($r['matricule']) ?></td><td><strong><?= e($r['nom_prenoms']) ?></strong></td><td><?= $r['note_test'] !== null ? e($r['note_test']) . ' / 20' : '—' ?></td><td><?= $r['niveau_coran'] ? e(HALAQAT_NIVEAUX[(int)$r['niveau_coran']]) : '—' ?></td><td><?= e($r['niveau_coran_par']) ?><?= $r['niveau_coran_date'] ? ' · ' . e(date('d/m H:i', strtotime($r['niveau_coran_date']))) : '' ?></td><?php if ($aucun): ?><td><div class="hq-niveaux"><?php foreach (HALAQAT_NIVEAUX as $k => $nm): ?><button type="button" class="btn btn-sm btn-outline hq-niv" data-id="<?= (int)$r['id'] ?>" data-n="<?= $k ?>"><?= e($nm) ?></button><?php endforeach; ?></div></td><?php endif; ?></tr>
            <?php endforeach; ?>
            <?php if (!$liste): ?><tr><td colspan="<?= $aucun ? 7 : 6 ?>" class="text-center">Aucun séminariste dans cette liste.</td></tr><?php endif; ?>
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
            b += '<button type="button" class="btn btn-sm hq-niv ' + (on ? 'btn-primaire' : 'btn-outline') + '" data-id="' + s.id + '" data-n="' + k + '">' + esc(NIV[k]) + '</button>';
        });
        var note = (s.note_test !== null && s.note_test !== '') ? ' · test : <strong>' + esc(s.note_test) + ' / 20</strong>' : ' · test non composé';
        var actuel = s.niveau_coran ? ' · niveau actuel : <strong>' + esc(NIV[s.niveau_coran]) + '</strong>' : '';
        var suppr = s.niveau_coran ? '<button type="button" class="btn btn-sm btn-danger hq-suppr" data-id="' + s.id + '" data-retirer="1">Supprimer le niveau</button>' : '';
        return '<div class="carte hq-resultat"><div><span class="nom"><strong>' + esc(s.nom_prenoms) + '</strong></span><br><small>' + esc(s.matricule) + (s.ticket_code ? ' · ticket : <strong>' + esc(s.ticket_code) + '</strong>' : '') + note + actuel + '</small></div><div class="hq-niveaux">' + b + '</div>' + (suppr ? '<div style="margin-top:8px;">' + suppr + '</div>' : '') + '</div>';
    }
    function chercher() {
        var q = inp.value.trim(), n = ++seq;
        if (q.length < 2) { res.innerHTML = ''; return; }
        fetch(URL_ + '?action=search&q=' + encodeURIComponent(q), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
            if (n !== seq) return;
            res.innerHTML = d.length ? d.map(carte).join('') : '<div class="alert alert-erreur">Introuvable : cette personne n\'est pas dans la base des séminaristes. Vérifiez l\'orthographe, ou cherchez par matricule ou ticket.</div>';
        }).catch(function () { res.innerHTML = '<p class="text-muted">Erreur de recherche.</p>'; });
    }
    inp.addEventListener('input', function () { clearTimeout(t); t = setTimeout(chercher, 250); });
    document.getElementById('hqForm').addEventListener('submit', function () { clearTimeout(t); chercher(); });
    document.getElementById('hqRecharger').addEventListener('click', function () { location.reload(); });
    document.addEventListener('click', function (e) {
        var sup = e.target.closest('button[data-retirer]');
        if (sup) {
            if (!confirm('Supprimer le niveau de cette personne ? (la fiche reste dans la base)')) return;
            var fs = new FormData(); fs.append('action', 'retirer'); fs.append('id', sup.dataset.id); fs.append('jeton', JETON);
            sup.disabled = true;
            fetch(URL_, { method: 'POST', body: fs, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
                msg.innerHTML = '<div class="alert ' + (d.ok ? 'alert-succes' : 'alert-erreur') + '">' + esc(d.message) + '</div>';
                if (d.ok) { chercher(); setTimeout(function () { location.reload(); }, 1500); }
                else sup.disabled = false;
            }).catch(function () { msg.innerHTML = '<div class="alert alert-erreur">Erreur serveur.</div>'; sup.disabled = false; });
            return;
        }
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
