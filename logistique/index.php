<?php
require_once __DIR__ . '/../includes/init.php';
exigerLogistique();
date_default_timezone_set('Africa/Abidjan');
require_once __DIR__ . '/../includes/logistique.php';
logistiquePreparer($pdo);

$u = utilisateurCourant();
$auteur = $u['nom_affiche'] ?: $u['identifiant'];
$superAdmin = estSuperAdmin();
$vues = ['materiel', 'salles', 'dortoirs'];
$vue = in_array($_GET['vue'] ?? '', $vues, true) ? $_GET['vue'] : 'materiel';
$erreurs = [];
$verbeDate = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'materiel_enregistrer') {
        $date = trim($_POST['date_retrait'] ?? '');
        $source = trim($_POST['source'] ?? '');
        $designation = trim($_POST['designation'] ?? '');
        $quantite = trim($_POST['quantite'] ?? '');
        $observation = trim($_POST['observation'] ?? '');
        if (!$verbeDate($date)) $erreurs[] = "Date de collecte invalide.";
        if ($source === '' || mb_strlen($source) > 190) $erreurs[] = "Indiquez auprès de qui ou de quel lieu le matériel a été collecté (190 caractères au maximum).";
        if ($designation === '' || mb_strlen($designation) > 190) $erreurs[] = "Indiquez le matériel (190 caractères au maximum).";
        if (!ctype_digit($quantite) || (int)$quantite < 1 || (int)$quantite > 100000) $erreurs[] = "La quantité doit être un nombre entier supérieur à 0.";
        if (!$erreurs) {
            $obs = $observation !== '' ? mb_substr($observation, 0, 255) : null;
            if ($id > 0) {
                $pdo->prepare("UPDATE logistique_materiel SET date_retrait=?, source=?, designation=?, quantite=?, observation=? WHERE id=?")
                    ->execute([$date, $source, $designation, (int)$quantite, $obs, $id]);
                $_SESSION['logi_flash'] = 'Ligne modifiée.';
            } else {
                $pdo->prepare("INSERT INTO logistique_materiel (date_retrait, source, designation, quantite, observation, cree_par) VALUES (?,?,?,?,?,?)")
                    ->execute([$date, $source, $designation, (int)$quantite, $obs, $auteur]);
                $_SESSION['logi_flash'] = 'Matériel collecté enregistré.';
            }
            redirect('/logistique/index?vue=materiel');
        }
        $vue = 'materiel';
    }

    if ($action === 'materiel_restituer' && $id > 0) {
        $dateRest = trim($_POST['date_restitution'] ?? '');
        $restitueA = trim($_POST['restitue_a'] ?? '');
        if (!$verbeDate($dateRest)) $erreurs[] = "Date de restitution invalide.";
        if ($restitueA === '' || mb_strlen($restitueA) > 190) $erreurs[] = "Indiquez à qui ou à quel lieu le matériel a été rendu.";
        if (!$erreurs) {
            $pdo->prepare("UPDATE logistique_materiel SET date_restitution=?, restitue_a=? WHERE id=?")->execute([$dateRest, $restitueA, $id]);
            $_SESSION['logi_flash'] = 'Restitution enregistrée.';
            redirect('/logistique/index?vue=materiel');
        }
        $vue = 'materiel';
    }

    if ($action === 'materiel_supprimer' && $superAdmin && $id > 0) {
        $pdo->prepare("DELETE FROM logistique_materiel WHERE id = ?")->execute([$id]);
        $_SESSION['logi_flash'] = 'Ligne supprimée.';
        redirect('/logistique/index?vue=materiel');
    }

    if ($action === 'salle_enregistrer') {
        $nomSalle = trim($_POST['nom_salle'] ?? '');
        $batiment = trim($_POST['batiment'] ?? '');
        $bancs = trim($_POST['nombre_bancs'] ?? '');
        $observation = trim($_POST['observation'] ?? '');
        $affectation = trim($_POST['affectation'] ?? '');
        $nomsDortoirs = $pdo->query("SELECT nom FROM dortoirs")->fetchAll(PDO::FETCH_COLUMN);
        $affectationsPossibles = array_merge([''], ['Salle de cours (frères)', 'Salle de cours (sœurs)', 'Autre'], array_map(fn($c) => 'Bureau : ' . $c, listeCommissions()), array_map(fn($d) => 'Dortoir : ' . $d, $nomsDortoirs));
        if (!in_array($affectation, $affectationsPossibles, true)) $erreurs[] = "Affectation inconnue.";
        if ($affectation !== '' && $affectation !== 'Autre' && in_array($affectation, $affectationsPossibles, true)) {
            // Un dortoir ou un bureau de commission a une seule salle ; 4 salles de cours par groupe (frères ou sœurs).
            $st = $pdo->prepare("SELECT nom_salle FROM logistique_salles WHERE affectation = ? AND id <> ? LIMIT 1");
            $st->execute([$affectation, $id]);
            $deja = $st->fetchColumn();
            if (strpos($affectation, 'Salle de cours') === 0) {
                $st = $pdo->prepare("SELECT COUNT(*) FROM logistique_salles WHERE affectation = ? AND id <> ?");
                $st->execute([$affectation, $id]);
                if ((int)$st->fetchColumn() >= 4) $erreurs[] = "Les 4 salles de cours « " . $affectation . " » sont déjà données.";
            } elseif ($deja !== false) {
                $erreurs[] = "« " . substr($affectation, strpos($affectation, ':') !== false ? strpos($affectation, ':') + 2 : 0) . " » est déjà donné à la salle " . $deja . ".";
            }
        }
        if ($nomSalle === '' || mb_strlen($nomSalle) > 120) $erreurs[] = "Indiquez le nom ou le numéro de la salle.";
        if (mb_strlen($batiment) > 120) $erreurs[] = "Nom du bâtiment trop long (120 caractères au maximum).";
        $batiment = $batiment !== '' ? $batiment : null;
        if (!ctype_digit($bancs) || (int)$bancs > 5000) $erreurs[] = "Le nombre de bancs doit être un nombre entier positif.";
        $nomPhoto = null;
        if (isset($_FILES['disposition']) && ($_FILES['disposition']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $nomPhoto = logistiqueEnregistrerPhoto($pdo, $_FILES['disposition']);
            if ($nomPhoto === null) $erreurs[] = "Photo refusée : JPG, PNG ou WEBP, 8 Mo maximum.";
        }
        if ($id === 0 && $nomPhoto === null) $erreurs[] = "Ajoutez la photo de la disposition des bancs.";
        if (!$erreurs) {
            $obs = $observation !== '' ? mb_substr($observation, 0, 255) : null;
            $aff = $affectation !== '' ? $affectation : null;
            if ($id > 0) {
                if ($nomPhoto !== null) {
                    $pdo->prepare("UPDATE logistique_salles SET batiment=?, nom_salle=?, nombre_bancs=?, observation=?, affectation=?, disposition=? WHERE id=?")
                        ->execute([$batiment, $nomSalle, (int)$bancs, $obs, $aff, $nomPhoto, $id]);
                } else {
                    $pdo->prepare("UPDATE logistique_salles SET batiment=?, nom_salle=?, nombre_bancs=?, observation=?, affectation=? WHERE id=?")
                        ->execute([$batiment, $nomSalle, (int)$bancs, $obs, $aff, $id]);
                }
                $_SESSION['logi_flash'] = 'Salle modifiée.';
            } else {
                $pdo->prepare("INSERT INTO logistique_salles (batiment, nom_salle, nombre_bancs, observation, affectation, disposition, cree_par) VALUES (?,?,?,?,?,?,?)")
                    ->execute([$batiment, $nomSalle, (int)$bancs, $obs, $aff, $nomPhoto, $auteur]);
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
    } elseif ($vue === 'salles') {
        $st = $pdo->prepare("SELECT * FROM logistique_salles WHERE id = ?"); $st->execute([$idEdit]); $editSalle = $st->fetch() ?: null;
    }
}

$materiels = $pdo->query("SELECT * FROM logistique_materiel ORDER BY date_retrait DESC, id DESC")->fetchAll();
$materielARendre = array_sum(array_map(fn($m) => empty($m['date_restitution']) ? (int)$m['quantite'] : 0, $materiels));
$salles = $pdo->query("SELECT * FROM logistique_salles ORDER BY nom_salle ASC, id ASC")->fetchAll();
$suggestions = $pdo->query("SELECT DISTINCT designation FROM logistique_materiel ORDER BY designation")->fetchAll(PDO::FETCH_COLUMN);
$totalBancs = array_sum(array_column($salles, 'nombre_bancs'));
$sallesAffectees = count(array_filter($salles, fn($s) => !empty($s['affectation'])));
$commissions = listeCommissions();
$dortoirs = $pdo->query("SELECT nom, genre, capacite, occupation FROM dortoirs ORDER BY genre, nom")->fetchAll();
$sallesDortoir = [];
foreach ($salles as $s) {
    if (is_string($s['affectation']) && strpos($s['affectation'], 'Dortoir : ') === 0) {
        $sallesDortoir[substr($s['affectation'], 10)][] = salleLibelle($s);
    }
}

$titrePage = "Commission Logistique";
require_once __DIR__ . '/../includes/header.php';
?>
<section class="section">
    <div class="container">
        <div class="section-titre"><span class="eyebrow">Commission logistique</span><h2>Matériel, salles et dortoirs du camp</h2></div>

        <?php if ($flash): ?><div class="alert alert-info"><?= e($flash) ?></div><?php endif; ?>
        <?php foreach ($erreurs as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>

        <div class="stats-ligne" style="display:flex;gap:16px;flex-wrap:wrap;margin:16px 0;">
            <div class="carte stat-card"><div class="chiffre"><?= (int)$materielARendre ?></div><div class="label">Pièces à restituer</div></div>
            <div class="carte stat-card"><div class="chiffre"><?= count($salles) ?></div><div class="label">Salles renseignées</div></div>
            <div class="carte stat-card"><div class="chiffre"><?= (int)$sallesAffectees ?></div><div class="label">Salles affectées</div></div>
            <div class="carte stat-card"><div class="chiffre"><?= (int)$totalBancs ?></div><div class="label">Bancs au total</div></div>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">
            <a href="<?= BASE_URL ?>/logistique/index?vue=materiel" class="btn btn-sm <?= $vue === 'materiel' ? 'btn-primaire' : 'btn-outline' ?>">Matériel collecté</a>
            <a href="<?= BASE_URL ?>/logistique/index?vue=salles" class="btn btn-sm <?= $vue === 'salles' ? 'btn-primaire' : 'btn-outline' ?>">Salles et affectations</a>
            <a href="<?= BASE_URL ?>/logistique/index?vue=dortoirs" class="btn btn-sm <?= $vue === 'dortoirs' ? 'btn-primaire' : 'btn-outline' ?>">Dortoirs des séminaristes</a>
        </div>

<?php if ($vue === 'materiel'): ?>
        <p class="help-text" style="margin-bottom:12px;">Matériel reçu de partenaires ou de personnes de bonne volonté pour le camp, à rendre à la fin du séminaire.</p>
        <details class="carte panneau-formulaire" style="margin-bottom:24px;" <?= ($editMat || $erreurs) ? 'open' : '' ?>>
            <summary class="btn btn-primaire">+ Nouvelle collecte de matériel</summary>
            <h3 style="margin-top:16px;"><?= $editMat ? 'Modifier une collecte' : 'Nouvelle collecte de matériel' ?></h3>
            <form method="post" action="<?= BASE_URL ?>/logistique/index?vue=materiel">
                <input type="hidden" name="action" value="materiel_enregistrer">
                <input type="hidden" name="id" value="<?= (int)($editMat['id'] ?? 0) ?>">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;">
                    <label>Date de collecte<input type="date" name="date_retrait" required value="<?= e($editMat['date_retrait'] ?? date('Y-m-d')) ?>"></label>
                    <label>Collecté auprès de (partenaire, personne ou lieu)<input type="text" name="source" required maxlength="190" value="<?= e($editMat['source'] ?? '') ?>" placeholder="ex. Mairie d'Anyama, M. Koné"></label>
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
        </details>

        <div class="table-responsive"><table class="table">
            <thead><tr><th>Collecté le</th><th>Auprès de</th><th>Matériel</th><th>Quantité</th><th>Restitution</th><th>Observation</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($materiels as $m): $rendu = !empty($m['date_restitution']); ?>
                <tr>
                    <td><?= e(date('d/m/Y', strtotime($m['date_retrait']))) ?></td>
                    <td><?= e($m['source']) ?></td>
                    <td><?= e($m['designation']) ?></td>
                    <td><strong><?= (int)$m['quantite'] ?></strong></td>
                    <td>
                        <?php if ($rendu): ?>
                            Restitué le <?= e(date('d/m/Y', strtotime($m['date_restitution']))) ?><br><small>à <?= e($m['restitue_a']) ?></small>
                        <?php else: ?>
                            <form method="post" action="<?= BASE_URL ?>/logistique/index?vue=materiel" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
                                <input type="hidden" name="action" value="materiel_restituer"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                <input type="date" name="date_restitution" required value="<?= date('Y-m-d') ?>">
                                <input type="text" name="restitue_a" required maxlength="190" placeholder="Rendu à" style="min-width:160px;">
                                <button class="btn btn-sm btn-primaire">Marquer restitué</button>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td><?= e($m['observation'] ?? '') ?></td>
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
            <?php if (!$materiels): ?><tr><td colspan="7">Aucun matériel collecté pour l'instant.</td></tr><?php endif; ?>
            </tbody>
        </table></div>

<?php elseif ($vue === 'salles'): ?>
        <details class="carte panneau-formulaire" style="margin-bottom:24px;" <?= ($editSalle || $erreurs) ? 'open' : '' ?>>
            <summary class="btn btn-primaire">+ Nouvelle salle</summary>
            <h3 style="margin-top:16px;"><?= $editSalle ? 'Modifier une salle' : 'Nouvelle salle' ?></h3>
            <p class="help-text">Photographiez la disposition des bancs : depuis le téléphone, la photo ouvre directement la caméra.</p>
            <form method="post" enctype="multipart/form-data" action="<?= BASE_URL ?>/logistique/index?vue=salles">
                <input type="hidden" name="action" value="salle_enregistrer">
                <input type="hidden" name="id" value="<?= (int)($editSalle['id'] ?? 0) ?>">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;">
                    <label>Bâtiment (facultatif)<input type="text" name="batiment" maxlength="120" value="<?= e($editSalle['batiment'] ?? '') ?>" placeholder="ex. Bâtiment A"></label>
                    <label>Nom ou numéro de la salle<input type="text" name="nom_salle" required maxlength="120" value="<?= e($editSalle['nom_salle'] ?? '') ?>" placeholder="ex. Salle 2 ou Salle C"></label>
                    <label>Nombre de bancs<input type="number" name="nombre_bancs" required min="0" max="5000" value="<?= e($editSalle['nombre_bancs'] ?? '') ?>"></label>
                    <label>Type de salle
                        <select name="affectation">
                            <option value="">— non déterminé —</option>
                            <option value="Salle de cours (frères)" <?= ($editSalle['affectation'] ?? '') === 'Salle de cours (frères)' ? 'selected' : '' ?>>Salle de cours (frères)</option>
                            <option value="Salle de cours (sœurs)" <?= ($editSalle['affectation'] ?? '') === 'Salle de cours (sœurs)' ? 'selected' : '' ?>>Salle de cours (sœurs)</option>
                            <optgroup label="Dortoir (bancs déplacés)">
                                <?php foreach ($dortoirs as $d): $val = 'Dortoir : ' . $d['nom']; ?>
                                    <option value="<?= e($val) ?>" <?= ($editSalle['affectation'] ?? '') === $val ? 'selected' : '' ?>><?= e($d['nom']) ?> (<?= e($d['genre']) ?>)</option>
                                <?php endforeach; ?>
                            </optgroup>
                            <optgroup label="Bureau d’une commission">
                                <?php foreach ($commissions as $c): $val = 'Bureau : ' . $c; ?>
                                    <option value="<?= e($val) ?>" <?= ($editSalle['affectation'] ?? '') === $val ? 'selected' : '' ?>><?= e($c) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                            <option value="Autre" <?= ($editSalle['affectation'] ?? '') === 'Autre' ? 'selected' : '' ?>>Autre</option>
                        </select></label>
                    <label>Observation (facultatif)<input type="text" name="observation" maxlength="255" value="<?= e($editSalle['observation'] ?? '') ?>"></label>
                    <label>Photo de la disposition<?= $editSalle ? ' (laisser vide pour garder l’actuelle)' : '' ?>
                        <input type="file" name="disposition" accept="image/jpeg,image/png,image/webp" capture="environment" <?= $editSalle ? '' : 'required' ?>></label>
                </div>
                <div style="margin-top:12px;display:flex;gap:8px;">
                    <button type="submit" class="btn btn-primaire"><?= $editSalle ? 'Enregistrer' : 'Ajouter la salle' ?></button>
                    <?php if ($editSalle): ?><a href="<?= BASE_URL ?>/logistique/index?vue=salles" class="btn btn-outline">Annuler</a><?php endif; ?>
                </div>
            </form>
        </details>

        <div class="table-responsive"><table class="table">
            <thead><tr><th>Salle</th><th>Affectée à</th><th>Bancs</th><th>Disposition</th><th>Observation</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($salles as $s): ?>
                <tr>
                    <td><strong><?= e(salleLibelle($s)) ?></strong></td>
                    <td><?= $s['affectation'] ? e($s['affectation']) : '<span style="color:var(--texte-doux);">non déterminé</span>' ?></td>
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
            <?php if (!$salles): ?><tr><td colspan="6">Aucune salle enregistrée pour l'instant.</td></tr><?php endif; ?>
            </tbody>
        </table></div>

<?php else: ?>
        <p class="help-text" style="margin-bottom:12px;">Les dortoirs sont connus et les séminaristes y sont placés automatiquement. La commission logistique indique seulement la salle physique qui correspond à chaque dortoir (depuis « Salles et affectations », type « Dortoir »).</p>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Dortoir</th><th>Genre</th><th>Occupation (automatique)</th><th>Salle donnée</th></tr></thead>
            <tbody>
            <?php foreach ($dortoirs as $d): ?>
                <tr>
                    <td><strong><?= e($d['nom']) ?></strong></td>
                    <td><?= e($d['genre']) ?></td>
                    <td><?= (int)$d['occupation'] ?> / <?= (int)$d['capacite'] ?></td>
                    <td><?= !empty($sallesDortoir[$d['nom']]) ? e(implode(', ', $sallesDortoir[$d['nom']])) : '<span style="color:var(--texte-doux);">pas encore de salle</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$dortoirs): ?><tr><td colspan="4">Aucun dortoir enregistré.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
<?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
