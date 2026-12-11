<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['finance', 'admin', 'superadmin']);
require_once __DIR__ . '/../includes/finance_compta.php';
if (!peutVoirMontants($pdo)) { refuserMontants(); }
date_default_timezone_set('Africa/Abidjan');
financeComptaPreparer($pdo);

// ---------- Export CSV (Excel français : séparateur « ; », UTF-8 avec BOM) ----------
if (($_GET['export'] ?? '') === 'csv') {
    $donnees = in_array($_GET['donnees'] ?? '', ['recettes', 'depenses'], true) ? $_GET['donnees'] : 'recettes';
    $nomFichier = 'JOSPIA_' . ($donnees === 'recettes' ? 'Recettes' : 'Depenses') . '_' . date('Ymd_Hi') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nomFichier . '"');
    $sortie = fopen('php://output', 'w');
    fwrite($sortie, "\xEF\xBB\xBF");
    $cel = fn($v) => $v === null ? '' : (string)$v;
    if ($donnees === 'recettes') {
        fputcsv($sortie, ['N°', 'Date', 'Source', 'Donateur / libellé', 'N° reçu', 'Mode', 'Montant (FCFA)', 'Observations', 'Statut', 'Motif annulation', 'Saisi par', 'Date de saisie', 'Modifiée par', 'Annulée par', 'Date annulation'], ';');
        foreach ($pdo->query("SELECT * FROM fin_recettes ORDER BY date_operation, id") as $r) {
            fputcsv($sortie, [$r['id'], date('d/m/Y', strtotime($r['date_operation'])), $r['source'], $r['libelle'], $r['numero_piece'], $r['mode'], $r['montant'], $r['observations'], $r['statut'] === 'annule' ? 'Annulée' : 'Valide', $cel($r['motif_annulation']), $r['saisi_nom'], $r['created_at'], $cel($r['modifie_nom']), $cel($r['annule_nom']), $cel($r['annule_at'])], ';');
        }
    } else {
        fputcsv($sortie, ['N°', 'Date', 'Commission', 'Désignation', 'Bénéficiaire / fournisseur', 'N° pièce', 'Mode', 'Montant (FCFA)', 'Observations', 'Statut', 'Motif annulation', 'Saisi par', 'Date de saisie', 'Modifiée par', 'Annulée par', 'Date annulation'], ';');
        foreach ($pdo->query("SELECT * FROM fin_depenses ORDER BY date_operation, id") as $r) {
            fputcsv($sortie, [$r['id'], date('d/m/Y', strtotime($r['date_operation'])), $r['commission'], $r['designation'], $r['beneficiaire'], $r['numero_piece'], $r['mode'], $r['montant'], $r['observations'], $r['statut'] === 'annule' ? 'Annulée' : 'Valide', $cel($r['motif_annulation']), $r['saisi_nom'], $r['created_at'], $cel($r['modifie_nom']), $cel($r['annule_nom']), $cel($r['annule_at'])], ';');
        }
    }
    fclose($sortie);
    exit;
}

$titrePage = "Rapport financier";
$t = finTotaux($pdo);
$annulees = $pdo->query("SELECT (SELECT COUNT(*) FROM fin_recettes WHERE statut='annule') nr, (SELECT COALESCE(SUM(montant),0) FROM fin_recettes WHERE statut='annule') mr, (SELECT COUNT(*) FROM fin_depenses WHERE statut='annule') nd, (SELECT COALESCE(SUM(montant),0) FROM fin_depenses WHERE statut='annule') md")->fetch();
$pourcent = fn($part, $tout) => $tout > 0 ? round($part / $tout * 100, 1) : 0;

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/finance_nav.php';
?>

<section class="section fin">
<div class="container">

    <div class="fin-entete non-imprimable">
        <div>
            <a class="fin-retour" href="<?= BASE_URL ?>/finance/tresorerie">← Retour à la trésorerie</a>
            <h2>Rapport financier</h2>
            <p class="fin-sous">Situation arrêtée au <?= date('d/m/Y à H:i') ?>. Les montants annulés sont exclus du rapport et restent listés dans les exports.</p>
        </div>
        <div class="fin-actions">
            <button type="button" class="btn btn-primaire" onclick="window.print()">Imprimer / enregistrer en PDF</button>
            <a class="btn btn-outline" href="<?= BASE_URL ?>/finance/rapport?export=csv&donnees=recettes">Exporter les recettes (Excel)</a>
            <a class="btn btn-outline" href="<?= BASE_URL ?>/finance/rapport?export=csv&donnees=depenses">Exporter les dépenses (Excel)</a>
        </div>
    </div>

    <div class="carte fin-rapport" id="rapport">
        <div class="fin-rapport-entete">
            <div>
                <strong>JOSPIA</strong> — Journées Spirituelles Islamiques d'Anyama<br>
                <small>Commission Finance</small>
            </div>
            <div class="droite">
                <h3>Bilan financier de l'activité</h3>
                <small>Situation arrêtée au <?= date('d/m/Y') ?></small>
            </div>
        </div>

        <h4 class="fin-section-rapport">I. Recettes</h4>
        <div class="fin-table-wrap">
        <table data-no-export>
            <thead><tr><th>Source de recette</th><th class="droite">Montant encaissé (FCFA)</th><th class="droite">% des recettes</th></tr></thead>
            <tbody>
            <?php foreach (FIN_SOURCES_RECETTES as $s): $m = $t['par_source'][$s] ?? 0; ?>
                <tr><td><?= e($s) ?></td><td class="droite"><?= number_format($m, 0, ',', ' ') ?></td><td class="droite"><?= $pourcent($m, $t['recettes']) ?> %</td></tr>
            <?php endforeach; ?>
            <tr class="total"><td><strong>TOTAL RECETTES</strong></td><td class="droite"><strong><?= number_format($t['recettes'], 0, ',', ' ') ?></strong></td><td class="droite">100 %</td></tr>
            </tbody>
        </table>
        </div>

        <h4 class="fin-section-rapport">II. Dépenses par commission</h4>
        <div class="fin-table-wrap">
        <table data-no-export>
            <thead><tr><th>Commission</th><th>Responsable</th><th class="droite">Budget alloué</th><th class="droite">Dépenses réalisées</th><th class="droite">Écart</th><th class="droite">% consommé</th></tr></thead>
            <tbody>
            <?php foreach (FIN_COMMISSIONS as $c): $d = $t['par_commission'][$c]; ?>
                <tr>
                    <td>Commission <?= e($c) ?></td>
                    <td><?= e($d['responsable'] ?: '—') ?></td>
                    <td class="droite"><?= number_format($d['budget'], 0, ',', ' ') ?></td>
                    <td class="droite"><?= number_format($d['depense'], 0, ',', ' ') ?></td>
                    <td class="droite <?= $d['budget'] - $d['depense'] < 0 ? 'negatif' : '' ?>"><?= number_format($d['budget'] - $d['depense'], 0, ',', ' ') ?></td>
                    <td class="droite"><?= $d['budget'] > 0 ? $pourcent($d['depense'], $d['budget']) . ' %' : 'n/d' ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="total"><td colspan="2"><strong>TOTAL DÉPENSES</strong></td><td class="droite"><strong><?= number_format($t['budget_total'], 0, ',', ' ') ?></strong></td><td class="droite"><strong><?= number_format($t['depenses'], 0, ',', ' ') ?></strong></td><td class="droite"><strong><?= number_format($t['budget_total'] - $t['depenses'], 0, ',', ' ') ?></strong></td><td class="droite"><?= $t['taux_budget'] === null ? 'n/d' : round($t['taux_budget'] * 100, 1) . ' %' ?></td></tr>
            </tbody>
        </table>
        </div>

        <h4 class="fin-section-rapport">III. Résultat de l'activité</h4>
        <div class="fin-table-wrap">
        <table data-no-export>
            <tbody>
                <tr><td>Total des recettes</td><td class="droite"><?= number_format($t['recettes'], 0, ',', ' ') ?> FCFA</td></tr>
                <tr><td>Total des dépenses</td><td class="droite"><?= number_format($t['depenses'], 0, ',', ' ') ?> FCFA</td></tr>
                <tr class="total"><td><strong>RÉSULTAT NET (recettes − dépenses)</strong></td><td class="droite"><strong><?= number_format($t['solde'], 0, ',', ' ') ?> FCFA — <?= $t['solde'] > 0 ? 'EXCÉDENT' : ($t['solde'] < 0 ? 'DÉFICIT' : 'ÉQUILIBRE') ?></strong></td></tr>
                <tr><td>Taux de couverture des dépenses par les recettes</td><td class="droite"><?= $t['depenses'] > 0 ? round($t['recettes'] / $t['depenses'] * 100, 1) . ' %' : 'n/d' ?></td></tr>
            </tbody>
        </table>
        </div>

        <h4 class="fin-section-rapport">IV. Trésorerie par mode de paiement</h4>
        <div class="fin-table-wrap">
        <table data-no-export>
            <thead><tr><th>Mode de paiement</th><th class="droite">Encaissements</th><th class="droite">Décaissements</th><th class="droite">Solde</th></tr></thead>
            <tbody>
            <?php $tr = ['en' => 0, 'dec' => 0];
            foreach (FIN_MODES as $m): $en = $t['par_mode_rec'][$m] ?? 0; $dec = $t['par_mode_dep'][$m] ?? 0; $tr['en'] += $en; $tr['dec'] += $dec; ?>
                <tr><td><?= e($m) ?></td><td class="droite"><?= number_format($en, 0, ',', ' ') ?></td><td class="droite"><?= number_format($dec, 0, ',', ' ') ?></td><td class="droite"><?= number_format($en - $dec, 0, ',', ' ') ?></td></tr>
            <?php endforeach; ?>
            <tr class="total"><td><strong>TOTAL</strong></td><td class="droite"><strong><?= number_format($tr['en'], 0, ',', ' ') ?></strong></td><td class="droite"><strong><?= number_format($tr['dec'], 0, ',', ' ') ?></strong></td><td class="droite"><strong><?= number_format($tr['en'] - $tr['dec'], 0, ',', ' ') ?></strong></td></tr>
            </tbody>
        </table>
        </div>

        <h4 class="fin-section-rapport">V. Opérations annulées (pour transparence)</h4>
        <p>
            <?= (int)$annulees['nr'] ?> recette(s) annulée(s) pour <?= number_format($annulees['mr'], 0, ',', ' ') ?> FCFA ;
            <?= (int)$annulees['nd'] ?> dépense(s) annulée(s) pour <?= number_format($annulees['md'], 0, ',', ' ') ?> FCFA.
            Le détail (motif, auteur, date) figure dans les exports et dans le journal de traçabilité.
        </p>

        <div class="fin-signatures">
            <div><strong>Le Trésorier</strong><br><br><br>Nom, date et signature</div>
            <div class="droite"><strong>Le Président du Comité d'Organisation</strong><br><br><br>Nom, date et signature</div>
        </div>
    </div>
</div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
