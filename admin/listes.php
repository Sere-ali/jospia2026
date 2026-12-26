<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['scientifique', 'admin', 'superadmin']);

// Affecter le niveau d'entrée à quelqu'un qui a composé le test mais n'a pas encore de niveau
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'attribuer') {
    $idA = (int)($_POST['id'] ?? 0);
    $niveauA = (string)($_POST['niveau'] ?? '');
    if ($idA > 0 && in_array($niveauA, nomsNiveaux(), true)) {
        $nomA = $pdo->prepare("SELECT nom_prenoms FROM seminaristes WHERE id = ? AND test_complete = 1");
        $nomA->execute([$idA]);
        if ($nom = $nomA->fetchColumn()) {
            $pdo->prepare("UPDATE seminaristes SET niveau_affecte = ? WHERE id = ?")->execute([$niveauA, $idA]);
            journaliser($pdo, 'Niveau d\'entrée attribué', $nom . ' : ' . $niveauA);
            $_SESSION['flash_succes'] = "Niveau « $niveauA » attribué à $nom.";
        }
    }
    redirect('/admin/listes#niveau');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'supprimer') {
    if (estSuperAdmin()) {
        $idS = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM comptes WHERE seminariste_id = ?")->execute([$idS]);
        $pdo->prepare("DELETE FROM seminaristes WHERE id = ?")->execute([$idS]);
        $_SESSION['flash_succes'] = "Séminariste supprimé.";
    }
    redirect('/admin/listes');
}

// Groupement par dortoir (y compris "Pépinière")
$parDortoir = [];
$stmt = $pdo->query("SELECT * FROM seminaristes ORDER BY dortoir, nom_prenoms");
foreach ($stmt->fetchAll() as $s) {
    $cle = $s['dortoir'] ?: 'Non affecté';
    $parDortoir[$cle][] = $s;
}
// Ordonner : dortoirs Hommes, puis Femmes, puis Pépinière, puis autres
$ordreDortoirs = array_merge(DORTOIRS_FRERES, DORTOIRS_SOEURS, ['Pépinière']);
uksort($parDortoir, function($a, $b) use ($ordreDortoirs) {
    $ia = array_search($a, $ordreDortoirs); $ia = $ia === false ? 99 : $ia;
    $ib = array_search($b, $ordreDortoirs); $ib = $ib === false ? 99 : $ib;
    return $ia <=> $ib;
});

// Groupement par niveau
$parNiveau = [];
$stmt2 = $pdo->query("SELECT * FROM seminaristes ORDER BY niveau_affecte, nom_prenoms");
foreach ($stmt2->fetchAll() as $s) {
    // Test composé mais niveau pas encore attribué : ce n'est pas un test non composé
    $cle = $s['niveau_affecte'] ?: ($s['test_complete'] ? 'Niveau à attribuer' : 'Test non composé');
    $parNiveau[$cle][] = $s;
}
$ordreNiveaux = array_merge(listeNiveaux(), ['Niveau à attribuer', 'Test non composé']);
uksort($parNiveau, function($a, $b) use ($ordreNiveaux) {
    $ia = array_search($a, $ordreNiveaux); $ia = $ia === false ? 99 : $ia;
    $ib = array_search($b, $ordreNiveaux); $ib = $ib === false ? 99 : $ib;
    return $ia <=> $ib;
});

$titrePage = "Listes par dortoir et par niveau";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
?>
<section class="section">
    <div class="container">
        <div class="section-tete" style="text-align:left;">
            <h2>Listes des séminaristes</h2>
            <a href="<?= BASE_URL ?>/admin/listes_niveaux_pdf" class="btn btn-sm btn-primaire no-print" target="_blank">PDF par niveau (noms, prénoms, niveau)</a>
                <a href="<?= BASE_URL ?>/admin/listes_niveaux_csv" class="btn btn-sm btn-or no-print">Excel par niveau (CSV)</a>
        </div>
        <?php if (!empty($_SESSION['flash_succes'])): ?><div class="alert alert-succes"><?= e($_SESSION['flash_succes']) ?></div><?php unset($_SESSION['flash_succes']); endif; ?>

        <div data-onglets style="display:flex;gap:8px;margin-bottom:20px;flex-wrap:wrap;" class="no-print">
            <button type="button" class="btn btn-primaire btn-sm actif" data-onglet="dortoir">Par dortoir</button>
            <button type="button" class="btn btn-outline btn-sm" data-onglet="niveau">Par niveau</button>
            <button type="button" onclick="window.print()" class="btn btn-outline btn-sm" style="margin-left:auto;">Imprimer cette liste</button>
        </div>

        <script>if (location.hash === '#niveau') { var o = document.querySelector('[data-onglet="niveau"]'); if (o) o.click(); }</script>
        <div data-panneau="dortoir">
            <?php foreach ($parDortoir as $nomDortoir => $liste): ?>
                <div class="carte" style="margin-bottom:18px;">
                    <h3><?= e($nomDortoir) ?> <span class="pill pill-vert"><?= count($liste) ?></span></h3>
                    <div class="table-wrap" style="box-shadow:none;">
                        <table>
                            <thead><tr><th>Matricule</th><th>Nom et prénoms</th><th>Genre</th><th>Âge</th><th>Section</th><th>Contact</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($liste as $s): ?>
                                <tr>
                                    <td class="mono"><?= e($s['matricule']) ?></td>
                                    <td><?= e($s['nom_prenoms']) ?></td>
                                    <td><?= e($s['genre']) ?></td>
                                    <td><?= e($s['age']) ?></td>
                                    <td><?= e($s['section']) ?></td>
                                    <td><?= e($s['contact']) ?></td>
                                    <td class="no-print" style="white-space:nowrap;">
                                        <?php if (estAdmin()): ?>
                                        <a href="<?= BASE_URL ?>/admin/edit_seminariste?id=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline">Modifier</a>
                                        <?php endif; ?>
                                        <?php if (estSuperAdmin()): ?>
                                        <form method="post" style="display:inline;" onsubmit="return confirm('Supprimer définitivement <?= e(addslashes($s['nom_prenoms'])) ?> ?');">
                                            <input type="hidden" name="action" value="supprimer">
                                            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">Supprimer</button>
                                        </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (!$parDortoir): ?><div class="alert alert-info">Aucun séminariste inscrit pour le moment.</div><?php endif; ?>
        </div>

        <div data-panneau="niveau" style="display:none;">
            <?php foreach ($parNiveau as $nomNiveau => $liste): ?>
                <div class="carte" style="margin-bottom:18px;">
                    <h3><?= e($nomNiveau) ?> <span class="pill pill-or"><?= count($liste) ?></span>
                        <a href="<?= BASE_URL ?>/admin/listes_pdf?niveau=<?= urlencode($nomNiveau === 'Test non composé' ? 'none' : $nomNiveau) ?>&genre=tous" class="btn btn-sm btn-primaire no-print" style="margin-left:8px;">PDF tout le niveau</a></h3>
                    <?php
                    // Dans chaque niveau : les garçons d'abord, puis les filles, chacun dans son tableau
                    $parGenre = ['Frères' => [], 'Sœurs' => []];
                    foreach ($liste as $s) { $parGenre[stripos((string)$s['genre'], 'f') === 0 ? 'Sœurs' : 'Frères'][] = $s; }
                    foreach ($parGenre as $libelleGenre => $listeGenre):
                        if (!$listeGenre) continue;
                    ?>
                    <h4 style="margin:14px 0 6px;"><?= e($libelleGenre) ?> <span class="pill pill-vert"><?= count($listeGenre) ?></span>
                        <a href="<?= BASE_URL ?>/admin/listes_pdf?niveau=<?= urlencode($nomNiveau === 'Test non composé' ? 'none' : $nomNiveau) ?>&genre=<?= $libelleGenre === 'Frères' ? 'garcons' : 'filles' ?>" class="btn btn-sm btn-outline no-print" style="margin-left:8px;">Télécharger en PDF</a></h4>
                    <div class="table-wrap" style="box-shadow:none;">
                        <table data-titre="<?= e($nomNiveau . ' - ' . $libelleGenre) ?>">
                            <thead><tr><th>Matricule</th><th>Nom et prénoms</th><th>Note /20</th><th>Section</th><th>Dortoir</th><th>Contact</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($listeGenre as $s): ?>
                                <tr>
                                    <td class="mono"><?= e($s['matricule']) ?></td>
                                    <td><?= e($s['nom_prenoms']) ?></td>
                                    <td><?= $s['test_complete'] ? e($s['note_test']) : '-' ?></td>
                                    <td><?= e($s['section']) ?></td>
                                    <td><?= e($s['dortoir']) ?></td>
                                    <td><?= e($s['contact']) ?></td>
                                    <td class="no-print" style="white-space:nowrap;">
                                        <?php if ($nomNiveau === 'Niveau à attribuer'): ?>
                                        <form method="post" action="<?= BASE_URL ?>/admin/listes" style="display:inline-flex;gap:6px;align-items:center;">
                                            <input type="hidden" name="action" value="attribuer">
                                            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                            <select name="niveau" required style="min-width:120px;">
                                                <option value="">Choisir…</option>
                                                <?php foreach (nomsNiveaux() as $nn): ?><option value="<?= e($nn) ?>"><?= e($nn) ?></option><?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-primaire">Attribuer</button>
                                        </form>
                                        <?php endif; ?>
                                        <?php if (estAdmin()): ?>
                                        <a href="<?= BASE_URL ?>/admin/edit_seminariste?id=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline">Modifier</a>
                                        <?php endif; ?>
                                        <?php if (estSuperAdmin()): ?>
                                        <form method="post" style="display:inline;" onsubmit="return confirm('Supprimer définitivement <?= e(addslashes($s['nom_prenoms'])) ?> ?');">
                                            <input type="hidden" name="action" value="supprimer">
                                            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">Supprimer</button>
                                        </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
            <?php if (!$parNiveau): ?><div class="alert alert-info">Aucun séminariste inscrit pour le moment.</div><?php endif; ?>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
