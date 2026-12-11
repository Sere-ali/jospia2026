<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['sante', 'admin', 'superadmin']);
require_once __DIR__ . '/../includes/sante.php';
date_default_timezone_set('Africa/Abidjan');
santePreparer($pdo);

$type = ($_GET['type'] ?? $_POST['type'] ?? '') === 'membre' ? 'membre' : 'seminariste';
$personneId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$dossierId = $personneId ? santeDossierPour($pdo, $type, $personneId) : null;
if (!$dossierId) {
    http_response_code(404);
    $titrePage = "Dossier introuvable";
    require_once __DIR__ . '/../includes/header.php';
    echo '<section class="section"><div class="container"><div class="carte text-center"><h2>Dossier introuvable</h2><p>Cette personne n\'existe pas ou a été retirée.</p><a class="btn btn-primaire" href="' . BASE_URL . '/sante/index">Retour à la commission santé</a></div></div></section>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}
$retour = BASE_URL . '/sante/dossier?type=' . $type . '&id=' . $personneId;

// ---------- Actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'allergies') {
        $texte = mb_substr(trim((string)($_POST['allergies'] ?? '')), 0, 2000);
        $pdo->prepare("UPDATE sante_dossiers SET allergies = ?, allergies_maj_nom = ?, allergies_maj_at = NOW() WHERE id = ?")
            ->execute([$texte, santeCompteNom(), $dossierId]);
        $_SESSION['flash_succes'] = $texte === '' ? "Allergies retirées du dossier." : "Allergies enregistrées.";
        redirect('/sante/dossier?type=' . $type . '&id=' . $personneId);
    }
    if ($action === 'supprimer') {
        if (!estSuperAdmin()) {
            $_SESSION['flash_erreur'] = "Seul le super administrateur peut supprimer un dossier.";
            redirect('/sante/dossier?type=' . $type . '&id=' . $personneId);
        }
        $pdo->prepare("DELETE FROM sante_cas WHERE dossier_id = ?")->execute([$dossierId]);
        $pdo->prepare("DELETE FROM sante_dossiers WHERE id = ?")->execute([$dossierId]);
        $_SESSION['flash_succes'] = "Dossier supprimé.";
        redirect('/sante/index');
    }
    if ($action === 'cas') {
        $erreurs = [];
        $maladie = trim((string)($_POST['maladie'] ?? ''));
        $medicament = trim((string)($_POST['medicament'] ?? ''));
        $posologie = trim((string)($_POST['posologie'] ?? ''));
        $quantite = trim((string)($_POST['quantite'] ?? ''));
        $evolution = trim((string)($_POST['evolution'] ?? ''));
        $symptomes = trim((string)($_POST['symptomes'] ?? ''));
        $quand = trim((string)($_POST['date_cas'] ?? ''));
        $date = DateTime::createFromFormat('Y-m-d\TH:i', $quand) ?: DateTime::createFromFormat('Y-m-d H:i', $quand);
        if (!$date) $erreurs[] = "Date et heure invalides.";
        if (mb_strlen($maladie) < 2) $erreurs[] = "Indiquez la maladie ou le motif.";
        if ($medicament !== '' && $posologie === '') $erreurs[] = "Indiquez la posologie du médicament donné.";

        if ($erreurs) {
            $_SESSION['flash_erreur'] = implode(' ', $erreurs);
            redirect('/sante/dossier?type=' . $type . '&id=' . $personneId);
        }
        $pdo->prepare("INSERT INTO sante_cas (dossier_id, date_cas, maladie, symptomes, medicament, posologie, quantite, evolution, saisi_par, saisi_nom)
                       VALUES (?,?,?,?,?,?,?,?,?,?)")
            ->execute([$dossierId, $date->format('Y-m-d H:i:s'), mb_substr($maladie, 0, 255), mb_substr($symptomes, 0, 2000),
                       mb_substr($medicament, 0, 255), mb_substr($posologie, 0, 255), mb_substr($quantite, 0, 60),
                       mb_substr($evolution, 0, 255), santeCompteId(), santeCompteNom()]);
        $_SESSION['flash_succes'] = "Cas enregistré dans le dossier.";
        redirect('/sante/dossier?type=' . $type . '&id=' . $personneId);
    }
    redirect('/sante/dossier?type=' . $type . '&id=' . $personneId);
}

$dossier = $pdo->prepare("SELECT * FROM sante_dossiers WHERE id = ?");
$dossier->execute([$dossierId]);
$dossier = $dossier->fetch();

// Infos complémentaires de la personne (commission, sous-comité, contact)
if ($type === 'membre') {
    $fiche = $pdo->prepare("SELECT commission AS groupe, contact FROM membres_commission WHERE id = ?");
} else {
    $fiche = $pdo->prepare("SELECT CONCAT(anyama, ' · ', section) AS groupe, contact FROM seminaristes WHERE id = ?");
}
$fiche->execute([$personneId]);
$fiche = $fiche->fetch() ?: ['groupe' => '', 'contact' => ''];

$cas = $pdo->prepare("SELECT * FROM sante_cas WHERE dossier_id = ? ORDER BY date_cas DESC, id DESC");
$cas->execute([$dossierId]);
$cas = $cas->fetchAll();

$titrePage = "Dossier santé — " . $dossier['nom_prenoms'];
require_once __DIR__ . '/../includes/header.php';
?>

<section class="section fin">
<div class="container">

    <div class="fin-entete non-imprimable">
        <div>
            <a class="fin-retour" href="<?= BASE_URL ?>/sante/index">← Retour à la commission santé</a>
            <span class="eyebrow">Dossier santé</span>
            <h2><?= e($dossier['nom_prenoms']) ?></h2>
            <p class="fin-sous"><span class="mono"><?= e($dossier['matricule']) ?></span> · <?= $type === 'membre' ? 'Membre de commission' : 'Séminariste' ?> · <?= e($fiche['groupe']) ?><?= $fiche['contact'] ? ' · ' . e($fiche['contact']) : '' ?></p>
        </div>
        <div class="fin-actions">
            <button type="button" class="btn btn-outline" onclick="window.print()">Imprimer le dossier</button>
            <a class="btn btn-primaire" href="#nouveau-cas">+ Enregistrer un cas</a>
            <?php if (estSuperAdmin()): ?>
            <form method="post" onsubmit="return confirm('Supprimer définitivement ce dossier et tous ses cas ? Cette action est irréversible.');">
                <input type="hidden" name="action" value="supprimer">
                <input type="hidden" name="type" value="<?= $type ?>">
                <input type="hidden" name="id" value="<?= $personneId ?>">
                <button type="submit" class="btn btn-danger">Supprimer le dossier</button>
            </form>
            <?php endif; ?>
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

    <div class="fin-deux">
        <div class="carte">
            <h3 class="fin-titre-carte">Allergies</h3>
            <?php if (trim((string)$dossier['allergies']) !== ''): ?>
                <p><span class="fin-pastille rouge" style="font-size:.9rem;"><?= nl2br(e($dossier['allergies'])) ?></span></p>
                <p class="fin-note">Dernière mise à jour : <?= e($dossier['allergies_maj_nom']) ?> le <?= date('d/m/Y à H:i', strtotime($dossier['allergies_maj_at'])) ?></p>
            <?php else: ?>
                <p class="fin-note">Aucune allergie signalée.</p>
            <?php endif; ?>
            <form method="post" style="margin-top:14px;" class="non-imprimable">
                <input type="hidden" name="action" value="allergies">
                <input type="hidden" name="type" value="<?= $type ?>">
                <input type="hidden" name="id" value="<?= $personneId ?>">
                <div class="form-group">
                    <label for="allergies">Allergies (médicaments, aliments, produits…)</label>
                    <textarea id="allergies" name="allergies" rows="3" maxlength="2000" placeholder="ex. Pénicilline — éruption cutanée. Arachides."><?= e($dossier['allergies']) ?></textarea>
                </div>
                <button type="submit" class="btn btn-primaire btn-sm">Enregistrer les allergies</button>
                <small class="fin-note">Laissez vide pour retirer la personne de la base des allergies.</small>
            </form>
        </div>

        <div class="carte" id="nouveau-cas">
            <h3 class="fin-titre-carte">Enregistrer un cas</h3>
            <form method="post" class="non-imprimable">
                <input type="hidden" name="action" value="cas">
                <input type="hidden" name="type" value="<?= $type ?>">
                <input type="hidden" name="id" value="<?= $personneId ?>">
                <div class="form-row">
                    <div class="form-group">
                        <label for="date_cas">Date et heure <span class="req">*</span></label>
                        <input type="datetime-local" id="date_cas" name="date_cas" value="<?= date('Y-m-d\TH:i') ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="maladie">Maladie / motif <span class="req">*</span></label>
                        <input type="text" id="maladie" name="maladie" maxlength="255" placeholder="ex. Paludisme, fièvre, malaise" required>
                    </div>
                </div>
                <div class="form-group">
                    <label for="symptomes">Symptômes observés</label>
                    <input type="text" id="symptomes" name="symptomes" maxlength="2000" placeholder="ex. fièvre 38,5 °C, maux de tête">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="medicament">Médicament donné</label>
                        <input type="text" id="medicament" name="medicament" maxlength="255" placeholder="ex. Paracétamol">
                    </div>
                    <div class="form-group">
                        <label for="posologie">Posologie</label>
                        <input type="text" id="posologie" name="posologie" maxlength="255" placeholder="ex. 500 mg, 3 fois par jour">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="quantite">Quantité remise</label>
                        <input type="text" id="quantite" name="quantite" maxlength="60" placeholder="ex. 10 comprimés">
                    </div>
                    <div class="form-group">
                        <label for="evolution">Suite / évolution</label>
                        <input type="text" id="evolution" name="evolution" maxlength="255" placeholder="ex. guéri, évacué, à revoir">
                    </div>
                </div>
                <button type="submit" class="btn btn-primaire">Enregistrer le cas</button>
            </form>
        </div>
    </div>

    <div class="carte" style="margin-top:22px;">
        <h3 class="fin-titre-carte">Historique des cas (<?= count($cas) ?>)</h3>
        <?php if (!$cas): ?>
            <p class="fin-note">Aucun cas enregistré pour cette personne.</p>
        <?php else: ?>
        <div class="fin-table-wrap">
        <table data-no-export>
            <thead><tr><th>Date</th><th>Maladie / motif</th><th>Symptômes</th><th>Médicament donné</th><th>Posologie</th><th>Quantité</th><th>Suite</th><th>Saisi par</th></tr></thead>
            <tbody>
            <?php foreach ($cas as $c): ?>
                <tr>
                    <td><?= date('d/m/Y H:i', strtotime($c['date_cas'])) ?></td>
                    <td><strong><?= e($c['maladie']) ?></strong></td>
                    <td><?= e($c['symptomes'] ?: '—') ?></td>
                    <td><?= e($c['medicament'] ?: '—') ?></td>
                    <td><?= e($c['posologie'] ?: '—') ?></td>
                    <td><?= e($c['quantite'] ?: '—') ?></td>
                    <td><?= e($c['evolution'] ?: '—') ?></td>
                    <td><?= e($c['saisi_nom']) ?><br><small class="fin-note"><?= date('d/m/Y H:i', strtotime($c['created_at'])) ?></small></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

</div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
