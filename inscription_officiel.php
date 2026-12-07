<?php
$titrePage = "Enregistrement - Officiel";
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/protocole.php';
protocolePreparer($pdo);

$erreurs = []; $succes = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = trim(preg_replace('/\s+/u', ' ', $_POST['nom_prenoms'] ?? ''));
    $prof = trim(preg_replace('/\s+/u', ' ', $_POST['profession'] ?? ''));
    $genre = in_array($_POST['genre'] ?? '', ['Homme', 'Femme'], true) ? $_POST['genre'] : '';
    $contact = numeroLocal($_POST['contact'] ?? '');
    if (mb_strlen($nom) < 3) $erreurs[] = "Indiquez le nom et les prénoms.";
    if ($prof === '') $erreurs[] = "Indiquez la profession.";
    if ($genre === '') $erreurs[] = "Choisissez le genre : Homme ou Femme.";
    if (!preg_match('/^[0-9]{8,15}$/', $contact)) $erreurs[] = "Indiquez un contact valide (chiffres uniquement, ex : 0700000000).";
    if (!$erreurs) {
        $st = $pdo->prepare("SELECT id FROM officiels_protocole WHERE contact = ?");
        $st->execute([$contact]);
        if ($st->fetchColumn()) {
            $erreurs[] = "Ce contact est déjà enregistré : cet officiel figure déjà dans la liste.";
        } else {
            $pdo->prepare("INSERT INTO officiels_protocole (nom_prenoms, profession, genre, contact) VALUES (?,?,?,?)")->execute([mb_substr($nom, 0, 190), mb_substr($prof, 0, 190), $genre, $contact]);
            $succes = "Officiel enregistré : " . $nom . ". Vous pouvez en enregistrer un autre.";
            $_POST = [];
        }
    }
}
?>
<section class="section form-page">
    <div class="container" style="max-width:640px;">
        <div class="section-titre form-titre" style="text-align:center;">
            <span class="eyebrow">Commission Protocole</span>
            <h2>Enregistrement d'un officiel</h2>
            <p class="form-intro">Renseignez le nom et prénom(s), la profession, le genre et le contact de l'officiel présent au séminaire.</p>
        </div>
        <?php foreach ($erreurs as $err): ?><div class="alert alert-erreur"><?= e($err) ?></div><?php endforeach; ?>
        <?php if ($succes): ?><div class="alert alert-succes"><?= e($succes) ?></div><?php endif; ?>
        <form method="post" class="form-pro" novalidate>
            <fieldset>
                <legend data-ico="">Informations de l'officiel</legend>
                <div class="form-group"><label>Nom et prénom(s) <span class="req">*</span></label>
                    <input type="text" name="nom_prenoms" required maxlength="190" value="<?= e($_POST['nom_prenoms'] ?? '') ?>"></div>
                <div class="form-group"><label>Profession <span class="req">*</span></label>
                    <input type="text" name="profession" required maxlength="190" value="<?= e($_POST['profession'] ?? '') ?>"></div>
                <div class="form-group"><label>Genre <span class="req">*</span></label>
                    <div style="display:flex;gap:12px;flex-wrap:wrap;">
                        <?php foreach (['Homme', 'Femme'] as $g): ?>
                        <label style="flex:1;min-width:120px;display:flex;align-items:center;gap:8px;padding:12px 14px;border:1.5px solid #cfd8d2;border-radius:10px;cursor:pointer;font-weight:600;">
                            <input type="radio" name="genre" value="<?= $g ?>" required <?= ($_POST['genre'] ?? '') === $g ? 'checked' : '' ?>> <?= $g ?></label>
                        <?php endforeach; ?>
                    </div></div>
                <div class="form-group"><label>Contact (téléphone) <span class="req">*</span></label>
                    <input type="tel" name="contact" inputmode="numeric" required maxlength="15" placeholder="Ex : 0700000000" value="<?= e($_POST['contact'] ?? '') ?>"></div>
            </fieldset>
            <button type="submit" class="btn btn-primaire btn-block btn-envoi"><span>Enregistrer l'officiel</span><i aria-hidden="true">→</i></button>
        </form>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
