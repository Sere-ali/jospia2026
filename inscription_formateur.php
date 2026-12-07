<?php
$titrePage = "Inscription - Formateur";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/formateurs.php';
formateursPreparer($pdo);

$erreurs = []; $succes = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $_POST['nom'] ?? '')), 'UTF-8');
    $prenoms = trim(preg_replace('/\s+/u', ' ', $_POST['prenoms'] ?? ''));
    $contact = numeroLocal($_POST['contact'] ?? '');
    $fonction = in_array($_POST['fonction'] ?? '', ['Formateur', 'Imam'], true) ? $_POST['fonction'] : '';
    if ($fonction === '') $erreurs[] = "Choisissez votre fonction : Formateur ou Imam.";
    if (mb_strlen($nom) < 2) $erreurs[] = "Indiquez votre nom.";
    if (mb_strlen($prenoms) < 2) $erreurs[] = "Indiquez vos prénoms.";
    if (!preg_match('/^[0-9]{8,15}$/', $contact)) $erreurs[] = "Indiquez un contact valide (chiffres uniquement, ex : 0700000000).";
    if (!$erreurs) {
        $st = $pdo->prepare("SELECT id FROM formateurs WHERE contact = ?");
        $st->execute([$contact]);
        if ($st->fetchColumn()) {
            $erreurs[] = "Ce contact est déjà enregistré : vous êtes déjà inscrit comme formateur.";
        } else {
            $pdo->prepare("INSERT INTO formateurs (nom, prenoms, fonction, contact) VALUES (?,?,?,?)")->execute([mb_substr($nom, 0, 120), mb_substr($prenoms, 0, 190), $fonction, $contact]);
            $succes = "Merci " . $prenoms . " ! Votre inscription comme " . mb_strtolower($fonction, 'UTF-8') . " est bien enregistrée. Votre badge et votre diplôme seront préparés par la commission scientifique.";
            $_POST = [];
        }
    }
}
?>
<section class="section form-page">
    <div class="container" style="max-width:640px;">
        <div class="section-titre form-titre" style="text-align:center;">
            <span class="eyebrow">Formateurs</span>
            <h2>Inscription - Formateur</h2>
            <p class="form-intro">Renseignez votre nom, vos prénoms, votre contact votre fonction (formateur ou imam) et votre contact pour recevoir votre badge et votre diplôme.</p>
        </div>
        <?php foreach ($erreurs as $err): ?><div class="alert alert-erreur"><?= e($err) ?></div><?php endforeach; ?>
        <?php if ($succes): ?><div class="alert alert-succes"><?= e($succes) ?></div><?php endif; ?>
        <?php if (!$succes): ?>
        <form method="post" class="form-pro" novalidate>
            <fieldset>
                <legend data-ico="">Mes informations</legend>
                <div class="form-group"><label>Nom <span class="req">*</span></label>
                    <input type="text" name="nom" required maxlength="120" autocomplete="family-name" value="<?= e($_POST['nom'] ?? '') ?>"></div>
                <div class="form-group"><label>Prénoms <span class="req">*</span></label>
                    <input type="text" name="prenoms" required maxlength="190" autocomplete="given-name" value="<?= e($_POST['prenoms'] ?? '') ?>"></div>
                <div class="form-group"><label>Fonction <span class="req">*</span></label>
                    <select name="fonction" required>
                        <option value="">Choisir...</option>
                        <option value="Formateur" <?= ($_POST['fonction'] ?? '') === 'Formateur' ? 'selected' : '' ?>>Formateur</option>
                        <option value="Imam" <?= ($_POST['fonction'] ?? '') === 'Imam' ? 'selected' : '' ?>>Imam</option>
                    </select></div>
                <div class="form-group"><label>Contact (téléphone) <span class="req">*</span></label>
                    <input type="tel" name="contact" inputmode="numeric" required maxlength="15" placeholder="Ex : 0700000000" autocomplete="tel" value="<?= e($_POST['contact'] ?? '') ?>"></div>
            </fieldset>
            <button type="submit" class="btn btn-primaire btn-block btn-envoi"><span>Enregistrer mon inscription</span><i aria-hidden="true">→</i></button>
        </form>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
