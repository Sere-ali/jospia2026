<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['sante', 'admin', 'superadmin']);
require_once __DIR__ . '/../includes/sante.php';
date_default_timezone_set('Africa/Abidjan');
santePreparer($pdo);

$titrePage = "Commission santé";
$q = trim((string)($_GET['q'] ?? ''));
$resultats = $q !== '' ? santeRechercher($pdo, $q) : [];
if ($q !== '' && mb_strlen($q) < 2) { $_SESSION['flash_erreur'] = "Saisissez au moins 2 caractères (matricule, nom ou prénom)."; }

$stats = $pdo->query("SELECT
    (SELECT COUNT(*) FROM sante_dossiers d WHERE TRIM(COALESCE(d.allergies,'')) <> '' OR EXISTS (SELECT 1 FROM sante_cas c WHERE c.dossier_id = d.id)) AS dossiers,
    (SELECT COUNT(*) FROM sante_dossiers WHERE TRIM(COALESCE(allergies,'')) <> '') AS allergiques,
    (SELECT COUNT(*) FROM sante_cas) AS cas,
    (SELECT COUNT(*) FROM sante_cas WHERE DATE(date_cas) = CURDATE()) AS cas_jour")->fetch();
$allergiques = $pdo->query("SELECT * FROM sante_dossiers WHERE TRIM(COALESCE(allergies,'')) <> '' ORDER BY nom_prenoms")->fetchAll();
// Malades enregistrés (personnes ayant au moins un cas), par groupe et par sexe, et par jour
$lignesCas = $pdo->query("SELECT d.id AS did, d.type, c.date_cas,
        COALESCE(NULLIF(d.sexe,''), NULLIF(s.genre,'')) AS sexe_brut,
        CASE d.type WHEN 'seminariste' THEN 'Séminaristes' WHEN 'formateur' THEN 'Formateurs'
             ELSE COALESCE(NULLIF(m.commission,''), 'Membres (sans commission)') END AS groupe
    FROM sante_cas c
    JOIN sante_dossiers d ON d.id = c.dossier_id
    LEFT JOIN seminaristes s ON d.type = 'seminariste' AND s.id = d.personne_id
    LEFT JOIN membres_commission m ON d.type = 'membre' AND m.id = d.personne_id")->fetchAll();
$sexeCle = function ($v) { return $v === 'Masculin' ? 'Hommes' : ($v === 'Féminin' ? 'Femmes' : 'Non renseigné'); };
$statGroupes = []; $statJours = []; $totalGroupes = [];
foreach ($lignesCas as $l) {
    $sx = $sexeCle($l['sexe_brut']);
    $g = $l['groupe'];
    $statGroupes[$g][$sx][$l['did']] = true;
    $statGroupes[$g]['cas'] = ($statGroupes[$g]['cas'] ?? 0) + 1;
    $j = substr((string)$l['date_cas'], 0, 10);
    $statJours[$j][$sx][$l['did']] = true;
    $statJours[$j]['cas'] = ($statJours[$j]['cas'] ?? 0) + 1;
}
$ordreGroupes = ['Séminaristes' => 0, 'Formateurs' => 1];
uksort($statGroupes, function ($a, $b) use ($ordreGroupes) {
    $oa = $ordreGroupes[$a] ?? 2; $ob = $ordreGroupes[$b] ?? 2;
    return $oa === $ob ? strcmp($a, $b) : $oa <=> $ob;
});
krsort($statJours);
$nb = function ($bloc, $sx) { return isset($bloc[$sx]) ? count($bloc[$sx]) : 0; };

$derniersCas = $pdo->query("SELECT c.*, d.type, d.personne_id, d.matricule, d.nom_prenoms FROM sante_cas c JOIN sante_dossiers d ON d.id = c.dossier_id ORDER BY c.date_cas DESC, c.id DESC LIMIT 10")->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<section class="section fin">
<div class="container">

    <div class="fin-entete">
        <div>
            <span class="eyebrow">Commission santé</span>
            <h2>Santé des participants</h2>
            <p class="fin-sous">Retrouvez une personne par son matricule, son nom ou son prénom. Son dossier garde ses allergies et chaque cas : maladie, médicament donné, posologie et évolution.</p>
        </div>
    </div>

    <?php if (!empty($_SESSION['flash_succes'])): ?>
        <div class="alert alert-succes fin-alerte"><?= e($_SESSION['flash_succes']) ?></div>
        <?php unset($_SESSION['flash_succes']); ?>
    <?php endif; ?>
    <?php if (!empty($_SESSION['flash_erreur'])): ?>
        <div class="alert alert-erreur fin-alerte"><?= e($_SESSION['flash_erreur']) ?></div>
        <?php unset($_SESSION['flash_erreur']); ?>
    <?php endif; ?>

    <div class="fin-kpi-grille">
        <div class="fin-kpi vert"><span class="fin-kpi-label">Personnes allergiques</span><span class="fin-kpi-valeur"><?= (int)$stats['allergiques'] ?></span><span class="fin-kpi-sous">dans la base des allergies</span></div>
        <div class="fin-kpi or"><span class="fin-kpi-label">Cas enregistrés</span><span class="fin-kpi-valeur"><?= (int)$stats['cas'] ?></span><span class="fin-kpi-sous"><?= (int)$stats['cas_jour'] ?> aujourd'hui</span></div>
        <div class="fin-kpi gris"><span class="fin-kpi-label">Dossiers ouverts</span><span class="fin-kpi-valeur"><?= (int)$stats['dossiers'] ?></span><span class="fin-kpi-sous">séminaristes et membres</span></div>
    </div>

    <div class="carte" style="margin-bottom:22px;">
        <h3 class="fin-titre-carte">Malades enregistrés par sexe et par groupe</h3>
        <p class="fin-note">Une personne est comptée une fois par groupe (les cas sont comptés à part).</p>
        <div class="fin-table-wrap">
        <table data-no-export>
            <thead><tr><th>Groupe</th><th>Hommes</th><th>Femmes</th><th>Non renseigné</th><th>Total malades</th><th>Cas enregistrés</th></tr></thead>
            <tbody>
            <?php foreach ($statGroupes as $g => $bloc):
                $h = $nb($bloc, 'Hommes'); $f = $nb($bloc, 'Femmes'); $n = $nb($bloc, 'Non renseigné'); ?>
                <tr>
                    <td><strong><?= e($g) ?></strong></td>
                    <td><?= $h ?></td><td><?= $f ?></td><td><?= $n ?></td>
                    <td><strong><?= $h + $f + $n ?></strong></td>
                    <td><?= (int)$bloc['cas'] ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$statGroupes): ?><tr><td colspan="6" class="text-center">Aucun malade enregistré pour le moment.</td></tr><?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>

    <div class="carte" style="margin-bottom:22px;">
        <h3 class="fin-titre-carte">Malades enregistrés par jour et par sexe</h3>
        <div class="fin-table-wrap">
        <table data-no-export>
            <thead><tr><th>Jour</th><th>Hommes</th><th>Femmes</th><th>Non renseigné</th><th>Total malades</th><th>Cas enregistrés</th></tr></thead>
            <tbody>
            <?php foreach ($statJours as $j => $bloc):
                $h = $nb($bloc, 'Hommes'); $f = $nb($bloc, 'Femmes'); $n = $nb($bloc, 'Non renseigné'); ?>
                <tr>
                    <td><strong><?= e(date('d/m/Y', strtotime($j))) ?></strong></td>
                    <td><?= $h ?></td><td><?= $f ?></td><td><?= $n ?></td>
                    <td><strong><?= $h + $f + $n ?></strong></td>
                    <td><?= (int)$bloc['cas'] ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$statJours): ?><tr><td colspan="6" class="text-center">Aucun jour à afficher.</td></tr><?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>

    <div class="carte">
        <h3 class="fin-titre-carte">Rechercher une personne</h3>
        <form method="get" class="fin-recherche" role="search">
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Matricule, nom ou prénom" minlength="2" autofocus aria-label="Rechercher">
            <button type="submit" class="btn btn-primaire">Rechercher</button>
            <?php if ($q !== ''): ?><a class="btn btn-outline" href="<?= BASE_URL ?>/sante/index">Effacer</a><?php endif; ?>
        </form>

        <?php if ($q !== '' && mb_strlen($q) >= 2): ?>
            <p class="fin-note"><?= count($resultats) ?> résultat(s) pour « <?= e($q) ?> ».</p>
            <div class="fin-table-wrap">
            <table data-no-export>
                <thead><tr><th>Matricule</th><th>Nom et prénoms</th><th>Type</th><th>Sous-comité / commission</th><th>Dossier</th></tr></thead>
                <tbody>
                <?php foreach ($resultats as $r): ?>
                    <tr>
                        <td class="mono"><?= e($r['matricule']) ?></td>
                        <td><strong><?= e($r['nom_prenoms']) ?></strong></td>
                        <td><?= e(santeTypeLibelle($r['type'])) ?></td>
                        <td><?= e($r['info']) ?></td>
                        <td><a class="btn btn-primaire btn-sm" href="<?= BASE_URL ?>/sante/dossier?type=<?= e($r['type']) ?>&id=<?= (int)$r['id'] ?>">Ouvrir le dossier</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$resultats): ?><tr><td colspan="5" class="text-center">Aucune personne trouvée. Vérifiez l'orthographe ou le matricule.</td></tr><?php endif; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="carte" style="margin-top:22px;">
        <div class="fin-barre-outils">
            <h3 class="fin-titre-carte" style="margin:0;">Base des personnes allergiques</h3>
            <div class="fin-recherche" style="max-width:380px;">
                <input type="search" id="sante-filtre" placeholder="Filtrer la liste…" aria-label="Filtrer la liste des allergiques">
            </div>
        </div>
        <p class="fin-note"><span id="sante-compteur"><?= count($allergiques) ?></span> personne(s) signalée(s) comme allergique(s).</p>
        <div class="fin-table-wrap">
        <table id="sante-allergies" data-no-export>
            <thead><tr><th>Matricule</th><th>Nom et prénoms</th><th>Type</th><th>Allergies</th><th>Mise à jour</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($allergiques as $d): ?>
                <tr data-recherche="<?= e(mb_strtolower($d['matricule'] . ' ' . $d['nom_prenoms'] . ' ' . $d['allergies'], 'UTF-8')) ?>">
                    <td class="mono"><?= e($d['matricule']) ?></td>
                    <td><strong><?= e($d['nom_prenoms']) ?></strong></td>
                    <td><?= e(santeTypeLibelle($d['type'])) ?></td>
                    <td><span class="fin-pastille rouge"><?= e($d['allergies']) ?></span></td>
                    <td><small class="fin-note"><?= $d['allergies_maj_at'] ? date('d/m/Y H:i', strtotime($d['allergies_maj_at'])) . '<br>par ' . e($d['allergies_maj_nom']) : '—' ?></small></td>
                    <td><a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>/sante/dossier?type=<?= e($d['type']) ?>&id=<?= (int)$d['personne_id'] ?>">Ouvrir</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$allergiques): ?><tr><td colspan="6" class="text-center">Aucune allergie signalée pour le moment. Ouvrez un dossier pour l'ajouter.</td></tr><?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>

    <div class="carte" style="margin-top:22px;">
        <h3 class="fin-titre-carte">Derniers cas enregistrés</h3>
        <div class="fin-table-wrap">
        <table data-no-export>
            <thead><tr><th>Date</th><th>Personne</th><th>Maladie</th><th>Médicament</th><th>Posologie</th><th>Saisi par</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($derniersCas as $c): ?>
                <tr>
                    <td><?= date('d/m/Y H:i', strtotime($c['date_cas'])) ?></td>
                    <td><strong><?= e($c['nom_prenoms']) ?></strong><br><small class="fin-note"><?= e($c['matricule']) ?></small></td>
                    <td><?= e($c['maladie']) ?></td>
                    <td><?= e($c['medicament'] ?: '—') ?></td>
                    <td><?= e($c['posologie'] ?: '—') ?></td>
                    <td><?= e($c['saisi_nom']) ?></td>
                    <td><a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>/sante/dossier?type=<?= e($c['type']) ?>&id=<?= (int)$c['personne_id'] ?>">Dossier</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$derniersCas): ?><tr><td colspan="7" class="text-center">Aucun cas enregistré.</td></tr><?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>

</div>
</section>

<script>
(function () {
    var filtre = document.getElementById('sante-filtre');
    var lignes = document.querySelectorAll('#sante-allergies tbody tr[data-recherche]');
    var compteur = document.getElementById('sante-compteur');
    if (!filtre) return;
    filtre.addEventListener('input', function () {
        var q = filtre.value.trim().toLowerCase(), n = 0;
        lignes.forEach(function (tr) {
            var ok = !q || tr.dataset.recherche.indexOf(q) !== -1;
            tr.style.display = ok ? '' : 'none';
            if (ok) n++;
        });
        if (compteur) compteur.textContent = n;
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
