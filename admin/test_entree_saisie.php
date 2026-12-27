<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/questionnaires.php';
exigerRole(['scientifique', 'admin', 'superadmin']);
questionnairesPreparer($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'enregistrer') {
    $notes = $_POST['note'] ?? [];
    $maj = $pdo->prepare("UPDATE seminaristes SET note_test = ?, test_complete = 1 WHERE id = ?");
    $nb = 0;
    foreach ($notes as $id => $valeur) {
        $id = (int)$id;
        $valeur = trim(str_replace(',', '.', (string)$valeur));
        // Case vide : aucune modification (un test composé en ligne n'est jamais effacé)
        if ($id <= 0 || $valeur === '' || !is_numeric($valeur)) continue;
        $n = max(0, min(20, round((float)$valeur, 2)));
        $maj->execute([$n, $id]);
        $nb++;
    }
    journaliser($pdo, "Note du test d'entrée saisie manuellement", $nb . ' saisie(s)');
    redirect('/admin/test_entree_saisie?enregistre=' . $nb);
}

$filtreNiveau = $_GET['niveau'] ?? '';
$sql = "SELECT id, nom_prenoms, matricule, niveau_affecte, note_test, test_complete FROM seminaristes WHERE (dortoir IS NULL OR dortoir <> 'Pépinière')";
$params = [];
if ($filtreNiveau !== '') { $sql .= " AND niveau_affecte = ?"; $params[] = $filtreNiveau; }
$sql .= " ORDER BY niveau_affecte, nom_prenoms";
$st = $pdo->prepare($sql);
$st->execute($params);
$liste = $st->fetchAll();
$niveauxListe = listeNiveaux();

$titrePage = "Saisie du test d'entrée";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
?>
<section class="section">
    <div class="container">
        <div class="section-titre">
            <h2>Saisie manuelle du test d'entrée</h2>
            <p>Note sur 20 du test d'entrée, saisie à la main. Elle est reprise automatiquement sur le bulletin. Laisser une case vide ne modifie pas la note existante.</p>
        </div>

        <?php if (isset($_GET['enregistre'])): ?>
            <div class="alert alert-succes">Notes enregistrées (<?= (int)$_GET['enregistre'] ?> saisie(s)).</div>
        <?php endif; ?>

        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
            <form method="get">
                <select name="niveau" onchange="this.form.submit()">
                    <option value="">Tous les niveaux</option>
                    <?php foreach ($niveauxListe as $n): ?>
                        <option value="<?= e($n) ?>" <?= $filtreNiveau === $n ? 'selected' : '' ?>><?= e($n) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
            <input type="search" id="filtre-nom" placeholder="Rechercher un nom ou un matricule" style="min-width:260px;">
        </div>

        <?php if (!$liste): ?>
            <div class="carte"><p>Aucun séminariste à afficher.</p></div>
        <?php else: ?>
        <form method="post">
            <input type="hidden" name="_csrf" value="<?= e(csrfJeton()) ?>">
            <input type="hidden" name="action" value="enregistrer">
            <div class="carte" style="overflow-x:auto;">
                <table class="table" id="table-entree">
                    <thead><tr><th>Niveau</th><th>Nom et prénom(s)</th><th>Matricule</th><th>Note /20 actuelle</th><th>Nouvelle note /20</th></tr></thead>
                    <tbody>
                    <?php foreach ($liste as $s): ?>
                        <tr data-recherche="<?= e(mb_strtolower($s['nom_prenoms'] . ' ' . $s['matricule'], 'UTF-8')) ?>">
                            <td><?= e($s['niveau_affecte'] ?? '—') ?></td>
                            <td><?= e($s['nom_prenoms']) ?></td>
                            <td><?= e($s['matricule']) ?></td>
                            <td><?= $s['note_test'] !== null ? e(rtrim(rtrim(number_format((float)$s['note_test'], 2, ',', ''), '0'), ',')) : '—' ?></td>
                            <td><input type="text" inputmode="decimal" name="note[<?= (int)$s['id'] ?>]" value="" placeholder="ex. 14,5" style="width:100px;"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p style="margin-top:14px;"><button type="submit" class="btn btn-primaire">Enregistrer les notes</button></p>
        </form>
        <?php endif; ?>
    </div>
</section>
<script>
document.getElementById('filtre-nom').addEventListener('input', function () {
    var q = this.value.trim().toLowerCase();
    document.querySelectorAll('#table-entree tbody tr').forEach(function (tr) {
        tr.style.display = tr.dataset.recherche.indexOf(q) !== -1 ? '' : 'none';
    });
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
