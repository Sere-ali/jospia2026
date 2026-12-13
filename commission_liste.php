<?php
/** Base d'une commission : liste de ses membres inscrits, en lecture seule, sans compte (lien signé). */
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/commissions_liens.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$lien = commissionDepuisLien($_GET['sig'] ?? '', $_GET['exp'] ?? '', $pdo);
if (isset($lien['erreur'])) {
    http_response_code(404);
    $message = $lien['erreur'] === 'expire'
        ? 'Ce lien a expiré (il est valable 24 heures). Demandez un nouveau lien à l\'administration.'
        : 'Ce lien n\'est pas valide. Demandez un nouveau lien à l\'administration.';
    die('<div style="font-family:sans-serif;padding:40px;text-align:center;color:#8a1f1f;"><h2>Lien ' . ($lien['erreur'] === 'expire' ? 'expiré' : 'invalide') . '</h2><p>' . e($message) . '</p></div>');
}
$sigle = $lien['sigle'];

$lienActuel = '/commission/' . $_GET['sig'] . '/' . $_GET['exp'];
$messages = [];
$erreursForm = [];

// Ajout et suppression de membres, limités à cette commission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'ajouter') {
        $nom = trim($_POST['nom_prenoms'] ?? '');
        $contact = numeroLocal($_POST['contact'] ?? '');
        if ($nom === '') $erreursForm[] = "Le nom et prénoms sont obligatoires.";
        if (!preg_match('/^[0-9]{10}$/', $contact)) $erreursForm[] = "Le contact doit comporter 10 chiffres.";
        if (empty($erreursForm)) {
            $dbl = $pdo->prepare("SELECT COUNT(*) FROM membres_commission WHERE contact = ? AND UPPER(commission) = ?");
            $dbl->execute([$contact, $sigle]);
            if ((int)$dbl->fetchColumn() > 0) $erreursForm[] = "Ce numéro est déjà inscrit dans cette commission.";
        }
        if (empty($erreursForm)) {
            $pdo->prepare("INSERT INTO membres_commission (nom_prenoms, commission, contact, photo, matricule) VALUES (?,?,?,?,?)")
                ->execute([$nom, $sigle, $contact, null, genererMatricule('CM')]);
            journaliser($pdo, 'Membre ajouté (lien commission)', $sigle . ' : ' . $nom);
            $messages[] = "Membre ajouté.";
        }
    } elseif ($action === 'supprimer' && estSuperAdmin()) { // suppression réservée au super administrateur
        $id = (int)($_POST['id'] ?? 0);
        $st = $pdo->prepare("SELECT id, nom_prenoms FROM membres_commission WHERE id = ? AND UPPER(commission) = ?");
        $st->execute([$id, $sigle]);
        if ($membre = $st->fetch()) {
            $pdo->prepare("DELETE FROM comptes WHERE membre_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM membres_commission WHERE id = ?")->execute([$id]);
            journaliser($pdo, 'Membre supprimé (lien commission)', $sigle . ' : ' . $membre['nom_prenoms']);
            $messages[] = "Membre supprimé.";
        }
    }
}

$st = $pdo->prepare("SELECT id, nom_prenoms, contact, matricule FROM membres_commission WHERE UPPER(commission) = ? ORDER BY nom_prenoms");
$st->execute([$sigle]);
$liste = $st->fetchAll();

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="commission_' . preg_replace('/[^A-Za-z0-9]+/', '_', $sigle) . '.csv"');
    echo "\xEF\xBB\xBF";
    $f = fopen('php://output', 'w');
    fputcsv($f, ['N°', 'Nom et prénoms', 'Contact', 'Matricule'], ';');
    foreach ($liste as $i => $m) { fputcsv($f, [$i + 1, $m['nom_prenoms'], $m['contact'], $m['matricule']], ';'); }
    exit;
}

$libelle = nomCommissionComplet($sigle);
$titrePage = 'Commission ' . $sigle;
require __DIR__ . '/includes/header.php';
?>
<section class="section"><div class="container" style="max-width:820px;">
    <div class="section-titre"><span class="eyebrow">JOSPIA 2026</span><h2>Commission <?= e($sigle) ?></h2><p><?= e($libelle) ?></p></div>
    <p class="no-print" style="text-align:center;"><?= count($liste) ?> membre(s) inscrit(s) &middot; <a href="?sig=<?= e(rawurlencode((string)$_GET['sig'])) ?>&amp;exp=<?= (int)$_GET['exp'] ?>&amp;export=1" class="btn btn-outline btn-sm">Exporter en Excel</a> <a href="#" onclick="window.print();return false;" class="btn btn-outline btn-sm">Imprimer</a></p>
    <div class="table-wrap">
        <table>
            <thead><tr><th>N°</th><th>Nom et prénoms</th><th>Contact</th><th>Matricule</th><th class="no-print"></th></tr></thead>
            <tbody>
            <?php foreach ($liste as $i => $m): ?>
                <tr><td><?= $i + 1 ?></td><td><?= e($m['nom_prenoms']) ?></td><td><?= e($m['contact']) ?></td><td><?= e($m['matricule']) ?></td>
                    <td class="no-print"><?php if (estSuperAdmin()): ?><form method="post" action="<?= e($lienActuel) ?>" onsubmit="return confirm('Supprimer ce membre de la commission ?');" style="margin:0;">
                        <input type="hidden" name="action" value="supprimer"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                        <button type="submit" class="btn btn-outline btn-sm">Supprimer</button></form><?php endif; ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$liste): ?><tr><td colspan="5" style="text-align:center;">Aucun membre inscrit pour le moment.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <h3 class="no-print" style="margin-top:28px;">Ajouter un membre</h3>
    <?php foreach ($messages as $msg): ?><div class="alert alert-succes no-print"><?= e($msg) ?></div><?php endforeach; ?>
    <?php foreach ($erreursForm as $msg): ?><div class="alert alert-erreur no-print"><?= e($msg) ?></div><?php endforeach; ?>
    <form method="post" action="<?= e($lienActuel) ?>" class="form-pro no-print" style="margin-top:10px;">
        <input type="hidden" name="action" value="ajouter">
        <div class="form-group"><label>Nom et prénoms *</label><input type="text" name="nom_prenoms" required></div>
        <div class="form-group"><label>Contact (10 chiffres) *</label><input type="text" name="contact" inputmode="numeric" maxlength="14" required></div>
        <button type="submit" class="btn btn-primaire">Ajouter le membre</button>
    </form>
</div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
