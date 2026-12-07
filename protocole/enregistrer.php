<?php
require_once __DIR__ . '/../includes/init.php';
$PARTAGE = !empty($PARTAGE);
if (!$PARTAGE) exigerProtocole();
$urlListe = $PARTAGE ? BASE_URL . '/l/' . $CODE_PARTAGE : BASE_URL . '/protocole/officiels';
$urlForm = $PARTAGE ? $urlListe . '?p=enregistrer' : BASE_URL . '/protocole/enregistrer';
date_default_timezone_set('Africa/Abidjan');
require_once __DIR__ . '/../includes/protocole.php';
protocolePreparer($pdo);
$titrePage = "Commission Protocole - Enregistrer un officiel";
$erreurs = []; $succes = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'ajouter' || ($action === 'modifier' && $id)) {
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
                redirect($urlListe . '?ok=modifie');
            } else {
                $pdo->prepare("INSERT INTO officiels_protocole (nom_prenoms, profession, genre, contact) VALUES (?,?,?,?)")->execute([mb_substr($nom, 0, 190), mb_substr($prof, 0, 190), $genre, $contact]);
                journaliser($pdo, 'Officiel enregistré', $nom);
                $succes = "Officiel enregistré : " . $nom . "."; $_POST = [];
            }
        }
    }
}

$edit = null;
if (isset($_GET['modifier'])) { $se = $pdo->prepare("SELECT * FROM officiels_protocole WHERE id = ?"); $se->execute([(int)$_GET['modifier']]); $edit = $se->fetch(); }
$v = fn($k) => e($_POST[$k] ?? ($edit[$k] ?? ''));
$gSel = $_POST['genre'] ?? ($edit['genre'] ?? '');

require_once __DIR__ . '/../includes/header.php';
if (!$PARTAGE && estAdmin()) require_once __DIR__ . '/../includes/admin_nav.php';
$base = $urlListe;
?>
<section class="section">
    <div class="container" style="max-width:760px;">
        <div class="section-titre"><span class="eyebrow">Commission Protocole</span><h2><?= $edit ? "Modifier l'officiel" : 'Enregistrer un officiel' ?></h2></div>
        <p class="no-print" style="text-align:center;margin-bottom:16px;"><a href="<?= $base ?>" class="btn btn-outline">&larr; Voir la base des officiels</a></p>
        <?php foreach ($erreurs as $err): ?><div class="alert alert-erreur"><?= e($err) ?></div><?php endforeach; ?>
        <?php if ($succes): ?><div class="alert alert-succes"><?= e($succes) ?></div><?php endif; ?>
        <form method="post" class="carte form-pro no-print" style="margin-bottom:20px;" data-no-ajax>
            <input type="hidden" name="action" value="<?= $edit ? 'modifier' : 'ajouter' ?>">
            <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
            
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

    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
