<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/bulletin_calcul.php';
exigerRole(['scientifique', 'admin', 'superadmin']);

$filtreNiveau = $_GET['niveau'] ?? '';
$sql = "SELECT * FROM seminaristes WHERE 1=1";
$params = [];
if ($filtreNiveau !== '') {
    $sql .= " AND niveau_affecte = ?";
    $params[] = $filtreNiveau;
}
$sql .= " ORDER BY niveau_affecte, nom_prenoms";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$seminaristesListe = $stmt->fetchAll();
$seminaristesListe = bulletinTrierMerite($pdo, $seminaristesListe); // ordre de mérite
$pages = array_chunk($seminaristesListe, 1); // un bulletin par feuille A4
$niveauxListe = listeNiveaux();

// Nombre de bulletins par niveau et par genre (pour les boutons de téléchargement)
$compte = [];
foreach ($pdo->query("SELECT niveau_affecte, genre, COUNT(*) AS n FROM seminaristes GROUP BY niveau_affecte, genre")->fetchAll() as $c) {
    $cle = (string)$c['niveau_affecte'];
    $g = stripos((string)$c['genre'], 'f') === 0 ? 'feminin' : 'masculin';
    $compte[$cle][$g] = ($compte[$cle][$g] ?? 0) + (int)$c['n'];
}

$titrePage = "Impression des bulletins";
require_once __DIR__ . '/../includes/header.php';
?>
<section class="section">
    <div class="container">
        <div class="no-print" style="text-align:center;margin-bottom:20px;">
            <a href="<?= BASE_URL ?>/admin/notes" class="btn btn-outline btn-sm">&larr; Retour à la saisie des notes</a>
            <form method="get" style="display:inline-flex;gap:8px;">
                <select name="niveau" onchange="this.form.submit()">
                    <option value="">Tous les niveaux (<?= count($seminaristesListe) ?> bulletins)</option>
                    <?php foreach ($niveauxListe as $n): ?>
                        <option value="<?= e($n) ?>" <?= $filtreNiveau === $n ? 'selected' : '' ?>><?= e($n) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
            <a href="<?= BASE_URL ?>/admin/bulletin_pdf?tous=1&niveau=<?= urlencode($filtreNiveau) ?>" class="btn btn-primaire">Télécharger en PDF - <?= count($seminaristesListe) ?> bulletin(s), 1 par feuille A4</a>
        </div>

        <div class="no-print" style="margin-bottom:24px;">
            <h3 style="text-align:center;">Télécharger par niveau et par genre</h3>
            <?php foreach ($niveauxListe as $n):
                $nM = $compte[$n]['masculin'] ?? 0; $nF = $compte[$n]['feminin'] ?? 0; ?>
                <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:center;margin-bottom:8px;">
                    <strong style="min-width:140px;text-align:right;"><?= e($n) ?></strong>
                    <a href="<?= BASE_URL ?>/admin/bulletin_pdf?tous=1&niveau=<?= urlencode($n) ?>&genre=masculin" class="btn btn-sm btn-primaire<?= $nM ? '' : ' disabled' ?>" <?= $nM ? '' : 'aria-disabled="true" onclick="return false;"' ?>>Frères (<?= $nM ?>)</a>
                    <a href="<?= BASE_URL ?>/admin/bulletin_pdf?tous=1&niveau=<?= urlencode($n) ?>&genre=feminin" class="btn btn-sm btn-primaire<?= $nF ? '' : ' disabled' ?>" <?= $nF ? '' : 'aria-disabled="true" onclick="return false;"' ?>>Sœurs (<?= $nF ?>)</a>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (!$seminaristesListe): ?>
            <div class="alert alert-info">Aucun bulletin à imprimer pour ce filtre.</div>
        <?php endif; ?>

        <?php foreach ($pages as $page): ?>
            <div class="page-bulletins">
                <?php foreach ($page as $seminariste): ?>
                    <?php require __DIR__ . '/../includes/bulletin_rendu.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
