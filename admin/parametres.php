<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['superadmin']);

$erreurs = [];
$defs = [
    'frais_participation' => ['Frais de participation (FCFA)', 'number', (string)FRAIS_PARTICIPATION],
    'age_pepiniere'       => ['Âge maximum du dortoir Pépinière (ans)', 'number', (string)AGE_PEPINIERE_SEUIL],
    'duree_test_minutes'  => ["Durée du test d'entrée (minutes)", 'number', (string)DUREE_TEST_MINUTES],
    'coef_test_entree'    => ["Coefficient du test d'entrée (bulletin)", 'number', '1'],
    'sorties_max_dehors'  => ["Nombre maximum de personnes dehors (sorties)", 'number', '50'],
];
$bascules = [
    'inscriptions_seminaristes' => ['Inscriptions des séminaristes ouvertes', '1'],
    'inscriptions_commission'   => ['Inscriptions des membres de commission ouvertes', '1'],
    'publier_badge_diplome_seminaristes' => ['Badge et diplôme visibles dans l\'espace des séminaristes', '0'],
];
// Arrivée sur le camp (page « Vérifier un séminariste ») : message au parent / tuteur.
require_once __DIR__ . '/../includes/arrivee.php';
$basculesArrivee = [
    'sms_arrivee_auto' => ['Envoyer automatiquement un SMS au parent quand le séminariste est marqué présent', '1'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = [];
    foreach ($defs as $cle => [$lib, $type, $def]) { $v[$cle] = trim($_POST[$cle] ?? ''); }
    if (!ctype_digit($v['frais_participation']) || (int)$v['frais_participation'] < 100) $erreurs[] = "Frais de participation invalides.";
    if (!ctype_digit($v['age_pepiniere']) || (int)$v['age_pepiniere'] > 18) $erreurs[] = "Âge Pépinière invalide (0 à 18).";
    if (mb_strlen(trim((string)($_POST['message_arrivee'] ?? ''))) > 459) $erreurs[] = "Message d'arrivée trop long (459 caractères au maximum, soit 3 SMS).";
    if (!ctype_digit($v['duree_test_minutes']) || (int)$v['duree_test_minutes'] < 1 || (int)$v['duree_test_minutes'] > 240) $erreurs[] = "Durée du test invalide (1 à 240 minutes).";
    if (!$erreurs) {
        foreach ($bascules + $basculesArrivee as $cle => $b) { $v[$cle] = isset($_POST[$cle]) ? '1' : '0'; }
        $msg = trim((string)($_POST['message_arrivee'] ?? ''));
        $v['message_arrivee'] = $msg === MESSAGE_ARRIVEE_DEFAUT ? '' : $msg;
        $pdo->exec("CREATE TABLE IF NOT EXISTS parametres (cle VARCHAR(50) PRIMARY KEY, valeur TEXT NOT NULL) ENGINE=InnoDB");
        try { $pdo->exec("ALTER TABLE parametres MODIFY valeur TEXT NOT NULL"); } catch (Throwable $e) { /* déjà TEXT */ }
        $st = $pdo->prepare("INSERT INTO parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)");
        foreach ($v as $cle => $val) { $st->execute([$cle, $val]); }
        $_SESSION['flash_succes'] = "Paramètres enregistrés.";
        redirect('/admin/parametres');
    }
}

$titrePage = "Paramètres du site";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
?>
<section class="section">
    <div class="container" style="max-width:760px;">
        <div class="section-titre"><span class="eyebrow">Super administrateur</span><h2>Paramètres du site</h2></div>
        <?php if (!empty($_SESSION['flash_succes'])): ?><div class="alert alert-succes"><?= e($_SESSION['flash_succes']) ?></div><?php unset($_SESSION['flash_succes']); endif; ?>
        <?php foreach ($erreurs as $er): ?><div class="alert alert-erreur"><?= e($er) ?></div><?php endforeach; ?>
        <form method="post" class="carte">
            <?php foreach ($defs as $cle => [$lib, $type, $def]): ?>
                <div class="form-group">
                    <label><?= e($lib) ?></label>
                    <input type="<?= $type === 'number' ? 'number' : 'text' ?>" name="<?= $cle ?>" value="<?= e($_POST[$cle] ?? $def) ?>" <?= $type === 'number' ? 'min="0"' : '' ?> required>
                </div>
            <?php endforeach; ?>
            <h3 style="margin-top:20px;">Inscriptions</h3>
            <?php foreach ($bascules as $cle => [$lib, $def]): ?>
                <label class="option-item" style="display:block;margin-bottom:8px;"><input type="checkbox" name="<?= $cle ?>" value="1" <?= ($_SERVER['REQUEST_METHOD'] === 'POST' ? isset($_POST[$cle]) : parametre($cle, $def) === '1') ? 'checked' : '' ?>> <?= e($lib) ?></label>
            <?php endforeach; ?>
            <h3 style="margin-top:20px;">Arrivée sur le camp</h3>
            <?php foreach ($basculesArrivee as $cle => [$lib, $def]): ?>
                <label class="option-item" style="display:block;margin-bottom:8px;"><input type="checkbox" name="<?= $cle ?>" value="1" <?= ($_SERVER['REQUEST_METHOD'] === 'POST' ? isset($_POST[$cle]) : parametre($cle, $def) === '1') ? 'checked' : '' ?>> <?= e($lib) ?></label>
            <?php endforeach; ?>
            <p class="help-text"><?= smsAutoConfigure() ? "L'envoi automatique de SMS (" . smsServiceConfigure() . ") est configuré sur le serveur." : "L'envoi automatique de SMS n'est pas encore configuré sur le serveur : en attendant, la page de vérification propose d'envoyer le message par WhatsApp ou SMS depuis le téléphone." ?></p>
            <div class="form-group">
                <label>Message envoyé au parent</label>
                <textarea name="message_arrivee" rows="4" style="width:100%;"><?= e($_POST['message_arrivee'] ?? (trim((string)parametre('message_arrivee', '')) ?: MESSAGE_ARRIVEE_DEFAUT)) ?></textarea>
                <p class="help-text">Champs remplacés automatiquement : {parent}, {seminariste}, {evenement}, {date}, {heure}, {dortoir}.</p>
            </div>
            <h3 style="margin-top:20px;">Commissions</h3>
            <p class="help-text">Renommer une commission, ajouter un nom complet (affiché sur les badges et certificats) ou créer une commission.</p>
            <a href="<?= BASE_URL ?>/admin/commissions_noms" class="btn btn-or btn-sm">Modifier le nom des commissions</a>
            <button type="submit" class="btn btn-primaire" style="margin-top:14px;">Enregistrer les paramètres</button>
        </form>
        <p style="color:var(--texte-doux);margin-top:12px;">Les changements s'appliquent immédiatement à tout le site (page de paiement, inscriptions, test d'entrée...).</p>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
