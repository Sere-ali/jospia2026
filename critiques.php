<?php
// Critiques : le formulaire est sur cette page. L'auteur est pris automatiquement dans le compte connecté
// (séminariste ou membre de commission). Sans connexion, on passe par la page de connexion.
require_once __DIR__ . '/includes/init.php';
exigerConnexion();
critiquesPreparer($pdo);
$u = utilisateurCourant();
$commissions = listeCommissions();

// Identité de l'auteur, lue depuis le compte connecté
$seminaristeId = null; $membreId = null; $peutEcrire = false;
if ($u['role'] === 'membre' && !empty($u['membre_id'])) {
    $membreId = (int)$u['membre_id'];
    $peutEcrire = true;
} elseif ($u['role'] === 'seminariste' && !empty($u['seminariste_id'])) {
    $seminaristeId = (int)$u['seminariste_id'];
    $peutEcrire = true;
}

$erreurCritique = null;
$envoye = isset($_GET['envoye']);
$com = (string)($_POST['commission'] ?? '');
$txt = trim((string)($_POST['contenu'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['envoyer_critique']) && $peutEcrire) {
    if (!in_array($com, $commissions, true)) $erreurCritique = "Choisissez une commission.";
    elseif (mb_strlen($txt) < 10) $erreurCritique = "Votre critique est trop courte (10 caractères minimum).";
    elseif (mb_strlen($txt) > 3000) $erreurCritique = "Votre critique est trop longue (3000 caractères maximum).";
    else {
        try {
            $pdo->prepare("INSERT INTO critiques (seminariste_id, membre_id, commission, contenu) VALUES (?,?,?,?)")
                ->execute([$seminaristeId, $membreId, $com, $txt]);
            redirect('/critiques?envoye=1#critiques');
        } catch (Throwable $e) {
            error_log('Critique non enregistrée : ' . $e->getMessage());
            $erreurCritique = "L'envoi n'a pas abouti. Merci de réessayer dans quelques instants.";
        }
    }
}

$titrePage = "Donner une critique";
require_once __DIR__ . '/includes/header.php';
?>
<section class="section">
    <div class="container" style="max-width:640px;">
        <div class="section-titre" style="text-align:left;">
            <span class="eyebrow">Votre avis compte</span>
            <h2>Donner une critique</h2>
            <p style="color:var(--texte-doux);">Votre nom est enregistré automatiquement à partir de votre compte. Il n'est visible que du super administrateur.</p>
        </div>

        <?php if ($envoye): ?><div class="alert alert-succes">Merci ! Votre critique a bien été envoyée.</div><?php endif; ?>
        <?php if ($erreurCritique): ?><div class="alert alert-erreur"><?= e($erreurCritique) ?></div><?php endif; ?>

        <?php if (!$peutEcrire): ?>
            <div class="alert alert-erreur">Les critiques sont réservées aux séminaristes et aux membres de commission.</div>
        <?php else: ?>
        <form method="post" class="carte form-pro">
            <input type="hidden" name="envoyer_critique" value="1">
            <div class="form-group">
                <label>Commission concernée <span class="req">*</span></label>
                <select name="commission" required>
                    <option value="">- Choisir une commission -</option>
                    <?php foreach ($commissions as $c): ?>
                        <option value="<?= e($c) ?>" <?= $com === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Votre critique <span class="req">*</span></label>
                <textarea name="contenu" rows="6" maxlength="3000" required placeholder="Écrivez votre avis ici…"><?= e($txt) ?></textarea>
            </div>
            <button type="submit" class="btn btn-primaire">Envoyer ma critique</button>
        </form>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
