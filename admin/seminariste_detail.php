<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['admin', 'superadmin']);

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM seminaristes WHERE id = ?");
$stmt->execute([$id]);
$s = $stmt->fetch();
if (!$s) { die("Séminariste introuvable."); }
testRepriseAutoPreparer($pdo);

// Autoriser / retirer la nouvelle composition du test d'entrée : réservé au superadmin.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['autoriser_reprise', 'retirer_reprise'], true)) {
    if (!estSuperAdmin()) { http_response_code(403); die("Seul le superadmin peut autoriser à refaire le test d'entrée."); }
    $autoriser = ($_POST['action'] === 'autoriser_reprise') ? 1 : 0;
    $pdo->prepare("UPDATE seminaristes SET reprise_autorisee = ? WHERE id = ?")->execute([$autoriser, $id]);
    journaliser($pdo, $autoriser ? "Reprise du test d'entrée autorisée" : "Reprise du test d'entrée retirée", $s['nom_prenoms']);
    $_SESSION['flash_succes'] = $autoriser ? "Le séminariste peut refaire son test d'entrée depuis son espace." : "Autorisation retirée.";
    redirect('/admin/seminariste_detail?id=' . $id);
}

$titrePage = "Détail - " . $s['nom_prenoms'];
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
?>
<section class="section">
    <div class="container form-wrap">
        <a href="<?= BASE_URL ?>/admin/seminaristes" class="btn btn-outline btn-sm">&larr; Retour à la liste</a>
        <div class="carte" style="margin-top:16px;">
            <?php if ($s['photo']): ?><img src="<?= BASE_URL ?>/uploads/photos/<?= e($s['photo']) ?>" style="width:110px;height:130px;object-fit:cover;border-radius:8px;float:right;margin-left:16px;border:2px solid var(--vert);"><?php endif; ?>
            <h2><?= e($s['nom_prenoms']) ?></h2>
            <p><span class="pill pill-vert"><?= e($s['anyama']) ?> - <?= e($s['section']) ?></span> <span class="pill pill-gris"><?= e($s['dortoir']) ?></span>
               <?php if ($s['test_complete']): ?><span class="pill pill-or"><?= e($s['niveau_affecte']) ?> - <?= e($s['note_test']) ?>/20</span><?php endif; ?></p>

            <h3>Identité</h3>
            <p><strong>Matricule :</strong> <span class="mono"><?= e($s['matricule']) ?></span><br>
               <strong>Genre :</strong> <?= e($s['genre']) ?> - <strong>Âge :</strong> <?= e($s['age']) ?> ans<br>
               <strong>Niveau d'études :</strong> <?= e($s['niveau_etude']) ?><br>
               <strong>Lieu de résidence :</strong> <?= e($s['lieu_residence']) ?><br>
               <strong>Contact :</strong> <?= e($s['contact']) ?></p>

            <h3>Sous-comité</h3>
            <p><strong>Sous-comité :</strong> <?= e($s['anyama']) ?><br>
               <strong>Section :</strong> <?= e($s['section']) ?></p>

            <h3>Santé</h3>
            <p><?= e($s['maladie']) ?><?= $s['maladie_autre'] ? ' - ' . e($s['maladie_autre']) : '' ?></p>

            <h3>Contact d'urgence</h3>
            <p><?= e($s['parent_nom']) ?> (<?= e($s['parent_lien']) ?>) - <?= e($s['parent_contact']) ?></p>

            <?php if (!empty($_SESSION['flash_succes'])): ?><div class="alert alert-succes" style="margin-top:14px;"><?= e($_SESSION['flash_succes']) ?></div><?php unset($_SESSION['flash_succes']); endif; ?>
            <?php if (estSuperAdmin() && $s['test_complete'] && $s['dortoir'] !== 'Pépinière'): ?>
                <div class="carte" style="margin-top:16px;border:2px dashed var(--orange,#F77F00);">
                    <strong>Refaire le test d'entrée</strong>
                    <p style="margin:6px 0 12px;color:var(--texte-doux);">Réservé au superadmin. Tant que la reprise n'est pas utilisée, l'ancienne note et le niveau restent en place.</p>
                    <?php if (!empty($s['reprise_autorisee'])): ?>
                        <span class="pill pill-or">Reprise autorisée</span>
                        <form method="post" style="display:inline;margin-left:8px;"><input type="hidden" name="_csrf" value="<?= e(csrfJeton()) ?>"><input type="hidden" name="action" value="retirer_reprise"><button class="btn btn-sm btn-outline">Retirer l'autorisation</button></form>
                    <?php else: ?>
                        <form method="post" onsubmit="return confirm('Autoriser ce séminariste à refaire son test d\'entrée ?');"><input type="hidden" name="_csrf" value="<?= e(csrfJeton()) ?>"><input type="hidden" name="action" value="autoriser_reprise"><button class="btn btn-or">Autoriser à refaire le test</button></form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div style="margin-top:20px;display:flex;gap:10px;flex-wrap:wrap;">
                <a href="<?= BASE_URL ?>/admin/download_fiche?id=<?= $s['id'] ?>" class="btn btn-primaire">Fiche d'inscription</a>
                <a href="<?= BASE_URL ?>/admin/download_badge_seminariste?id=<?= $s['id'] ?>" class="btn btn-or">Badge</a>
                <a href="<?= BASE_URL ?>/admin/download_diplome?id=<?= $s['id'] ?>" class="btn btn-or">Diplôme</a>
                <?php if ($s['test_complete']): ?>
                    <a href="<?= BASE_URL ?>/admin/correction?id=<?= $s['id'] ?>" class="btn btn-outline">Correction du test</a>
                <?php endif; ?>
                <a href="<?= BASE_URL ?>/admin/notes?id=<?= $s['id'] ?>" class="btn btn-outline">Saisir ses notes</a>
                <a href="<?= BASE_URL ?>/admin/bulletin?id=<?= $s['id'] ?>" class="btn btn-outline">Voir son bulletin</a>
            </div>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
