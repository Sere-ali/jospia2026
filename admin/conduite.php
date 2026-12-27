<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/bulletin_calcul.php';
exigerRole(['scientifique', 'admin', 'superadmin']);
bulletinPreparer($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'enregistrer') {
    $notes = $_POST['conduite'] ?? [];
    $maj = $pdo->prepare("UPDATE seminaristes SET conduite = ? WHERE id = ?");
    $nb = 0;
    foreach ($notes as $id => $valeur) {
        $id = (int)$id;
        $valeur = trim(str_replace(',', '.', (string)$valeur));
        if ($id <= 0) continue;
        if ($valeur === '') { $maj->execute([null, $id]); $nb++; continue; }
        if (!is_numeric($valeur)) continue;
        $n = max(0, min(20, round((float)$valeur, 2)));
        $maj->execute([$n, $id]);
        $nb++;
    }
    journaliser($pdo, 'Conduite des séminaristes enregistrée', $nb . ' saisie(s)');
    redirect('/admin/conduite?enregistre=' . $nb);
}

$filtreNiveau = $_GET['niveau'] ?? '';
$sql = "SELECT id, nom_prenoms, matricule, niveau_affecte, conduite FROM seminaristes
        WHERE niveau_affecte IS NOT NULL AND niveau_affecte <> '' AND niveau_affecte <> 'Pépinière'";
$params = [];
if ($filtreNiveau !== '') { $sql .= " AND niveau_affecte = ?"; $params[] = $filtreNiveau; }
$sql .= " ORDER BY niveau_affecte, nom_prenoms";
$st = $pdo->prepare($sql);
$st->execute($params);
$liste = $st->fetchAll();
$niveauxListe = listeNiveaux();

$titrePage = "Conduite";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
?>
<section class="section">
    <div class="container">
        <div class="section-titre">
            <h2>Conduite des séminaristes</h2>
            <p>Note de conduite sur 20, attribuée par la commission scientifique. Elle apparaît automatiquement sur le bulletin.</p>
        </div>

        <?php if (isset($_GET['enregistre'])): ?>
            <div class="alert alert-succes">Conduite enregistrée (<?= (int)$_GET['enregistre'] ?> saisie(s)).</div>
        <?php endif; ?>

        <form method="get" style="margin-bottom:14px;">
            <select name="niveau" onchange="this.form.submit()">
                <option value="">Tous les niveaux</option>
                <?php foreach ($niveauxListe as $n): ?>
                    <option value="<?= e($n) ?>" <?= $filtreNiveau === $n ? 'selected' : '' ?>><?= e($n) ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <?php if (!$liste): ?>
            <div class="carte"><p>Aucun séminariste classé par niveau pour le moment.</p></div>
        <?php else: ?>
        <form method="post">
            <input type="hidden" name="_csrf" value="<?= e(csrfJeton()) ?>">
            <input type="hidden" name="action" value="enregistrer">
            <div class="carte" style="overflow-x:auto;">
                <table class="table">
                    <thead><tr><th>Niveau</th><th>Nom et prénom(s)</th><th>Matricule</th><th>Conduite /20</th></tr></thead>
                    <tbody>
                    <?php foreach ($liste as $s): ?>
                        <tr>
                            <td><?= e($s['niveau_affecte']) ?></td>
                            <td><?= e($s['nom_prenoms']) ?></td>
                            <td><?= e($s['matricule']) ?></td>
                            <td><input type="text" inputmode="decimal" name="conduite[<?= (int)$s['id'] ?>]" value="<?= $s['conduite'] !== null ? e(rtrim(rtrim(number_format((float)$s['conduite'], 2, ',', ''), '0'), ',')) : '' ?>" style="width:90px;"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p style="margin-top:14px;"><button type="submit" class="btn btn-primaire">Enregistrer la conduite</button></p>
        </form>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
