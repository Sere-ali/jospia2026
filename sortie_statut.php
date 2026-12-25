<?php
/**
 * Statut d'une demande de sortie, ouvert depuis le lien enregistré ou le QR code.
 * Accès par jeton secret (pas de mot de passe) : la personne et la Sécurité voient le même état.
 */
require_once __DIR__ . '/includes/init.php';
sortiesAutoRetour($pdo);
date_default_timezone_set('Africa/Abidjan');
sortiesPreparer($pdo);
$titrePage = "Statut de la sortie";

$id = (int)($_GET['id'] ?? 0);
$k = (string)($_GET['k'] ?? '');
$st = $pdo->prepare("SELECT * FROM sorties WHERE id = ?");
$st->execute([$id]);
$sortie = $st->fetch(PDO::FETCH_ASSOC);
$valide = $sortie && $k !== '' && !empty($sortie['jeton']) && hash_equals($sortie['jeton'], $k);

// Pointage automatique au scan par la Sécurité connectée : 1er scan = sortie du camp, 2e scan = retour sur le camp.
$pointage = null;
if ($valide && $sortie['statut'] === 'autorisee' && estSortieSecurite()) {
    $dernierScan = !empty($sortie['sorti_at']) ? strtotime($sortie['sorti_at']) : 0;
    if (empty($sortie['sorti_at'])) {
        $maintenant = date('Y-m-d H:i:s');
        $pdo->prepare("UPDATE sorties SET sorti_at = ? WHERE id = ? AND statut = 'autorisee' AND sorti_at IS NULL")->execute([$maintenant, $sortie['id']]);
        $pointage = 'sortie';
        journaliser($pdo, 'Sortie du camp pointée (QR)', $sortie['nom']);
    } elseif (time() - $dernierScan > 120) {
        $maintenant = date('Y-m-d H:i:s');
        $pdo->prepare("UPDATE sorties SET statut = 'rentre', rentre_at = ? WHERE id = ? AND statut = 'autorisee'")->execute([$maintenant, $sortie['id']]);
        $pointage = 'retour';
        journaliser($pdo, 'Retour sur le camp pointé (QR)', $sortie['nom']);
    } else {
        $pointage = 'deja';
    }
    $st->execute([$id]);
    $sortie = $st->fetch(PDO::FETCH_ASSOC);
}

require_once __DIR__ . '/includes/header.php';
?>
<section class="section">
    <div class="container" style="max-width:640px;">
        <div class="section-titre"><span class="eyebrow">Camp</span><h2>Statut de la sortie</h2></div>
        <?php if (!$valide): ?>
            <div class="alert alert-erreur"><strong>Lien ou QR code non reconnu.</strong> Cette demande n'existe pas ou le lien est incomplet. Vérifiez auprès de la commission Sécurité.</div>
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
                <?php if ($pointage === 'sortie'): ?><div class="alert alert-succes">Sortie du camp pointée à <?= date('H:i') ?>.</div>
                <?php elseif ($pointage === 'retour'): ?><div class="alert alert-succes">Retour sur le camp pointé à <?= date('H:i') ?>.</div>
                <?php elseif ($pointage === 'deja'): ?><div class="alert alert-info">Ce QR code vient d'être pointé. Rescannez dans 2 minutes pour enregistrer le retour.</div><?php endif; ?>
                <?php if (!empty($sortie['sorti_at']) && $sortie['statut'] === 'autorisee'): ?><p style="margin:6px 0;">Sorti du camp le <strong><?= e(dateHeureAffiche($sortie['sorti_at'])) ?></strong></p><?php endif; ?>
                <?php if ($dansLeDelai): ?>
                    <div style="text-align:center;margin:14px 0;"><img src="<?= qrDataUri(urlSite() . '/sortie_statut?id=' . (int)$sortie['id'] . '&k=' . urlencode($sortie['jeton'])) ?>" alt="QR code de sortie" width="240" height="240" style="border:1px solid #e5e5e5;border-radius:10px;background:#fff;padding:6px;"><p class="text-muted" style="margin:8px 0 0;">Présentez ce QR code au poste de Sécurité à la sortie.</p></div>
                    <div class="alert alert-succes"><strong>Sortie autorisée</strong> : vous pouvez quitter le camp, et devez rentrer avant l'heure de retour.</div>
                <?php elseif ($sortie['statut'] === 'rentre'): ?>
                    <div class="alert alert-succes">Retour sur le camp enregistré le <?= e(dateHeureAffiche($sortie['rentre_at'])) ?>.</div>
                <?php elseif (in_array($sortie['statut'], ['attente_mg', 'attente_securite'], true)): ?>
                    <div class="alert alert-info">Demande en cours de traitement. Revenez sur cette page, ou rechargez-la, pour voir la réponse.</div>
                <?php else: ?>
                    <div class="alert alert-erreur"><strong>Sortie non valable</strong> : autorisation non accordée, annulée, ou heure de retour dépassée.</div>
                <?php endif; ?>
            </div>
            <p class="text-muted" style="margin-top:12px;font-size:.9rem;">Conservez ce lien : c'est votre page de suivi.</p>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
