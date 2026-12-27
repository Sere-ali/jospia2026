<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['scientifique', 'admin', 'superadmin']);
require_once __DIR__ . '/../includes/bulletin_calcul.php';

// Séminaristes triés par ordre de mérite, puis répartis par niveau et par genre
$liste = $pdo->query("SELECT id, nom_prenoms, niveau_affecte, genre FROM seminaristes")->fetchAll();
$liste = bulletinTrierMerite($pdo, $liste);
$moyennes = bulletinMoyennesTous($pdo);

$groupes = [];
foreach ($liste as $s) {
    $niveau = (string)($s['niveau_affecte'] ?: 'Non affecté');
    $genreCle = stripos((string)$s['genre'], 'f') === 0 ? 'feminin' : 'masculin';
    $groupes[$niveau][$genreCle][] = $s;
}
$ordreNiveaux = listeNiveaux();
$niveauxAffiches = array_merge(
    array_values(array_filter($ordreNiveaux, function ($n) use ($groupes) { return isset($groupes[$n]); })),
    array_values(array_filter(array_keys($groupes), function ($n) use ($ordreNiveaux) { return !in_array($n, $ordreNiveaux, true); }))
);

$titrePage = "Classement par niveau";
require_once __DIR__ . '/../includes/header.php';
?>
<section class="section">
    <div class="container">
        <div class="no-print" style="text-align:center;margin-bottom:20px;">
            <a href="<?= BASE_URL ?>/admin/bulletins_impression" class="btn btn-outline btn-sm">&larr; Retour aux bulletins</a>
            <button type="button" class="btn btn-primaire" onclick="window.print()">Imprimer le classement</button>
        </div>
        <h2 style="text-align:center;">Classement par niveau</h2>
        <p class="help-text" style="text-align:center;">Classement d'après la moyenne générale (test d'entrée, test de sortie, conduite). Rang établi séparément pour les frères et les sœurs.</p>

        <?php if (!$niveauxAffiches): ?>
            <div class="alert alert-info">Aucun séminariste à classer.</div>
        <?php endif; ?>

        <?php foreach ($niveauxAffiches as $niveau): ?>
            <h3 style="margin-top:28px;"><?= e(nomNiveauAffiche($niveau)) ?></h3>
            <?php foreach (['masculin' => 'Frères', 'feminin' => 'Sœurs'] as $cle => $libelle):
                $rows = $groupes[$niveau][$cle] ?? [];
                if (!$rows) continue; ?>
                <h4><?= e($libelle) ?> (<?= count($rows) ?>)</h4>
                <table class="table">
                    <thead><tr><th style="width:70px;">Rang</th><th>Nom et prénoms</th><th style="width:140px;">Moyenne /20</th></tr></thead>
                    <tbody>
                    <?php $rang = 0;
                    foreach ($rows as $s):
                        $m = $moyennes[(int)$s['id']] ?? null;
                        if ($m !== null) { $rang++; } ?>
                        <tr>
                            <td><?= $m !== null ? $rang : '—' ?></td>
                            <td><?= e($s['nom_prenoms']) ?></td>
                            <td><?= $m !== null ? e(number_format($m, 2, ',', ' ')) : 'non calculée' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
