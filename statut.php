<?php
$titrePage = "Suivre mon paiement";
require_once __DIR__ . '/includes/header.php';

$resultat = null;
$erreur = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $matricule = strtoupper(trim($_POST['matricule'] ?? ''));
    $contact = numeroLocal($_POST['contact'] ?? '');
    $cleEssais = 'statut:' . $matricule;
    tentativesPreparer($pdo);
    if (tentativeBloquee($pdo, $cleEssais)) {
        $erreur = "Trop de tentatives échouées. Réessayez dans 15 minutes.";
    } else {
        $st = $pdo->prepare("SELECT s.id, s.nom_prenoms, s.matricule FROM seminaristes s WHERE s.matricule = ? AND s.contact = ? LIMIT 1");
        $st->execute([$matricule, $contact]);
        $sem = $st->fetch();
        if (!$sem) {
            tentativeEchec($pdo, $cleEssais);
            $erreur = "Aucune inscription trouvée avec ce matricule et ce numéro.";
        } else {
            tentativesEffacer($pdo, $cleEssais);
            $stP = $pdo->prepare("SELECT statut FROM paiements WHERE seminariste_id = ? ORDER BY id DESC LIMIT 1");
            $stP->execute([$sem['id']]);
            $p = $stP->fetch();
            // Aucun identifiant ni mot de passe affiché ici : ils sont remis à part, par l'administration
            $resultat = ['nom' => $sem['nom_prenoms'], 'statut' => $p['statut'] ?? 'aucun'];
        }
    }
}
?>
<section class="section form-page">
    <div class="container form-wrap">
        <div class="section-titre">
            <span class="eyebrow">Séminariste</span>
            <h2>Suivre mon paiement</h2>
        </div>

        <?php if ($erreur): ?><div class="alert alert-erreur"><?= e($erreur) ?></div><?php endif; ?>

        <?php if ($resultat): ?>
            <div class="carte" style="margin-bottom:24px;">
                <h3><?= e($resultat['nom']) ?></h3>
                <?php if ($resultat['statut'] === 'validé'): ?>
                    <div class="alert alert-succes">Paiement validé.</div>
                    <p>Connectez-vous avec votre identifiant (votre numéro) et votre mot de passe. Si vous ne le connaissez plus, adressez-vous à l'administration.</p>
                    <a href="<?= BASE_URL ?>/login" class="btn btn-primaire">Me connecter et voir mon reçu</a>
                <?php elseif ($resultat['statut'] === 'en attente'): ?>
                    <div class="alert alert-info" style="background:#fff8e1;border:1px solid #ffe08a;padding:12px;border-radius:8px;">Paiement en attente de validation par la commission Finance. Revenez un peu plus tard.</div>
                <?php elseif ($resultat['statut'] === 'rejeté'): ?>
                    <div class="alert alert-erreur">Paiement rejeté. Reconnectez-vous pour refaire le paiement.</div>
                <?php else: ?>
                    <div class="alert alert-erreur">Aucun paiement enregistré. Vos identifiants seront disponibles après paiement et validation.</div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <form method="post" class="carte form-pro">
            <div class="form-group">
                <label>Matricule</label>
                <input type="text" name="matricule" placeholder="Ex : JOS-002" required value="<?= e($_POST['matricule'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Numéro de téléphone utilisé à l'inscription</label>
                <input type="tel" name="contact" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" required value="<?= e($_POST['contact'] ?? '') ?>">
            </div>
            <button class="btn btn-primaire btn-block btn-envoi"><span>Vérifier</span><i aria-hidden="true">→</i></button>
        </form>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
