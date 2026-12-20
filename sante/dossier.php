<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['sante', 'admin', 'superadmin']);
require_once __DIR__ . '/../includes/sante.php';
date_default_timezone_set('Africa/Abidjan');
santePreparer($pdo);

$type = santeTypeNormaliser($_GET['type'] ?? $_POST['type'] ?? '');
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
    if ($action === 'sexe') {
        $sexe = trim((string)($_POST['sexe'] ?? ''));
        if (!in_array($sexe, ['Masculin', 'Féminin', ''], true)) { $sexe = ''; }
        $pdo->prepare("UPDATE sante_dossiers SET sexe = ? WHERE id = ?")->execute([$sexe !== '' ? $sexe : null, $dossierId]);
        $_SESSION['flash_succes'] = "Sexe enregistré.";
        redirect('/sante/dossier?type=' . $type . '&id=' . $personneId);
    }
    if ($action === 'constantes') {
        $erreurs = [];
        $quand = trim((string)($_POST['date_mesure'] ?? ''));
        $date = DateTime::createFromFormat('Y-m-d\TH:i', $quand) ?: DateTime::createFromFormat('Y-m-d H:i', $quand);
        if (!$date) $erreurs[] = "Date et heure de la prise invalides.";
        $entier = function ($cle, $min, $max, $libelle) use (&$erreurs) {
            $v = trim((string)($_POST[$cle] ?? ''));
            if ($v === '') return null;
            if (!ctype_digit($v) || (int)$v < $min || (int)$v > $max) { $erreurs[] = "$libelle : valeur hors limites ($min à $max)."; return null; }
            return (int)$v;
        };
        $pouls = $entier('pouls', 20, 250, 'Pouls (battements par minute)');
        $sys = $entier('tension_sys', 40, 260, 'Tension systolique');
        $dia = $entier('tension_dia', 20, 200, 'Tension diastolique');
        $temp = trim((string)($_POST['temperature'] ?? '')); $temp = str_replace(',', '.', $temp);
        if ($temp !== '' && (!is_numeric($temp) || (float)$temp < 30 || (float)$temp > 45)) { $erreurs[] = "Température : valeur hors limites (30 à 45 °C)."; $temp = null; }
        $poids = trim((string)($_POST['poids'] ?? '')); $poids = str_replace(',', '.', $poids);
        if ($poids !== '' && (!is_numeric($poids) || (float)$poids < 1 || (float)$poids > 300)) { $erreurs[] = "Poids : valeur hors limites (1 à 300 kg)."; $poids = null; }
        if ($sys !== null && $dia !== null && $dia >= $sys) { $erreurs[] = "La tension diastolique doit être inférieure à la systolique."; }
        if (($sys === null) !== ($dia === null)) { $erreurs[] = "Renseignez les deux valeurs de la tension (systolique et diastolique)."; }
        if (($pouls ?? null) === null && $sys === null && $temp === '' && $poids === '') { $erreurs[] = "Renseignez au moins une constante."; }
        if ($erreurs) {
            $_SESSION['flash_erreur'] = implode(' ', array_unique($erreurs));
            redirect('/sante/dossier?type=' . $type . '&id=' . $personneId . '#constantes');
        }
        $pdo->prepare("INSERT INTO sante_constantes (dossier_id, date_mesure, pouls, tension_sys, tension_dia, temperature, poids, saisi_par, saisi_nom)
                       VALUES (?,?,?,?,?,?,?,?,?)")
            ->execute([$dossierId, $date ? $date->format('Y-m-d H:i:s') : date('Y-m-d H:i:s'), $pouls, $sys, $dia,
                       $temp !== '' ? (float)$temp : null, $poids !== '' ? (float)$poids : null, santeCompteId(), santeCompteNom()]);
        $_SESSION['flash_succes'] = "Constantes enregistrées.";
        redirect('/sante/dossier?type=' . $type . '&id=' . $personneId . '#constantes');
    }
    if ($action === 'supprimer') {
        if (!estSuperAdmin()) {
            $_SESSION['flash_erreur'] = "Seul le super administrateur peut supprimer un dossier.";
            redirect('/sante/dossier?type=' . $type . '&id=' . $personneId);
        }
        $pdo->prepare("DELETE FROM sante_cas WHERE dossier_id = ?")->execute([$dossierId]);
        $pdo->prepare("DELETE FROM sante_constantes WHERE dossier_id = ?")->execute([$dossierId]);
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
if ($type === 'formateur') {
    $fiche = $pdo->prepare("SELECT fonction AS groupe, contact FROM formateurs WHERE id = ?");
} elseif ($type === 'membre') {
    $fiche = $pdo->prepare("SELECT commission AS groupe, contact FROM membres_commission WHERE id = ?");
} else {
    $fiche = $pdo->prepare("SELECT CONCAT(anyama, ' · ', section) AS groupe, contact FROM seminaristes WHERE id = ?");
}
$fiche->execute([$personneId]);
$fiche = $fiche->fetch() ?: ['groupe' => '', 'contact' => ''];

$cas = $pdo->prepare("SELECT * FROM sante_cas WHERE dossier_id = ? ORDER BY date_cas DESC, id DESC");
$cas->execute([$dossierId]);
$cas = $cas->fetchAll();

$constantes = $pdo->prepare("SELECT * FROM sante_constantes WHERE dossier_id = ? ORDER BY date_mesure DESC, id DESC");
$constantes->execute([$dossierId]);
$constantes = $constantes->fetchAll();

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
            <p class="fin-sous"><?php if ($dossier['matricule'] !== ''): ?><span class="mono"><?= e($dossier['matricule']) ?></span> · <?php endif; ?><?= e(santeTypeLibelle($type)) ?> · <?= e($fiche['groupe']) ?><?= $fiche['contact'] ? ' · ' . e($fiche['contact']) : '' ?><?= $dossier['sexe'] ? ' · ' . e($dossier['sexe']) : '' ?></p>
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
            <h3 class="fin-titre-carte">Informations</h3>
            <form method="post" class="non-imprimable" style="margin-bottom:18px;">
                <input type="hidden" name="action" value="sexe">
                <input type="hidden" name="type" value="<?= $type ?>">
                <input type="hidden" name="id" value="<?= $personneId ?>">
                <div class="form-group">
                    <label for="sexe">Sexe</label>
                    <select id="sexe" name="sexe">
                        <option value="">— non renseigné —</option>
                        <option value="Masculin" <?= $dossier['sexe'] === 'Masculin' ? 'selected' : '' ?>>Masculin</option>
                        <option value="Féminin" <?= $dossier['sexe'] === 'Féminin' ? 'selected' : '' ?>>Féminin</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-outline btn-sm">Enregistrer le sexe</button>
            </form>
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

        <div class="carte" id="constantes">
            <h3 class="fin-titre-carte">Constantes</h3>
            <form method="post" class="non-imprimable">
                <input type="hidden" name="action" value="constantes">
                <input type="hidden" name="type" value="<?= $type ?>">
                <input type="hidden" name="id" value="<?= $personneId ?>">
                <div class="form-row">
                    <div class="form-group">
                        <label for="date_mesure">Date et heure <span class="req">*</span></label>
                        <input type="datetime-local" id="date_mesure" name="date_mesure" value="<?= date('Y-m-d\TH:i') ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="pouls">Pouls (bpm)</label>
                        <input type="number" id="pouls" name="pouls" min="20" max="250" inputmode="numeric" placeholder="ex. 78">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="tension_sys">Tension systolique (mmHg)</label>
                        <input type="number" id="tension_sys" name="tension_sys" min="40" max="260" inputmode="numeric" placeholder="ex. 120">
                    </div>
                    <div class="form-group">
                        <label for="tension_dia">Tension diastolique (mmHg)</label>
                        <input type="number" id="tension_dia" name="tension_dia" min="20" max="200" inputmode="numeric" placeholder="ex. 80">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="temperature">Température (°C)</label>
                        <input type="text" id="temperature" name="temperature" inputmode="decimal" placeholder="ex. 37,2">
                    </div>
                    <div class="form-group">
                        <label for="poids">Poids (kg)</label>
                        <input type="text" id="poids" name="poids" inputmode="decimal" placeholder="ex. 62,5">
                    </div>
                </div>
                <button type="submit" class="btn btn-primaire">Enregistrer les constantes</button>
            </form>
            <h4 style="margin:22px 0 8px;">Historique des constantes (<?= count($constantes) ?>)</h4>
            <?php if (!$constantes): ?>
                <p class="fin-note">Aucune constante enregistrée.</p>
            <?php else: ?>
            <div class="fin-table-wrap">
            <table data-no-export>
                <thead><tr><th>Date</th><th>Pouls</th><th>Tension</th><th>Température</th><th>Poids</th><th>Saisi par</th></tr></thead>
                <tbody>
                <?php foreach ($constantes as $k): ?>
                    <tr>
                        <td><?= date('d/m/Y H:i', strtotime($k['date_mesure'])) ?></td>
                        <td><?= $k['pouls'] !== null ? (int)$k['pouls'] . ' bpm' : '—' ?></td>
                        <td><?= $k['tension_sys'] !== null ? (int)$k['tension_sys'] . '/' . (int)$k['tension_dia'] . ' mmHg' : '—' ?></td>
                        <td><?= $k['temperature'] !== null ? number_format((float)$k['temperature'], 1, ',', '') . ' °C' : '—' ?></td>
                        <td><?= $k['poids'] !== null ? number_format((float)$k['poids'], 1, ',', '') . ' kg' : '—' ?></td>
                        <td><?= e($k['saisi_nom']) ?><br><small class="fin-note"><?= date('d/m/Y H:i', strtotime($k['created_at'])) ?></small></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php endif; ?>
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
