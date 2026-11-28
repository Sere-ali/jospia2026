<?php
$titrePage = "Liste de présence — Lancement officiel des JOSPIA 2026";
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/presence_lancement.php';
presencePreparer($pdo);
if (isset($_GET['compteur'])) { // compteur public (aucune donnée personnelle) utilisé par la présentation du site
    $c = $pdo->query("SELECT COUNT(*) t, SUM(genre='Homme') h, SUM(genre='Femme') f FROM presence_lancement")->fetch();
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode(['total' => (int)$c['t'], 'hommes' => (int)$c['h'], 'femmes' => (int)$c['f']]);
    exit;
}
require_once __DIR__ . '/includes/header.php';
$erreurs = []; $succes = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (trim((string)($_POST['site'] ?? '')) !== '') { http_response_code(400); exit; } // anti-robot
    $nom = trim(preg_replace('/\s+/u', ' ', $_POST['nom_prenoms'] ?? ''));
    $genre = in_array($_POST['genre'] ?? '', ['Homme', 'Femme'], true) ? $_POST['genre'] : '';
    $profession = trim(preg_replace('/\s+/u', ' ', $_POST['profession'] ?? ''));
    $contact = presenceContact($_POST['contact'] ?? '');
    if (mb_strlen($nom) < 3) $erreurs[] = "Indiquez votre nom et vos prénoms.";
    if ($genre === '') $erreurs[] = "Indiquez si vous êtes un homme ou une femme.";
    if ($profession === '') $erreurs[] = "Indiquez votre profession.";
    if (strlen(ltrim($contact, '+')) < 8) $erreurs[] = "Indiquez un numéro de contact valide.";
    if (!$erreurs) {
        $st = $pdo->prepare("SELECT id FROM presence_lancement WHERE contact = ?");
        $st->execute([$contact]);
        $deja = (bool)$st->fetchColumn();
        $pdo->prepare("INSERT INTO presence_lancement (nom_prenoms, genre, profession, contact) VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE nom_prenoms = VALUES(nom_prenoms), genre = VALUES(genre), profession = VALUES(profession)")
            ->execute([mb_substr($nom, 0, 190), $genre, mb_substr($profession, 0, 190), $contact]);
        $succes = $deja ? "Vous étiez déjà enregistré(e) : vos informations ont été mises à jour. Merci et bonne cérémonie !"
                        : "Merci " . $nom . ", votre présence est enregistrée. Bienvenue à la cérémonie de lancement officiel des JOSPIA 2026 !";
    }
}
?>
<section class="section form-page">
    <div class="container form-wrap" style="max-width:620px;">
        <div class="section-titre form-titre">
            <span class="eyebrow">Lancement officiel des JOSPIA 2026</span>
            <h2>Liste de présence</h2>
            <p class="form-intro">Bienvenue ! Enregistrez votre présence à la cérémonie en remplissant ces quelques champs.</p>
        </div>
        <?php if ($succes): ?>
            <div class="alert alert-succes" style="font-size:1.05rem;"><?= e($succes) ?></div>
            <a href="<?= BASE_URL ?>/presence_lancement" class="btn btn-outline">Enregistrer une autre personne</a>
        <?php else: ?>
            <?php foreach ($erreurs as $err): ?><div class="alert alert-erreur"><?= e($err) ?></div><?php endforeach; ?>
            <form method="post" novalidate class="form-pro" data-no-ajax>
                <input type="text" name="site" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;height:0;width:0;opacity:0" aria-hidden="true">
                <fieldset>
                    <legend>Mes informations</legend>
                    <div class="form-group"><label for="nom_prenoms">Nom et prénom(s) <span class="req">*</span></label>
                        <input type="text" name="nom_prenoms" id="nom_prenoms" required autocomplete="name" value="<?= e($_POST['nom_prenoms'] ?? '') ?>"></div>
                    <div class="form-group"><label>Genre <span class="req">*</span></label>
                        <div style="display:flex;gap:12px;flex-wrap:wrap;">
                        <?php foreach (['Homme', 'Femme'] as $g): ?>
                            <label style="flex:1;min-width:130px;display:flex;align-items:center;gap:8px;padding:12px 14px;border:1.5px solid #cfd8d2;border-radius:10px;cursor:pointer;font-weight:600;">
                                <input type="radio" name="genre" value="<?= $g ?>" required <?= (($_POST['genre'] ?? '') === $g) ? 'checked' : '' ?>> <?= $g ?></label>
                        <?php endforeach; ?>
                        </div></div>
                    <div class="form-group"><label for="profession">Profession <span class="req">*</span></label>
                        <input type="text" name="profession" id="profession" required value="<?= e($_POST['profession'] ?? '') ?>"></div>
                    <div class="form-group"><label for="contact">Contact <span class="req">*</span></label>
                        <input type="tel" name="contact" id="contact" required inputmode="tel" autocomplete="tel" value="<?= e($_POST['contact'] ?? '') ?>"></div>
                </fieldset>
                <button type="submit" class="btn btn-primaire btn-block btn-envoi"><span>Enregistrer ma présence</span><i aria-hidden="true">→</i></button>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
