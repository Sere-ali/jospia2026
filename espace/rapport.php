<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/membres_commission.php';
exigerConnexion();
$propre = commissionPropre($pdo);
$autorisees = ($propre && (estResponsableCommission($pdo) || estAdmin())) ? [$propre] : [];
if (!$autorisees) {
    http_response_code(403);
    die('<div style="font-family:sans-serif;padding:40px;text-align:center;color:#8a1f1f;"><h2>Accès refusé</h2><p>La saisie des rapports journaliers est réservée aux responsables de commission.</p><a href="' . BASE_URL . '/index">Retour à l\'accueil</a></div>');
}
date_default_timezone_set('Africa/Abidjan');
rapportsPreparer($pdo);
$u = utilisateurCourant();
$estAdminRapport = false;
$titrePage = "Rapports journaliers";
$erreurs = []; $succes = null;

$commission = $autorisees[0];

// Membres de la commission : ajout et suppression (réservés à la commission du responsable)
$messagesMembres = []; $erreursMembres = []; $nouveauMembre = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $commission !== '' && in_array($_POST['action'] ?? '', ['membre_ajouter', 'membre_supprimer'], true)) {
    if ($_POST['action'] === 'membre_ajouter') {
        $nomM = trim($_POST['nom_prenoms'] ?? '');
        $contactM = numeroLocal($_POST['contact'] ?? '');
        if ($nomM === '') $erreursMembres[] = "Le nom et prénoms sont obligatoires.";
        if (!preg_match('/^[0-9]{10}$/', $contactM)) $erreursMembres[] = "Le contact doit contenir 10 chiffres.";
        if (empty($_FILES['photo']['name'])) $erreursMembres[] = "La photo d'identité est obligatoire.";
        if (!$erreursMembres) {
            $dblM = $pdo->prepare("SELECT COUNT(*) FROM membres_commission WHERE contact = ? AND UPPER(commission) = ?");
            $dblM->execute([$contactM, $commission]);
            if ((int)$dblM->fetchColumn() > 0) $erreursMembres[] = "Ce numéro est déjà inscrit dans la commission.";
        }
        if (!$erreursMembres) {
            $nomPhotoM = uploadPhoto($_FILES['photo']);
            if (!$nomPhotoM) {
                $erreursMembres[] = "La photo n'a pas pu être enregistrée (jpg, jpeg, png, webp - 5 Mo max).";
            } else {
                $creeM = membreCommissionCreer($pdo, $nomM, $commission, $contactM, $nomPhotoM);
                journaliser($pdo, 'Membre ajouté', $commission . ' : ' . $nomM);
                $nouveauMembre = $creeM;
                $messagesMembres[] = "Membre ajouté à la commission.";
            }
        }
    } else {
        $idM = (int)($_POST['id'] ?? 0);
        if ($idM === (int)($u['membre_id'] ?? 0)) {
            $erreursMembres[] = "Vous ne pouvez pas vous supprimer vous-même.";
        } else {
            $stM = $pdo->prepare("SELECT id, nom_prenoms FROM membres_commission WHERE id = ? AND UPPER(commission) = ?");
            $stM->execute([$idM, $commission]);
            if ($membreM = $stM->fetch()) {
                $pdo->prepare("DELETE FROM comptes WHERE membre_id = ?")->execute([$idM]);
                $pdo->prepare("DELETE FROM membres_commission WHERE id = ?")->execute([$idM]);
                journaliser($pdo, 'Membre supprimé', $commission . ' : ' . $membreM['nom_prenoms']);
                $messagesMembres[] = "Membre supprimé de la commission.";
            } else {
                $erreursMembres[] = "Membre introuvable dans cette commission.";
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $commission !== '') {
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $peutModifier = function ($r) use ($estAdminRapport, $u) { return $estAdminRapport || ((int)$r['auteur_id'] === (int)$u['id']); };
    if ($action === 'supprimer' && $id) {
        $st = $pdo->prepare("SELECT * FROM rapports_journaliers WHERE id = ? AND commission = ?"); $st->execute([$id, $commission]); $r = $st->fetch();
        if ($r && $peutModifier($r)) { $pdo->prepare("DELETE FROM rapports_journaliers WHERE id = ?")->execute([$id]); journaliser($pdo, 'Rapport supprimé', $commission . ' ' . $r['date_rapport']); $succes = "Rapport supprimé."; }
        else { $erreurs[] = "Suppression non autorisée."; }
    } elseif ($action === 'enregistrer') {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['date_rapport'] ?? '') ? $_POST['date_rapport'] : date('Y-m-d');
        $act = trim($_POST['activites'] ?? ''); $dif = trim($_POST['difficultes'] ?? ''); $pre = trim($_POST['previsions'] ?? '');
        if ($act === '') { $erreurs[] = "Décrivez les activités réalisées."; }
        if (!$erreurs) {
            if ($id) {
                $st = $pdo->prepare("SELECT * FROM rapports_journaliers WHERE id = ? AND commission = ?"); $st->execute([$id, $commission]); $r = $st->fetch();
                if ($r && $peutModifier($r)) {
                    $pdo->prepare("UPDATE rapports_journaliers SET date_rapport=?, activites=?, difficultes=?, previsions=?, updated_at=? WHERE id=?")->execute([$date, $act, $dif, $pre, date('Y-m-d H:i:s'), $id]);
                    journaliser($pdo, 'Rapport modifié', $commission . ' ' . $date); $succes = "Rapport modifié.";
                } else { $erreurs[] = "Modification non autorisée."; }
            } else {
                $pdo->prepare("INSERT INTO rapports_journaliers (commission, date_rapport, activites, difficultes, previsions, auteur_id, auteur_nom) VALUES (?,?,?,?,?,?,?)")
                    ->execute([$commission, $date, $act, $dif, $pre, $u['id'], (string)($u['nom_affiche'] ?? $u['identifiant'] ?? '')]);
                journaliser($pdo, 'Rapport journalier ajouté', $commission . ' ' . $date); $succes = "Rapport du " . date('d/m/Y', strtotime($date)) . " enregistré."; $_POST = [];
            }
        }
    }
}

$aujourdhui = date('Y-m-d');

$rapports = []; $edit = null;
if ($commission !== '') {
    $filtreDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['jour'] ?? '') ? $_GET['jour'] : '';
    $sql = "SELECT * FROM rapports_journaliers WHERE commission = ?" . ($filtreDate ? " AND date_rapport = ?" : "") . " ORDER BY date_rapport DESC, id DESC LIMIT 300";
    $st = $pdo->prepare($sql); $st->execute($filtreDate ? [$commission, $filtreDate] : [$commission]);
    $rapports = $st->fetchAll();
    if (isset($_GET['modifier'])) {
        $se = $pdo->prepare("SELECT * FROM rapports_journaliers WHERE id = ? AND commission = ?"); $se->execute([(int)$_GET['modifier'], $commission]);
        $edit = $se->fetch();
        if ($edit && !($estAdminRapport || (int)$edit['auteur_id'] === (int)$u['id'])) $edit = null;
    }
}

$stListe = $pdo->prepare("SELECT id, nom_prenoms, contact, matricule FROM membres_commission WHERE UPPER(commission) = ? ORDER BY nom_prenoms");
$stListe->execute([$commission]);
$listeMembres = $stListe->fetchAll();
require_once __DIR__ . '/../includes/header.php';
if (($u['role'] ?? '') === 'finance') require_once __DIR__ . '/../includes/finance_nav.php';
?>
<section class="section">
    <div class="container">
        <div class="section-titre"><span class="eyebrow">Espace commission</span><h2>Rapport journalier</h2></div>
        <?php foreach ($erreurs as $err): ?><div class="alert alert-erreur"><?= e($err) ?></div><?php endforeach; ?>
        <?php if ($succes): ?><div class="alert alert-succes"><?= e($succes) ?></div><?php endif; ?>


            <p class="no-print" style="margin-bottom:14px;">
                <?php if (count($autorisees) > 1): ?><?php endif; ?>
            </p>
            <h3 style="text-align:center;margin-bottom:16px;">Commission <?= e($commission) ?> <?php if (nomCommissionComplet($commission) !== $commission): ?><small style="color:var(--texte-doux);font-weight:400;">- <?= e(nomCommissionComplet($commission)) ?></small><?php endif; ?></h3>

            <form method="post" id="formulaire" class="carte form-pro" style="margin-bottom:22px;" <?= $edit ? 'data-no-ajax' : 'data-ajax' ?>>
                <input type="hidden" name="action" value="enregistrer">
                <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
                <h3><?= $edit ? 'Modifier le rapport' : 'Nouveau rapport' ?></h3>
                <div class="form-group"><label>Date du rapport</label>
                    <input type="date" name="date_rapport" required value="<?= e($edit['date_rapport'] ?? $aujourdhui) ?>" style="max-width:220px;"></div>
                <div class="form-group"><label>Activités réalisées <span class="req">*</span></label>
                    <textarea name="activites" rows="5" required placeholder="Ce qui a été fait aujourd'hui..."><?= e($edit['activites'] ?? '') ?></textarea></div>
                <div class="form-group"><label>Difficultés rencontrées</label>
                    <textarea name="difficultes" rows="3" placeholder="Problèmes, manques, incidents..."><?= e($edit['difficultes'] ?? '') ?></textarea></div>
                <div class="form-group"><label>Prévisions / besoins pour demain</label>
                    <textarea name="previsions" rows="3" placeholder="Ce qui est prévu, matériel ou aide nécessaire..."><?= e($edit['previsions'] ?? '') ?></textarea></div>
                <button class="btn btn-primaire"><?= $edit ? 'Enregistrer les modifications' : 'Déposer le rapport' ?></button>
                <?php if ($edit): ?><a href="?x=1" class="btn btn-outline">Annuler</a><?php endif; ?>
            </form>

            <form method="get" class="no-print" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
                                <input type="date" name="jour" value="<?= e($filtreDate) ?>" onchange="this.form.submit()" style="max-width:200px;">
                <?php if ($filtreDate): ?><a href="?x=1" class="btn btn-outline btn-sm">Tous les jours</a><?php endif; ?>
            </form>

            <div data-live="rapports">
                <?php foreach ($rapports as $r): $mien = $estAdminRapport || (int)$r['auteur_id'] === (int)$u['id'];
                    $act = '';
                    if ($mien) $act = '<a href="?modifier=' . (int)$r['id'] . '#formulaire" class="btn btn-primaire btn-sm">Modifier ce rapport</a>'
                        . '<form method="post" onsubmit="return confirm(\'Supprimer ce rapport ?\');" style="display:inline;"><input type="hidden" name="action" value="supprimer"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><button class="btn btn-sm btn-danger">Supprimer</button></form>';
                    echo lettreRapportHtml($r, $act);
                endforeach; ?>
                <?php if (!$rapports): ?><div class="carte" style="text-align:center;color:var(--texte-doux);">Aucun rapport pour le moment.</div><?php endif; ?>
            </div>
    </div>

        <div class="carte" style="margin-top:24px;">
            <h3>Membres de la commission <?= e($commission) ?> (<?= count($listeMembres) ?>)</h3>
            <?php foreach ($messagesMembres as $msg): ?><div class="alert alert-succes"><?= e($msg) ?></div><?php endforeach; ?>
            <?php foreach ($erreursMembres as $msg): ?><div class="alert alert-erreur"><?= e($msg) ?></div><?php endforeach; ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>N°</th><th>Nom et prénoms</th><th>Contact</th><th>Matricule</th><th class="no-print"></th></tr></thead>
                    <tbody>
                    <?php foreach ($listeMembres as $i => $m): ?>
                        <tr><td><?= $i + 1 ?></td><td><?= e($m['nom_prenoms']) ?></td><td><?= e($m['contact']) ?></td><td><?= e($m['matricule']) ?></td>
                            <td class="no-print"><?php if ((int)$m['id'] !== (int)($u['membre_id'] ?? 0)): ?>
                                <form method="post" onsubmit="return confirm('Supprimer ce membre de la commission ?');" style="margin:0;">
                                    <input type="hidden" name="action" value="membre_supprimer"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm">Supprimer</button>
                                </form>
                            <?php endif; ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$listeMembres): ?><tr><td colspan="5" style="text-align:center;">Aucun membre pour le moment.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <h3 style="margin-top:20px;">Ajouter un membre</h3>
            <p class="form-intro">Commission : <strong><?= e($commission) ?></strong>. Les champs marqués <span class="req">*</span> sont obligatoires.</p>
            <?php if ($nouveauMembre): ?>
                <div class="carte" style="margin-bottom:16px;">
                    <h3>Identifiants du nouveau membre</h3>
                    <p class="mono"><strong>Matricule :</strong> <?= e($nouveauMembre['matricule']) ?><br>
                       <strong>Identifiant (son numéro, sans 225) :</strong> <?= e($nouveauMembre['id']) ?><br>
                       <strong>Mot de passe :</strong> <?= e($nouveauMembre['mdp']) ?></p>
                    <p>Transmettez-les au membre : ils ne seront plus affichés après sa première connexion.</p>
                </div>
            <?php endif; ?>
            <form method="post" enctype="multipart/form-data" novalidate class="form-pro" style="margin-top:8px;">
                <input type="hidden" name="action" value="membre_ajouter">
                <div class="form-group"><label>Nom et prénoms <span class="req">*</span></label><input type="text" name="nom_prenoms" required></div>
                <div class="form-group"><label>Contact (téléphone) <span class="req">*</span></label><input type="tel" name="contact" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" required placeholder="Ex : 0700000000"></div>
                <div class="form-group"><label>Photo d'identité <span class="req">*</span></label><input type="file" name="photo" accept="image/*" required><div class="help-text">Format jpg/png/webp, 5 Mo max.</div></div>
                <button type="submit" class="btn btn-primaire">Valider l'inscription du membre</button>
            </form>
        </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
