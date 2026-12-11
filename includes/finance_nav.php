<?php
$pageFin = basename($_SERVER['PHP_SELF']);
require_once __DIR__ . '/finance_compta.php';
$voirMontantsNav = peutVoirMontants($pdo);
?>
<div class="container non-imprimable" style="margin-top:18px;">
    <div class="carte" style="padding:12px 18px;display:flex;gap:8px;flex-wrap:wrap;">
        <span class="btn btn-sm btn-or" style="cursor:default;">Commission finance</span>
        <?php if ($voirMontantsNav): ?>
        <a href="<?= BASE_URL ?>/finance/tresorerie" class="btn btn-sm <?= in_array($pageFin, ['tresorerie.php','saisie.php'], true)?'btn-primaire':'btn-outline' ?>">Trésorerie</a>
        <a href="<?= BASE_URL ?>/finance/rapport" class="btn btn-sm <?= $pageFin==='rapport.php'?'btn-primaire':'btn-outline' ?>">Rapport financier</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/finance/paiements" class="btn btn-sm <?= $pageFin==='paiements.php'?'btn-primaire':'btn-outline' ?>">Paiements à valider</a>
        <a href="<?= BASE_URL ?>/finance/scanner" class="btn btn-sm <?= $pageFin==='scanner.php'?'btn-primaire':'btn-outline' ?>">Scanner un reçu (QR)</a>
        <a href="<?= BASE_URL ?>/admin/tickets" class="btn btn-sm <?= $pageFin==='tickets.php'?'btn-primaire':'btn-outline' ?>">Tickets</a>
        <?php if (estAdmin()): ?><a href="<?= BASE_URL ?>/admin/dashboard" class="btn btn-sm btn-outline">← Tableau de bord</a><?php endif; ?>
    </div>
</div>
