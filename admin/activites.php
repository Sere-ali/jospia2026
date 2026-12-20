<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/activites.php';
exigerRole(['scientifique', 'admin', 'superadmin']);
activitesPreparer($pdo);

$erreurs = []; $succes = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'ajouter';
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'supprimer' && $id) {
        if (!estSuperAdmin()) { $erreurs[] = "Seul le super administrateur peut supprimer une activité."; }
        else { $pdo->prepare("DELETE FROM activites WHERE id = ?")->execute([$id]); $succes = "Activité supprimée."; }
    } elseif ($action === 'publier' && $id) {
        $pdo->prepare("UPDATE activites SET publie = 1 - publie WHERE id = ?")->execute([$id]);
        $succes = "Visibilité modifiée.";
    } else {
        $titre = trim($_POST['titre'] ?? '');
        $lieu = trim($_POST['lieu'] ?? '');
        $debut = DateTime::createFromFormat('Y-m-d\TH:i', trim($_POST['date_debut'] ?? ''));
        $fin = trim($_POST['date_fin'] ?? '') !== '' ? DateTime::createFromFormat('Y-m-d\TH:i', trim($_POST['date_fin'])) : null;
        if ($titre === '' || mb_strlen($titre) > 190) $erreurs[] = "Indiquez le nom de l'activité (190 caractères au maximum).";
        if (!$debut) $erreurs[] = "Indiquez la date et l'heure de début.";
        if ($fin && $debut && $fin <= $debut) $erreurs[] = "La fin doit être après le début.";
        if (mb_strlen($lieu) > 190) $erreurs[] = "Lieu trop long.";
        if (!$erreurs) {
            $pdo->prepare("INSERT INTO activites (titre, lieu, date_debut, date_fin, publie) VALUES (?,?,?,?,1)")
                ->execute([$titre, $lieu, $debut->format('Y-m-d H:i:s'), $fin ? $fin->format('Y-m-d H:i:s') : null]);
            $succes = "Activité ajoutée au planning.";
            $_POST = [];
        }
    }
}
$liste = $pdo->query("SELECT * FROM activites ORDER BY date_debut ASC, id ASC")->fetchAll();

$titrePage = "Activités du camp";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
?>
<section class="section">
    <div class="container">
        <div class="section-titre">
            <span class="eyebrow">Commission scientifique</span>
            <h2>Activités du camp</h2>
            <p>Chaque activité ajoutée ici apparaît sur le <a href="<?= BASE_URL ?>/compte_a_rebours" target="_blank" rel="noopener">compte à rebours en direct</a>, avec le temps restant avant son début.</p>
        </div>
        <?php foreach ($erreurs as $er): ?><div class="alert alert-erreur"><?= e($er) ?></div><?php endforeach; ?>
        <?php if ($succes): ?><div class="alert alert-succes"><?= e($succes) ?></div><?php endif; ?>

        <div class="carte" style="margin-bottom:18px;">
            <h3>Ajouter une activité</h3>
            <form method="post">
                <input type="hidden" name="action" value="ajouter">
                <div class="form-groupe"><label>Activité</label><input type="text" name="titre" maxlength="190" required placeholder="ex. Cours de formation de base"></div>
                <div class="form-groupe"><label>Lieu</label><input type="text" name="lieu" maxlength="190" placeholder="ex. Grande salle, Bâtiment A"></div>
                <div class="form-groupe"><label>Début</label><input type="datetime-local" name="date_debut" required></div>
                <div class="form-groupe"><label>Fin (facultatif)</label><input type="datetime-local" name="date_fin"></div>
                <button class="btn btn-primaire" type="submit">Ajouter au planning</button>
            </form>
        </div>

        <div class="carte">
            <h3>Planning</h3>
            <?php if (!$liste): ?><p>Aucune activité pour le moment.</p><?php endif; ?>
            <?php foreach ($liste as $a): ?>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;padding:10px 0;border-bottom:1px solid #eee;">
                <div style="flex:1;min-width:200px;">
                    <strong><?= e($a['titre']) ?></strong> <?= $a['publie'] ? '<span class="badge badge-succes">Affichée</span>' : '<span class="badge">Masquée</span>' ?><br>
                    <small><?= date('d/m/Y H:i', strtotime($a['date_debut'])) ?><?= $a['date_fin'] ? ' → ' . date('d/m/Y H:i', strtotime($a['date_fin'])) : '' ?><?= $a['lieu'] !== '' ? ' · ' . e($a['lieu']) : '' ?></small>
                </div>
                <form method="post" style="display:inline">
                    <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                    <button class="btn btn-sm btn-outline" name="action" value="publier"><?= $a['publie'] ? 'Masquer' : 'Afficher' ?></button>
                    <?php if (estSuperAdmin()): ?>
                    <button class="btn btn-sm btn-outline" name="action" value="supprimer" onclick="return confirm('Supprimer cette activité ?')">Supprimer</button>
                    <?php endif; ?>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
