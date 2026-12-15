<?php
require_once __DIR__ . '/../includes/init.php';
exigerLogistique();
date_default_timezone_set('Africa/Abidjan');
require_once __DIR__ . '/../includes/logistique.php';
logistiquePreparer($pdo);

$u = utilisateurCourant();
$auteur = $u['nom_affiche'] ?: $u['identifiant'];
$superAdmin = estSuperAdmin();
$vue = in_array($_GET['vue'] ?? '', ['materiel', 'salles'], true) ? $_GET['vue'] : 'materiel';
$erreurs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'materiel_enregistrer') {
        $date = trim($_POST['date_retrait'] ?? '');
        $source = trim($_POST['source'] ?? '');
        $designation = trim($_POST['designation'] ?? '');
        $quantite = trim($_POST['quantite'] ?? '');
        $observation = trim($_POST['observation'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) $erreurs[] = "Date de retrait invalide.";
        if ($source === '' || mb_strlen($source) > 190) $erreurs[] = "Indiquez la personne ou le lieu où le matériel a été pris (190 caractères au maximum).";
        if ($designation === '' || mb_strlen($designation) > 190) $erreurs[] = "Indiquez le matériel (190 caractères au maximum).";
        if (!ctype_digit($quantite) || (int)$quantite < 1 || (int)$quantite > 100000) $erreurs[] = "La quantité doit être un nombre entier supérieur à 0.";
        if (!$erreurs) {
            $obs = $observation !== '' ? mb_substr($observation, 0, 255) : null;
            if ($id > 0) {
                $pdo->prepare("UPDATE logistique_materiel SET date_retrait=?, source=?, designation=?, quantite=?, observation=? WHERE id=?")
                    ->execute([$date, $source, $designation, (int)$quantite, $obs, $id]);
                $_SESSION['logi_flash'] = 'Matériel modifié.';
            } else {
                $pdo->prepare("INSERT INTO logistique_materiel (date_retrait, source, designation, quantite, observation, cree_par) VALUES (?,?,?,?,?,?)")
                    ->execute([$date, $source, $designation, (int)$quantite, $obs, $auteur]);
                $_SESSION['logi_flash'] = 'Matériel enregistré.';
            }
            redirect('/logistique/index?vue=materiel');
        }
        $vue = 'materiel';
    }

    if ($action === 'materiel_supprimer' && $superAdmin && $id > 0) {
        $pdo->prepare("DELETE FROM logistique_materiel WHERE id = ?")->execute([$id]);
        $_SESSION['logi_flash'] = 'Ligne de matériel supprimée.';
        redirect('/logistique/index?vue=materiel');
    }

    if ($action === 'salle_enregistrer') {
        $nomSalle = trim($_POST['nom_salle'] ?? '');
        $bancs = trim($_POST['nombre_bancs'] ?? '');
        $observation = trim($_POST['observation'] ?? '');
        if ($nomSalle === '' || mb_strlen($nomSalle) > 120) $erreurs[] = "Indiquez le nom ou le numéro de la salle.";
        if (!ctype_digit($bancs) || (int)$bancs > 5000) $erreurs[] = "Le nombre de bancs doit être un nombre entier positif.";
        $nomPhoto = null;
        if (isset($_FILES['disposition']) && ($_FILES['disposition']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $nomPhoto = logistiqueEnregistrerPhoto($pdo, $_FILES['disposition']);
            if ($nomPhoto === null) $erreurs[] = "Photo refusée : JPG, PNG ou WEBP, 8 Mo maximum.";
        }
        if ($id === 0 && $nomPhoto === null) $erreurs[] = "Ajoutez la photo de la disposition des bancs.";
        if (!$erreurs) {
            $obs = $observation !== '' ? mb_substr($observation, 0, 255) : null;
            if ($id > 0) {
                if ($nomPhoto !== null) {
                    $pdo->prepare("UPDATE logistique_salles SET nom_salle=?, nombre_bancs=?, observation=?, disposition=? WHERE id=?")
                        ->execute([$nomSalle, (int)$bancs, $obs, $nomPhoto, $id]);
                } else {
                    $pdo->prepare("UPDATE logistique_salles SET nom_salle=?, nombre_bancs=?, observation=? WHERE id=?")
                        ->execute([$nomSalle, (int)$bancs, $obs, $id]);
                }
                $_SESSION['logi_flash'] = 'Salle modifiée.';
            } else {
                $pdo->prepare("INSERT INTO logistique_salles (nom_salle, nombre_bancs, observation, disposition, cree_par) VALUES (?,?,?,?,?)")
                    ->execute([$nomSalle, (int)$bancs, $obs, $nomPhoto, $auteur]);
                $_SESSION['logi_flash'] = 'Salle enregistrée.';
            }
            redirect('/logistique/index?vue=salles');
        }
        $vue = 'salles';
    }

    if ($action === 'salle_supprimer' && $superAdmin && $id > 0) {
        $pdo->prepare("DELETE FROM logistique_salles WHERE id = ?")->execute([$id]);
        $_SESSION['logi_flash'] = 'Salle supprimée.';
        redirect('/logistique/index?vue=salles');
    }
}

$flash = $_SESSION['logi_flash'] ?? null;
unset($_SESSION['logi_flash']);

$editMat = null; $editSalle = null;
if (isset($_GET['modifier'])) {
    $idEdit = (int)$_GET['modifier'];
    if ($vue === 'materiel') {
        $st = $pdo->prepare("SELECT * FROM logistique_materiel WHERE id = ?"); $st->execute([$idEdit]); $editMat = $st->fetch() ?: null;
    } else {
        $st = $pdo->prepare("SELECT * FROM logistique_salles WHERE id = ?"); $st->execute([$idEdit]); $editSalle = $st->fetch() ?: null;
    }
}

$materiels = $pdo->query("SELECT * FROM logistique_materiel ORDER BY date_retrait DESC, id DESC")->fetchAll();
$salles = $pdo->query("SELECT * FROM logistique_salles ORDER BY nom_salle ASC, id ASC")->fetchAll();
$suggestions = $pdo->query("SELECT DISTINCT designation FROM logistique_materiel ORDER BY designation")->fetchAll(PDO::FETCH_COLUMN);
$totalBancs = array_sum(array_column($salles, 'nombre_bancs'));

$titrePage = "Commission Logistique";
require_once __DIR__ . '/../includes/header.php';
?>
<section class="section">
    <div class="container">
        <div class="section-titre"><span class="eyebrow">Commission logistique</span><h2>Matériel, hébergement et salles</h2></div>

        <?php if ($flash): ?><div class="alert alert-info"><?= e($flash) ?></div><?php endif; ?>
        <?php foreach ($erreurs as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>

        <div class="stats-ligne" style="display:flex;gap:16px;flex-wrap:wrap;margin:16px 0;">
            <div class="carte stat-card"><div class="chiffre"><?= count($materiels) ?></div><div class="label">Sorties de matériel</div></div>
            <div class="carte stat-card"><div class="chiffre"><?= count($salles) ?></div><div class="label">Salles renseignées</div></div>
            <div class="carte stat-card"><div class="chiffre"><?= (int)$totalBancs ?></div><div class="label">Bancs au total</div></div>
        </div>

        <div style="display:flex;gap:8px;margin-bottom:16px;">
            <a href="<?= BASE_URL ?>/logistique/index?vue=materiel" class="btn btn-sm <?= $vue === 'materiel' ? 'btn-primaire' : 'btn-outline' ?>">Matériel</a>
            <a href="<?= BASE_URL ?>/logistique/index?vue=salles" class="btn btn-sm <?= $vue === 'salles' ? 'btn-primaire' : 'btn-outline' ?>">Salles et bancs</a>
        </div>

<?php if ($vue === 'materiel'): ?>
        <div class="carte" style="margin-bottom:24px;">
            <h3><?= $editMat ? 'Modifier une sortie de matériel' : 'Nouvelle sortie de matériel' ?></h3>
            <form method="post" action="<?= BASE_URL ?>/logistique/index?vue=materiel">
                <input type="hidden" name="action" value="materiel_enregistrer">
                <input type="hidden" name="id" value="<?= (int)($editMat['id'] ?? 0) ?>">
                <div class="form-grille" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;">
                    <label>Date de retrait<input type="date" name="date_retrait" required value="<?= e($editMat['date_retrait'] ?? date('Y-m-d')) ?>"></label>
                    <label>Pris sur (personne ou lieu)<input type="text" name="source" required maxlength="190" value="<?= e($editMat['source'] ?? '') ?>" placeholder="ex. M. Koné, ou Mairie d'Anyama"></label>
                    <label>Matériel<input type="text" name="designation" required maxlength="190" list="suggestions-materiel" value="<?= e($editMat['designation'] ?? '') ?>" placeholder="ex. chaises, tables, bâches"></label>
                    <datalist id="suggestions-materiel"><?php foreach ($suggestions as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
                    <label>Quantité<input type="number" name="quantite" required min="1" max="100000" value="<?= e($editMat['quantite'] ?? '') ?>"></label>
                    <label>Observation (facultatif)<input type="text" name="observation" maxlength="255" value="<?= e($editMat['observation'] ?? '') ?>"></label>
                </div>
                <div style="margin-top:12px;display:flex;gap:8px;">
                    <button type="submit" class="btn btn-primaire"><?= $editMat ? 'Enregistrer' : 'Ajouter' ?></button>
                    <?php if ($editMat): ?><a href="<?= BASE_URL ?>/logistique/index?vue=materiel" class="btn btn-outline">Annuler</a><?php endif; ?>
                </div>
            </form>
        </div>

        <div class="table-responsive"><table class="table">
            <thead><tr><th>Date</th><th>Pris sur</th><th>Matériel</th><th>Quantité</th><th>Observation</th><th>Saisi par</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($materiels as $m): ?>
                <tr>
                    <td><?= e(date('d/m/Y', strtotime($m['date_retrait']))) ?></td>
                    <td><?= e($m['source']) ?></td>
                    <td><?= e($m['designation']) ?></td>
                    <td><strong><?= (int)$m['quantite'] ?></strong></td>
                    <td><?= e($m['observation'] ?? '') ?></td>
                    <td><?= e($m['cree_par'] ?? '') ?></td>
                    <td style="white-space:nowrap;">
                        <a href="<?= BASE_URL ?>/logistique/index?vue=materiel&amp;modifier=<?= (int)$m['id'] ?>" class="btn btn-sm btn-outline">Modifier</a>
                        <?php if ($superAdmin): ?>
                        <form method="post" action="<?= BASE_URL ?>/logistique/index?vue=materiel" style="display:inline;" onsubmit="return confirm('Supprimer cette ligne ?');">
                            <input type="hidden" name="action" value="materiel_supprimer"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                            <button class="btn btn-sm btn-danger">Supprimer</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$materiels): ?><tr><td colspan="7">Aucun matériel enregistré pour l'instant.</td></tr><?php endif; ?>
            </tbody>
        </table></div>

<?php else: ?>
        <div class="carte" style="margin-bottom:24px;">
            <h3><?= $editSalle ? 'Modifier une salle' : 'Nouvelle salle' ?></h3>
            <p class="help-text">Prenez en photo la disposition des bancs (depuis le téléphone, la photo ouvre directement la caméra).</p>
            <form method="post" enctype="multipart/form-data" action="<?= BASE_URL ?>/logistique/index?vue=salles">
                <input type="hidden" name="action" value="salle_enregistrer">
                <input type="hidden" name="id" value="<?= (int)($editSalle['id'] ?? 0) ?>">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;">
                    <label>Nom ou numéro de la salle<input type="text" name="nom_salle" required maxlength="120" value="<?= e($editSalle['nom_salle'] ?? '') ?>" placeholder="ex. Salle 3"></label>
                    <label>Nombre de bancs<input type="number" name="nombre_bancs" required min="0" max="5000" value="<?= e($editSalle['nombre_bancs'] ?? '') ?>"></label>
                    <label>Observation (facultatif)<input type="text" name="observation" maxlength="255" value="<?= e($editSalle['observation'] ?? '') ?>"></label>
                    <label>Photo de la disposition<?= $editSalle ? ' (laisser vide pour garder l’actuelle)' : '' ?>
                        <input type="file" name="disposition" accept="image/jpeg,image/png,image/webp" capture="environment" <?= $editSalle ? '' : 'required' ?>></label>
                </div>
                <div style="margin-top:12px;display:flex;gap:8px;">
                    <button type="submit" class="btn btn-primaire"><?= $editSalle ? 'Enregistrer' : 'Ajouter la salle' ?></button>
                    <?php if ($editSalle): ?><a href="<?= BASE_URL ?>/logistique/index?vue=salles" class="btn btn-outline">Annuler</a><?php endif; ?>
                </div>
            </form>
        </div>

        <div class="table-responsive"><table class="table">
            <thead><tr><th>Salle</th><th>Bancs</th><th>Disposition</th><th>Observation</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($salles as $s): ?>
                <tr>
                    <td><strong><?= e($s['nom_salle']) ?></strong></td>
                    <td><?= (int)$s['nombre_bancs'] ?></td>
                    <td><?php if (!empty($s['disposition'])): ?><a href="<?= BASE_URL ?>/uploads/photos/<?= e($s['disposition']) ?>" target="_blank" rel="noopener"><img src="<?= BASE_URL ?>/uploads/photos/<?= e($s['disposition']) ?>" alt="Disposition des bancs de la <?= e($s['nom_salle']) ?>" style="width:140px;height:90px;object-fit:cover;border-radius:8px;"></a><?php endif; ?></td>
                    <td><?= e($s['observation'] ?? '') ?></td>
                    <td style="white-space:nowrap;">
                        <a href="<?= BASE_URL ?>/logistique/index?vue=salles&amp;modifier=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline">Modifier</a>
                        <?php if ($superAdmin): ?>
                        <form method="post" action="<?= BASE_URL ?>/logistique/index?vue=salles" style="display:inline;" onsubmit="return confirm('Supprimer cette salle ?');">
                            <input type="hidden" name="action" value="salle_supprimer"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                            <button class="btn btn-sm btn-danger">Supprimer</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$salles): ?><tr><td colspan="5">Aucune salle enregistrée pour l'instant.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
<?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
