<?php
/**
 * Détourage des photos déjà enregistrées (séminaristes et membres de commission) : fond retiré,
 * remplacé par un fond gris neutre. Traitement par petits lots pour rester sous la limite de temps.
 * Les nouvelles photos sont détourées automatiquement à l'envoi (uploadPhoto).
 */
require_once __DIR__ . '/../includes/init.php';
exigerRole(['superadmin']);

const LOT_DETOURAGE = 6;

$pdo->exec("CREATE TABLE IF NOT EXISTS photos_detourees (
    nom VARCHAR(255) NOT NULL PRIMARY KEY,
    statut VARCHAR(10) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Toutes les photos référencées par les séminaristes et les membres de commission
$toutes = [];
foreach (['seminaristes', 'membres_commission'] as $table) {
    foreach ($pdo->query("SELECT DISTINCT photo FROM $table WHERE photo IS NOT NULL AND photo <> ''")->fetchAll(PDO::FETCH_COLUMN) as $nom) {
        if (preg_match('/^[A-Za-z0-9._-]{1,120}$/', $nom)) $toutes[$nom] = true;
    }
}
$toutes = array_keys($toutes);

$traitees = [];
foreach ($pdo->query("SELECT nom, statut FROM photos_detourees")->fetchAll() as $r) { $traitees[$r['nom']] = $r['statut']; }

$enAttente = array_values(array_filter($toutes, fn($n) => !isset($traitees[$n])));
$nbEchecs = count(array_filter($traitees, fn($s) => $s === 'echec'));
$nbOk = count(array_filter($traitees, fn($s) => $s === 'ok'));

$resultat = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lancer'])) {
    $lot = array_slice($enAttente, 0, LOT_DETOURAGE);
    $ok = 0; $echecs = 0;
    foreach ($lot as $nom) {
        $chemin = __DIR__ . '/../uploads/photos/' . $nom;
        $ext = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
        if (!is_file($chemin)) {
            // Fichier absent du disque (redéploiement) : on le restaure depuis la copie en base
            $octets = photoOctets($pdo, $nom);
            if ($octets) { @file_put_contents($chemin, $octets); }
        }
        $reussi = is_file($chemin) && photoDetourer($chemin, $ext);
        if ($reussi) {
            photoSauvegarderEnBase($nom, $chemin, $ext);
            $ok++;
        } else {
            $echecs++;
        }
        $st = $pdo->prepare("INSERT INTO photos_detourees (nom, statut) VALUES (?, ?) ON DUPLICATE KEY UPDATE statut = VALUES(statut)");
        $st->execute([$nom, $reussi ? 'ok' : 'echec']);
    }
    $resultat = ['ok' => $ok, 'echecs' => $echecs];
    // Recalcul après le lot
    $traitees = [];
    foreach ($pdo->query("SELECT nom, statut FROM photos_detourees")->fetchAll() as $r) { $traitees[$r['nom']] = $r['statut']; }
    $enAttente = array_values(array_filter($toutes, fn($n) => !isset($traitees[$n])));
    $nbEchecs = count(array_filter($traitees, fn($s) => $s === 'echec'));
    $nbOk = count(array_filter($traitees, fn($s) => $s === 'ok'));
}

$titrePage = 'Détourer les photos';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
?>
<div class="section-titre">
    <span class="eyebrow">Photos</span>
    <h2>Détourer les photos existantes</h2>
    <p>Retire l'arrière-plan de chaque photo et le remplace par un fond gris neutre. Les nouvelles photos sont traitées automatiquement à l'envoi.</p>
</div>

<?php if ($resultat !== null): ?>
    <div class="alert alert-info">Lot traité : <?= (int)$resultat['ok'] ?> photo(s) détourée(s), <?= (int)$resultat['echecs'] ?> échec(s).</div>
<?php endif; ?>

<div class="card" style="padding:18px;">
    <p><strong><?= count($toutes) ?></strong> photo(s) au total · <strong><?= $nbOk ?></strong> détourée(s) · <strong><?= $nbEchecs ?></strong> en échec · <strong><?= count($enAttente) ?></strong> à traiter</p>
    <?php if ($enAttente): ?>
        <form method="post">
            <input type="hidden" name="lancer" value="1">
            <button type="submit" class="btn btn-primaire">Détourer <?= min(LOT_DETOURAGE, count($enAttente)) ?> photo(s)</button>
        </form>
        <p class="help-text" style="margin-top:10px;">Traitement par lots de <?= LOT_DETOURAGE ?> photos (environ 5 secondes par photo). Relancez tant qu'il reste des photos à traiter.</p>
    <?php else: ?>
        <div class="alert alert-info">Toutes les photos ont été traitées.</div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
