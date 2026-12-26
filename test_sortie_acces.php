<?php
/**
 * Accès au test de sortie par QR code (un QR par niveau).
 * Le séminariste saisit son matricule et son nom ; il doit correspondre à sa fiche
 * et au niveau du QR scanné. Aucun mot de passe n'est demandé.
 */
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/test_sortie.php';
testSortiePreparer($pdo);

function normaliserNomSortie($s) {
    $s = strtr(mb_strtoupper(trim((string)$s), 'UTF-8'), ['É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'À' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Î' => 'I', 'Ï' => 'I', 'Ô' => 'O', 'Ö' => 'O', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ç' => 'C', 'Ī' => 'I', 'Ā' => 'A']);
    return preg_replace('/[^A-Z]+/', ' ', $s);
}

$niveauQr = testSortieNiveauDuSeminariste($_GET['niveau'] ?? '');
$erreur = null;

if (!testSortieOuvert($pdo)) {
    $bloque = "Le test de sortie n'est pas encore ouvert. Revenez au moment indiqué par la commission scientifique.";
} elseif ($niveauQr === null) {
    $bloque = "Ce QR code n'est pas valide. Adressez-vous à la commission scientifique.";
}

if (!isset($bloque) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $tentatives = $_SESSION['sortie_essais'] ?? 0;
    if ($tentatives >= 10) {
        $erreur = "Trop de tentatives. Adressez-vous à la commission scientifique.";
    } else {
        $matricule = strtoupper(trim($_POST['matricule'] ?? ''));
        $nom = normaliserNomSortie($_POST['nom'] ?? '');
        $st = $pdo->prepare("SELECT id, nom_prenoms, niveau_affecte FROM seminaristes WHERE UPPER(TRIM(matricule)) = ? LIMIT 1");
        $st->execute([$matricule]);
        $sem = $st->fetch();
        $ok = $sem && $nom !== '' && normaliserNomSortie($sem['nom_prenoms']) === $nom
            && testSortieNiveauDuSeminariste($sem['niveau_affecte']) === $niveauQr;
        if ($ok) {
            $_SESSION['sortie_sem'] = (int)$sem['id'];
            $_SESSION['sortie_essais'] = 0;
            redirect('/test_sortie');
        }
        $_SESSION['sortie_essais'] = $tentatives + 1;
        $erreur = "Informations incorrectes. Vérifiez votre matricule et vos nom et prénom(s) tels qu'ils figurent sur votre fiche, ou adressez-vous à la commission scientifique.";
    }
}

$titrePage = "Test de sortie";
require_once __DIR__ . '/includes/header.php';
?>
<section class="section">
    <div class="container form-wrap" style="max-width:520px;">
        <div class="section-titre">
            <span class="eyebrow">Test de sortie<?= $niveauQr ? ' · ' . e($niveauQr) : '' ?></span>
            <h2>Accéder à mon test</h2>
        </div>

        <?php if (isset($bloque)): ?>
            <div class="carte"><p><?= e($bloque) ?></p></div>
        <?php else: ?>
            <?php if ($erreur): ?><div class="alert alert-erreur"><?= e($erreur) ?></div><?php endif; ?>
            <div class="carte">
                <p style="margin-top:0;">Saisissez votre matricule et vos nom et prénom(s) tels qu'ils figurent sur votre fiche. Aucun mot de passe n'est demandé.</p>
                <form method="post" action="">
                    <input type="hidden" name="_csrf" value="<?= e(csrfJeton()) ?>">
                    <div class="champ">
                        <label for="matricule">Matricule</label>
                        <input type="text" id="matricule" name="matricule" required autocomplete="off" placeholder="JOS-000">
                    </div>
                    <div class="champ">
                        <label for="nom">Nom et prénom(s)</label>
                        <input type="text" id="nom" name="nom" required autocomplete="off">
                    </div>
                    <button type="submit" class="btn btn-or btn-block">Continuer</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
