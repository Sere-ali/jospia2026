<?php
/**
 * Partiel réutilisable : bulletin de notes, conforme à la maquette officielle (une feuille A4 par séminariste).
 * Attend en entrée : $pdo (PDO) et $seminariste (ligne de la table seminaristes).
 */
require_once __DIR__ . '/bulletin_calcul.php';
$lignesBulletin = bulletinLignes($pdo, $seminariste);
$totalCoef = array_sum(array_column($lignesBulletin, 'coef'));
$totalProduit = 0.0;
foreach ($lignesBulletin as $l) { if ($l['produit'] !== null) $totalProduit += $l['produit']; }
$moyenneGenerale = bulletinMoyenne($lignesBulletin);
[$rangBulletin, $nbClasses] = bulletinRang($pdo, $seminariste['id'], $moyenneGenerale);
$fmt = fn($v) => rtrim(rtrim(number_format((float)$v, 2, ',', ''), '0'), ',');
$base = BASE_URL . '/assets/img/bulletin';
?>
<style>
.bull-page { position: relative; width: 190mm; min-height: 277mm; margin: 0 auto 10mm; background: #fff; padding: 12mm 14mm 10mm 22mm; color: #111; font-family: 'Tinos', 'Times New Roman', serif; box-sizing: border-box; page-break-after: always; }
.bull-page .bull-band { position: absolute; left: 0; top: 0; bottom: 0; width: 8mm; background: #1E6B3A; }
.bull-page .bull-entete { display: flex; align-items: center; justify-content: space-between; gap: 6mm; }
.bull-page .bull-entete .aeemci { height: 24mm; }
.bull-page .bull-entete .texte { text-align: center; color: #1E6B3A; font-size: 8.5pt; line-height: 1.35; flex: 1; }
.bull-page .bull-entete .texte strong { font-size: 9.5pt; }
.bull-page .bull-entete .jospia-box { background: #0F4D26; padding: 3mm 4mm; }
.bull-page .bull-entete .jospia { height: 20mm; display: block; }
.bull-page .bull-ornement { display: block; margin: 2mm auto 0; width: 62mm; }
.bull-page h1 { text-align: center; color: #1E6B3A; font-size: 15pt; margin: 6mm 0 0; font-weight: 700; letter-spacing: .3px; }
.bull-page .bull-sous { text-align: center; font-style: italic; font-size: 9pt; margin: 1mm 0 5mm; }
.bull-page table { width: 100%; border-collapse: collapse; }
.bull-page .bull-identite td { border: 1px solid #1E6B3A; padding: 3mm 3mm; font-size: 10pt; }
.bull-page .bull-identite .etiq { background: #E8F3EC; font-weight: 700; width: 34mm; }
.bull-page .bull-identite .photo { width: 46mm; text-align: center; color: #888; font-size: 8pt; border: 1px solid #1E6B3A; }
.bull-page .bull-notes { margin-top: 6mm; }
.bull-page .bull-notes th { background: #1E6B3A; color: #fff; font-size: 9.5pt; padding: 2.4mm 2mm; border: 1px solid #1E6B3A; }
.bull-page .bull-notes td { border: 1px solid #1E6B3A; padding: 3.2mm 2.5mm; font-size: 10pt; text-align: center; }
.bull-page .bull-notes td.nom { text-align: left; font-weight: 700; }
.bull-page .bull-notes tr.total td { background: #E8F3EC; font-weight: 700; }
.bull-page .bull-moy { margin-top: 6mm; }
.bull-page .bull-moy td { border: 1px solid #1E6B3A; background: #E8F3EC; padding: 3.5mm 4mm; font-size: 11pt; font-weight: 700; }
.bull-page .bull-obs { margin-top: 6mm; border: 1px solid #1E6B3A; padding: 3mm; min-height: 30mm; font-size: 10pt; font-weight: 700; }
.bull-page .bull-signature { text-align: right; margin-top: 6mm; font-size: 10pt; font-weight: 700; text-decoration: underline; }
.bull-page .bull-pied { position: absolute; left: 22mm; right: 14mm; bottom: 9mm; border-top: 2px solid #111; padding-top: 2mm; text-align: right; font-size: 8pt; }
.bull-page .vide { color: #888; }
</style>
<div class="bull-page">
    <div class="bull-band"></div>
    <div class="bull-entete">
        <img class="aeemci" src="<?= $base ?>/aeemci.png" alt="AEEMCI">
        <div class="texte">
            <strong>AEEMCI</strong><br>
            Association des Élèves et Étudiants Musulmans de Côte d'Ivoire<br>
            Secrétariat Régional Abidjan Nord<br>
            Sous-Comités Anyama 1&amp;2
        </div>
        <div class="jospia-box"><img class="jospia" src="<?= $base ?>/jospia.png" alt="JOSPIA"></div>
    </div>
    <img class="bull-ornement" src="<?= $base ?>/ornement.png" alt="">

    <h1>BULLETIN DE NOTES – JOSPIA 2026</h1>
    <div class="bull-sous">15e édition des Journées Spirituelles Islamiques d'Anyama</div>

    <table class="bull-identite">
        <tr>
            <td class="photo" rowspan="3">
                <?php if (!empty($seminariste['photo'])): ?>
                    <img src="<?= BASE_URL ?>/uploads/photos/<?= e($seminariste['photo']) ?>" alt="Photo" style="width:42mm;height:52mm;object-fit:cover;">
                <?php else: ?>
                    PHOTO<br>du séminariste<br>(3,5 × 4,5 cm)
                <?php endif; ?>
            </td>
            <td class="etiq">Nom et prénoms</td>
            <td><?= e($seminariste['nom_prenoms']) ?></td>
        </tr>
        <tr>
            <td class="etiq">Classe</td>
            <td><?= $seminariste['niveau_affecte'] ? e($seminariste['niveau_affecte']) : '<span class="vide">—</span>' ?></td>
        </tr>
        <tr>
            <td class="etiq">Matricule</td>
            <td><?= e($seminariste['matricule']) ?></td>
        </tr>
    </table>

    <table class="bull-notes">
        <thead>
            <tr><th style="text-align:left;">Matière</th><th>Note / 20</th><th>Coef.</th><th>Note × Coef.</th><th>Appréciation</th></tr>
        </thead>
        <tbody>
        <?php foreach ($lignesBulletin as $l): ?>
            <?php
                if ($l['sur20'] !== null) {
                    [$appreciation, $couleur] = appreciationNote($l['sur20']);
                } else {
                    $appreciation = '';
                }
            ?>
            <tr>
                <td class="nom"><?= e($l['nom']) ?></td>
                <td><?= $l['sur20'] !== null ? e($fmt($l['sur20'])) : '<span class="vide">—</span>' ?></td>
                <td><?= e($fmt($l['coef'])) ?></td>
                <td><?= $l['produit'] !== null ? e($fmt($l['produit'])) : '<span class="vide">—</span>' ?></td>
                <td><?= e($appreciation) ?></td>
            </tr>
        <?php endforeach; ?>
            <tr class="total">
                <td style="text-align:left;">TOTAL</td><td></td><td><?= e($fmt($totalCoef)) ?></td><td><?= $moyenneGenerale !== null ? e($fmt($totalProduit)) : '' ?></td><td></td>
            </tr>
        </tbody>
    </table>

    <table class="bull-moy">
        <tr>
            <td style="width:55%;">MOYENNE GÉNÉRALE : &nbsp; <?= $moyenneGenerale !== null ? e($fmt($moyenneGenerale)) : '……… ' ?> / 20</td>
            <td>RANG : &nbsp; <?= $rangBulletin !== null ? e($rangBulletin) . ' / ' . e($nbClasses) : '……… / ………' ?></td>
        </tr>
    </table>

    <div class="bull-obs">Observations de la commission :</div>
    <div class="bull-signature">La Commission Scientifique</div>

    <div class="bull-pied">COMMISSION SCIENTIFIQUE JOSPIA : Concevoir pour former, innover pour transformer !</div>
</div>
