<?php
require_once __DIR__ . '/../includes/init.php';
exigerProtocole();
date_default_timezone_set('Africa/Abidjan');
require_once __DIR__ . '/../includes/protocole.php';
protocolePreparer($pdo);
$titrePage = "Commission Protocole - Officiels";
$erreurs = []; $succes = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'supprimer' && $id) {
        $pdo->prepare("DELETE FROM officiels_protocole WHERE id = ?")->execute([$id]);
        journaliser($pdo, 'Officiel supprimé', '#' . $id);
        $succes = "Officiel supprimé.";
    } elseif ($action === 'ajouter' || ($action === 'modifier' && $id)) {
        $nom = trim(preg_replace('/\s+/u', ' ', $_POST['nom_prenoms'] ?? ''));
        $prof = trim(preg_replace('/\s+/u', ' ', $_POST['profession'] ?? ''));
        $genre = in_array($_POST['genre'] ?? '', ['Homme', 'Femme'], true) ? $_POST['genre'] : '';
        $contact = numeroLocal($_POST['contact'] ?? '');
        if (mb_strlen($nom) < 3) $erreurs[] = "Indiquez le nom et les prénoms.";
        if ($prof === '') $erreurs[] = "Indiquez la profession.";
        if ($genre === '') $erreurs[] = "Choisissez le genre : Homme ou Femme.";
        if (!preg_match('/^[0-9]{8,15}$/', $contact)) $erreurs[] = "Indiquez un contact valide (chiffres uniquement).";
        if (!$erreurs) {
            if ($action === 'modifier') {
                $pdo->prepare("UPDATE officiels_protocole SET nom_prenoms=?, profession=?, genre=?, contact=? WHERE id=?")->execute([mb_substr($nom, 0, 190), mb_substr($prof, 0, 190), $genre, $contact, $id]);
                journaliser($pdo, 'Officiel modifié', $nom);
                $succes = "Officiel modifié.";
            } else {
                $pdo->prepare("INSERT INTO officiels_protocole (nom_prenoms, profession, genre, contact) VALUES (?,?,?,?)")->execute([mb_substr($nom, 0, 190), mb_substr($prof, 0, 190), $genre, $contact]);
                journaliser($pdo, 'Officiel enregistré', $nom);
                $succes = "Officiel enregistré : " . $nom . "."; $_POST = [];
            }
        }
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
$edit = null;
if (isset($_GET['modifier'])) { $se = $pdo->prepare("SELECT * FROM officiels_protocole WHERE id = ?"); $se->execute([(int)$_GET['modifier']]); $edit = $se->fetch(); }
$v = fn($k) => e($_POST[$k] ?? ($edit[$k] ?? ''));
$gSel = $_POST['genre'] ?? ($edit['genre'] ?? '');

require_once __DIR__ . '/../includes/header.php';
if (estAdmin()) require_once __DIR__ . '/../includes/admin_nav.php';
$base = BASE_URL . '/protocole/officiels';
?>
<section class="section">
    <div class="container">
        <div class="section-titre no-print"><span class="eyebrow">Commission Protocole</span><h2>Enregistrement des officiels</h2></div>
        <?php foreach ($erreurs as $err): ?><div class="alert alert-erreur"><?= e($err) ?></div><?php endforeach; ?>
        <?php if ($succes): ?><div class="alert alert-succes"><?= e($succes) ?></div><?php endif; ?>

        <div class="grid grid-3 no-print" style="margin-bottom:20px;">
            <div class="carte" style="text-align:center;"><div class="label">Total des officiels</div><div class="valeur" style="font-size:2rem;color:var(--vert);"><?= (int)$stats['total'] ?></div></div>
            <div class="carte" style="text-align:center;"><div class="label">Hommes</div><div class="valeur" style="font-size:2rem;"><?= (int)$stats['h'] ?></div></div>
            <div class="carte" style="text-align:center;"><div class="label">Femmes</div><div class="valeur" style="font-size:2rem;color:var(--orange-fonce);"><?= (int)$stats['f'] ?></div></div>
        </div>

        <form method="post" class="carte form-pro no-print" style="margin-bottom:20px;" data-no-ajax>
            <input type="hidden" name="action" value="<?= $edit ? 'modifier' : 'ajouter' ?>">
            <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
            <h3><?= $edit ? "Modifier l'officiel" : 'Enregistrer un officiel' ?></h3>
            <div class="form-row">
                <div class="form-group"><label>Nom et prénom(s) <span class="req">*</span></label><input type="text" name="nom_prenoms" required value="<?= $v('nom_prenoms') ?>"></div>
                <div class="form-group"><label>Profession <span class="req">*</span></label><input type="text" name="profession" required value="<?= $v('profession') ?>"></div>
            </div>
            <div class="form-row">
                <div class="form-group"><label>Genre <span class="req">*</span></label>
                    <div style="display:flex;gap:12px;flex-wrap:wrap;">
                        <?php foreach (['Homme', 'Femme'] as $g): ?>
                        <label style="flex:1;min-width:120px;display:flex;align-items:center;gap:8px;padding:12px 14px;border:1.5px solid #cfd8d2;border-radius:10px;cursor:pointer;font-weight:600;">
                            <input type="radio" name="genre" value="<?= $g ?>" required <?= $gSel === $g ? 'checked' : '' ?>> <?= $g ?></label>
                        <?php endforeach; ?>
                    </div></div>
                <div class="form-group"><label>Contact <span class="req">*</span></label><input type="tel" name="contact" inputmode="tel" required value="<?= $v('contact') ?>"></div>
            </div>
            <button class="btn btn-primaire"><?= $edit ? 'Enregistrer' : 'Ajouter' ?></button>
            <?php if ($edit): ?><a href="<?= $base ?>" class="btn btn-outline">Annuler</a><?php endif; ?>
        </form>

        <div class="no-print" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;align-items:center;">
            <a href="<?= $base ?>" class="btn btn-sm <?= $vue === '' ? 'btn-primaire' : 'btn-outline' ?>">Tous</a>
            <a href="<?= $base ?>?genre=Homme" class="btn btn-sm <?= $vue === 'Homme' ? 'btn-primaire' : 'btn-outline' ?>">Hommes (<?= (int)$stats['h'] ?>)</a>
            <a href="<?= $base ?>?genre=Femme" class="btn btn-sm <?= $vue === 'Femme' ? 'btn-primaire' : 'btn-outline' ?>">Femmes (<?= (int)$stats['f'] ?>)</a>
            <form method="get" style="display:flex;gap:8px;margin:0;">
                <?php if ($vue): ?><input type="hidden" name="genre" value="<?= e($vue) ?>"><?php endif; ?>
                <input type="text" name="q" placeholder="Nom, profession ou contact..." value="<?= e($q) ?>" style="max-width:240px;">
                <button class="btn btn-outline btn-sm">Rechercher</button>
            </form>
            <a href="<?= $base ?>?csv=1<?= $vue ? '&genre=' . $vue : '' ?>" class="btn btn-or btn-sm">Télécharger (Excel / CSV)</a>
            <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">Imprimer</button>
        </div>

        <h3 style="margin:10px 0;">Officiels — Séminaire JOSPIA 2026<?= $vue ? ' · ' . ($vue === 'Homme' ? 'Hommes' : 'Femmes') : '' ?> (<?= count($liste) ?>)</h3>
        <div class="table-wrap"><table>
            <thead><tr><th>N°</th><th>Nom et prénom(s)</th><th>Profession</th><th>Genre</th><th>Contact</th><th class="no-print">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($liste as $i => $r): ?>
                <tr><td><?= $i + 1 ?></td><td><strong><?= e($r['nom_prenoms']) ?></strong></td><td><?= e($r['profession']) ?></td><td><?= e($r['genre']) ?></td><td class="mono"><?= e($r['contact']) ?></td>
                <td class="no-print" style="white-space:nowrap;"><a href="?modifier=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline">Modifier</a>
                    <form method="post" style="display:inline;" onsubmit="return confirm('Supprimer cet officiel ?');"><input type="hidden" name="action" value="supprimer"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-danger">Supprimer</button></form></td></tr>
            <?php endforeach; ?>
            <?php if (!$liste): ?><tr><td colspan="6" class="text-center">Aucun officiel enregistré.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
