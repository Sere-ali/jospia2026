<?php
/** Base de données de la commission : liste des membres, ajout et suppression (responsables uniquement). */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/membres_commission.php';
exigerConnexion();
$commission = commissionPropre($pdo);
if (!$commission || !estResponsableCommission($pdo)) {
    http_response_code(403);
    die('<div style="font-family:sans-serif;padding:40px;text-align:center;color:#8a1f1f;"><h2>Accès refusé</h2><p>La base de données est réservée aux responsables de commission.</p><a href="' . BASE_URL . '/espace/fiche">Retour à mon espace</a></div>');
}
$u = utilisateurCourant();
$titrePage = 'Base de données commission ' . $commission;
$messages = []; $erreurs = []; $nouveauMembre = null;
$vue = ($_GET['vue'] ?? '') === 'ajouter' ? 'ajouter' : 'liste';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'membre_ajouter') {
        $nomM = trim($_POST['nom_prenoms'] ?? '');
        $contactM = numeroLocal($_POST['contact'] ?? '');
        if ($nomM === '') $erreurs[] = "Le nom et prénoms sont obligatoires.";
        if (!preg_match('/^[0-9]{10}$/', $contactM)) $erreurs[] = "Le contact doit contenir 10 chiffres.";
        if (empty($_FILES['photo']['name'])) $erreurs[] = "La photo d'identité est obligatoire.";
        if (!$erreurs) {
            $dblM = $pdo->prepare("SELECT COUNT(*) FROM membres_commission WHERE contact = ? AND UPPER(commission) = ?");
            $dblM->execute([$contactM, $commission]);
            if ((int)$dblM->fetchColumn() > 0) $erreurs[] = "Ce numéro est déjà inscrit dans la commission.";
        }
        if (!$erreurs) {
            $nomPhotoM = uploadPhoto($_FILES['photo']);
            if (!$nomPhotoM) {
                $erreurs[] = "La photo n'a pas pu être enregistrée (jpg, jpeg, png, webp - 5 Mo max).";
            } else {
                $nouveauMembre = membreCommissionCreer($pdo, $nomM, $commission, $contactM, $nomPhotoM);
                journaliser($pdo, 'Membre ajouté', $commission . ' : ' . $nomM);
                $messages[] = "Membre ajouté à la commission.";
            }
        }
    } elseif ($action === 'membre_supprimer' && estSuperAdmin()) { // suppression réservée au super administrateur
        $idM = (int)($_POST['id'] ?? 0);
        if ($idM === (int)($u['membre_id'] ?? 0)) {
            $erreurs[] = "Vous ne pouvez pas vous supprimer vous-même.";
        } else {
            $stM = $pdo->prepare("SELECT id, nom_prenoms FROM membres_commission WHERE id = ? AND UPPER(commission) = ?");
            $stM->execute([$idM, $commission]);
            if ($membreM = $stM->fetch()) {
                $pdo->prepare("DELETE FROM comptes WHERE membre_id = ?")->execute([$idM]);
                $pdo->prepare("DELETE FROM membres_commission WHERE id = ?")->execute([$idM]);
                journaliser($pdo, 'Membre supprimé', $commission . ' : ' . $membreM['nom_prenoms']);
                $messages[] = "Membre supprimé de la commission.";
            } else {
                $erreurs[] = "Membre introuvable dans cette commission.";
            }
        }
    }
}

$stListe = $pdo->prepare("SELECT id, nom_prenoms, contact, matricule FROM membres_commission WHERE UPPER(commission) = ? ORDER BY nom_prenoms");
$stListe->execute([$commission]);
$listeMembres = $stListe->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<section class="section">
    <div class="container" style="max-width:900px;">
        <div class="section-titre"><span class="eyebrow">Espace commission</span><h2>Base de données commission <?= e($commission) ?></h2>
            <p><?= count($listeMembres) ?> membre(s) inscrit(s)</p></div>
        <?php foreach ($messages as $msg): ?><div class="alert alert-succes"><?= e($msg) ?></div><?php endforeach; ?>
        <?php foreach ($erreurs as $msg): ?><div class="alert alert-erreur"><?= e($msg) ?></div><?php endforeach; ?>
        <?php if ($nouveauMembre): ?>
            <div class="carte" style="margin-bottom:16px;">
                <h3>Identifiants du nouveau membre</h3>
                <p class="mono"><strong>Matricule :</strong> <?= e($nouveauMembre['matricule']) ?><br>
                   <strong>Identifiant (son numéro, sans 225) :</strong> <?= e($nouveauMembre['id']) ?><br>
                   <strong>Mot de passe :</strong> <?= e($nouveauMembre['mdp']) ?></p>
                <p>Transmettez-les au membre : ils ne seront plus affichés après sa première connexion.</p>
            </div>
        <?php endif; ?>

        <div class="no-print" style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center;margin:18px 0;">
            <a href="?vue=liste" class="btn <?= $vue === 'liste' ? 'btn-primaire' : 'btn-outline' ?>">Liste des membres</a>
            <a href="?vue=ajouter" class="btn <?= $vue === 'ajouter' ? 'btn-primaire' : 'btn-outline' ?>">Ajouter un membre</a>
        </div>

        <?php if ($vue === 'liste'): ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>N°</th><th>Nom et prénoms</th><th>Contact</th><th>Matricule</th><th class="no-print"></th></tr></thead>
                <tbody>
                <?php foreach ($listeMembres as $i => $m): ?>
                    <tr><td><?= $i + 1 ?></td><td><?= e($m['nom_prenoms']) ?></td><td><?= e($m['contact']) ?></td><td><?= e($m['matricule']) ?></td>
                        <td class="no-print"><?php if (estSuperAdmin() && (int)$m['id'] !== (int)($u['membre_id'] ?? 0)): ?>
                            <form method="post" action="?vue=liste" onsubmit="return confirm('Supprimer ce membre de la commission ?');" style="margin:0;">
                                <input type="hidden" name="action" value="membre_supprimer"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                <button type="submit" class="btn btn-outline btn-sm">Supprimer</button>
                            </form>
                        <?php endif; ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$listeMembres): ?><tr><td colspan="5" style="text-align:center;">Aucun membre pour le moment.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="carte" style="margin-top:8px;">
            <h3>Ajouter un membre</h3>
            <p class="form-intro">Les champs marqués <span class="req">*</span> sont obligatoires.</p>
            <form method="post" action="?vue=ajouter" enctype="multipart/form-data" novalidate class="form-pro" style="margin-top:8px;">
                <input type="hidden" name="action" value="membre_ajouter">
                <div class="form-group"><label>Nom et prénoms <span class="req">*</span></label><input type="text" name="nom_prenoms" required></div>
                <div class="form-group"><label>Contact (téléphone) <span class="req">*</span></label><input type="tel" name="contact" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" required placeholder="Ex : 0700000000"></div>
                <div class="form-group"><label>Photo d'identité <span class="req">*</span></label><input type="file" name="photo" accept="image/*" required><div class="help-text">Format jpg/png/webp, 5 Mo max.</div></div>
                <button type="submit" class="btn btn-primaire">Valider l'inscription du membre</button>
            </form>
        </div>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
