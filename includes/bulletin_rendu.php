<?php
/**
 * Partiel réutilisable : affiche le bulletin de notes d'un séminariste (modèle JOSPIA 2026).
 * Attend en entrée : $pdo (PDO) et $seminariste (ligne de la table seminaristes).
 */
require_once __DIR__ . '/bulletin_calcul.php';
$lignesBulletin = bulletinLignes($pdo, $seminariste);
$totalCoef = array_sum(array_column($lignesBulletin, 'coef'));
$totalProduit = 0.0;
foreach ($lignesBulletin as $l) { if ($l['produit'] !== null) $totalProduit += $l['produit']; }
$moyenneGenerale = bulletinMoyenne($lignesBulletin);
[$rangBulletin, $nbClasses] = bulletinRang($pdo, $seminariste['id'], $moyenneGenerale);
[$mentionGenerale, $couleurMention] = $moyenneGenerale !== null ? appreciationNote($moyenneGenerale) : ['-', 'gris'];
$fmt = fn($v) => rtrim(rtrim(number_format((float)$v, 2, ',', ''), '0'), ',');
?>
<div class="fiche-doc bulletin-doc" style="max-width:720px;">
    <div class="bulletin-entete">
        <img src="<?= BASE_URL ?>/assets/img/bulletin_entete.png" alt="AEEMCI - JOSPIA">
        <h3>Bulletin de notes</h3>
        <div class="sous"><?= e(EVENT_FULL) ?></div>
    </div>

    <div style="display:flex;gap:18px;align-items:flex-start;flex-wrap:wrap;margin-top:14px;">
        <?php if ($seminariste['photo']): ?>
            <img class="fiche-photo" src="<?= BASE_URL ?>/uploads/photos/<?= e($seminariste['photo']) ?>" alt="Photo" style="width:118px;height:150px;object-fit:cover;">
        <?php else: ?>
            <div style="width:118px;height:150px;border:1px dashed var(--bordure);display:flex;align-items:center;justify-content:center;text-align:center;font-size:.8rem;color:var(--texte-doux);">Photo<br>3,5 × 4,5 cm</div>
        <?php endif; ?>
        <dl style="flex:1;min-width:220px;margin:0;">
            <dt>Nom et prénoms</dt><dd><?= e($seminariste['nom_prenoms']) ?></dd>
            <dt>Matricule</dt><dd class="mono"><?= e($seminariste['matricule']) ?></dd>
            <dt>Classe</dt><dd><?= $seminariste['niveau_affecte'] ? e($seminariste['niveau_affecte']) : '-' ?></dd>
            <dt>Sous-comité</dt><dd><?= e($seminariste['anyama']) ?></dd>
            <dt>Section</dt><dd><?= e($seminariste['section']) ?></dd>
            <dt>Dortoir</dt><dd><?= e($seminariste['dortoir']) ?></dd>
        </dl>
    </div>

    <div class="table-wrap" data-no-export style="box-shadow:none;margin-top:18px;">
        <table data-no-export>
            <thead><tr><th>Matière</th><th>Note / 20</th><th>Coef.</th><th>Note × Coef.</th><th>Appréciation</th></tr></thead>
            <tbody>
            <?php foreach ($lignesBulletin as $l): ?>
                <?php
                    if ($l['sur20'] !== null) {
                        [$appreciation, $couleur] = appreciationNote($l['sur20']);
                    } else {
                        $appreciation = 'Non noté'; $couleur = 'gris';
                    }
                ?>
                <tr>
                    <td><strong><?= e($l['nom']) ?></strong></td>
                    <td><?= $l['sur20'] !== null ? e($fmt($l['sur20'])) : '<span style="color:var(--texte-doux);">-</span>' ?></td>
                    <td><?= e($fmt($l['coef'])) ?></td>
                    <td><?= $l['produit'] !== null ? e($fmt($l['produit'])) : '<span style="color:var(--texte-doux);">-</span>' ?></td>
                    <td><span class="pill pill-<?= $couleur ?>"><?= e($appreciation) ?></span></td>
                </tr>
            <?php endforeach; ?>
            <tr style="font-weight:700;">
                <td>TOTAL</td><td></td><td><?= e($fmt($totalCoef)) ?></td><td><?= $moyenneGenerale !== null ? e($fmt($totalProduit)) : '-' ?></td><td></td>
            </tr>
            </tbody>
        </table>
    </div>

    <div class="dortoir-box" style="margin-top:20px;display:flex;justify-content:space-around;align-items:center;flex-wrap:wrap;gap:10px;">
        <div>
            <div class="label">Moyenne générale</div>
            <div class="valeur"><?= $moyenneGenerale !== null ? e($fmt($moyenneGenerale)) . ' / 20' : '……… / 20' ?></div>
        </div>
        <div>
            <div class="label">Rang</div>
            <div class="valeur"><?= $rangBulletin !== null ? e($rangBulletin) . ' / ' . e($nbClasses) : '……… / ………' ?></div>
        </div>
        <?php if ($moyenneGenerale !== null): ?>
        <div>
            <div class="label">Mention</div>
            <div class="valeur" style="font-size:1.1rem;"><?= e($mentionGenerale) ?></div>
        </div>
        <?php endif; ?>
    </div>

    <div style="margin-top:18px;border:1px solid var(--bordure);border-radius:10px;padding:12px;min-height:90px;">
        <div class="label">Observations de la commission</div>
    </div>

    <div style="margin-top:16px;display:flex;justify-content:flex-end;">
        <div style="text-align:center;min-width:200px;">
            <div style="font-size:.9rem;">La Commission Scientifique</div>
            <div style="height:50px;"></div>
        </div>
    </div>

    <div style="margin-top:18px;border-top:1px dashed var(--bordure);padding-top:12px;font-size:.78rem;color:var(--texte-doux);text-align:center;">
        Bulletin généré automatiquement - <?= e(EVENT_FULL) ?>
    </div>
</div>
