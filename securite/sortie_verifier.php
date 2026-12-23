<?php
/**
 * Vérification d'une autorisation de sortie scannée (QR code).
 * Réservée aux comptes connectés (sécurité, administration, MG / MGA).
 */
require_once __DIR__ . '/../includes/init.php';
exigerConnexion();
date_default_timezone_set('Africa/Abidjan');
sortiesPreparer($pdo);
$titrePage = "Vérification de sortie";

$id = (int)($_GET['id'] ?? 0);
$k = (string)($_GET['k'] ?? '');
$st = $pdo->prepare("SELECT * FROM sorties WHERE id = ?");
$st->execute([$id]);
$sortie = $st->fetch(PDO::FETCH_ASSOC);
$valide = $sortie && $k !== '' && !empty($sortie['jeton']) && hash_equals($sortie['jeton'], $k);

require_once __DIR__ . '/../includes/header.php';
if (estAdmin()) require_once __DIR__ . '/../includes/admin_nav.php';
?>
<section class="section">
    <div class="container" style="max-width:640px;">
        <div class="section-titre"><span class="eyebrow">Sécurité</span><h2>Vérification de sortie</h2></div>
        <?php if (!$valide): ?>
            <div class="alert alert-erreur"><strong>QR code non reconnu.</strong> Cette autorisation n'existe pas ou n'est plus valable. Vérifiez auprès de la commission Sécurité.</div>
        <?php else:
            [$lib, $cls] = libelleStatutSortie($sortie['statut']);
            $dansLeDelai = $sortie['statut'] === 'autorisee' && strtotime($sortie['heure_retour']) >= time();
        ?>
            <div class="carte" style="border-top:6px solid <?= $dansLeDelai ? '#1E7A3D' : '#c81e1e' ?>;">
                <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center;">
                    <strong style="font-size:1.15rem;"><?= e($sortie['nom']) ?></strong>
                    <span class="pill <?= $cls ?>"><?= e($lib) ?></span>
                </div>
                <p style="margin:10px 0;"><?= e($sortie['groupe']) ?></p>
                <p style="margin:6px 0;">Motif : <strong><?= e($sortie['motif']) ?></strong></p>
                <p style="margin:6px 0;">Sortie : <strong><?= e(dateHeureAffiche($sortie['heure_sortie'])) ?></strong> · Retour prévu : <strong><?= e(dateHeureAffiche($sortie['heure_retour'])) ?></strong></p>
                <?php if ($dansLeDelai): ?>
                    <div class="alert alert-succes" style="margin-top:12px;"><strong>Sortie autorisée</strong> : la personne peut quitter le camp, et doit rentrer avant l'heure de retour.</div>
                <?php elseif ($sortie['statut'] === 'rentre'): ?>
                    <div class="alert alert-succes" style="margin-top:12px;">Cette personne est déjà rentrée sur le camp (<?= e(dateHeureAffiche($sortie['rentre_at'])) ?>).</div>
                <?php else: ?>
                    <div class="alert alert-erreur" style="margin-top:12px;"><strong>Sortie non valable</strong> : autorisation non accordée ou heure de retour dépassée.</div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
