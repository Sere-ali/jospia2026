<?php
/**
 * Détourage des photos déjà enregistrées (séminaristes et membres de commission) : fond retiré,
 * remplacé par un fond gris neutre. Traitement par petits lots pour rester sous la limite de temps.
 * Les nouvelles photos sont détourées automatiquement à l'envoi (uploadPhoto).
 */
require_once __DIR__ . '/../includes/init.php';
exigerRole(['superadmin']);

const LOT_DETOURAGE = 6;

photosDetoureesPreparer($pdo);
$stats = function () use ($pdo) {
    $t = $pdo->query("SELECT statut, COUNT(*) c FROM photos_detourees GROUP BY statut")->fetchAll(PDO::FETCH_KEY_PAIR);
    return ['ok' => (int)($t['ok'] ?? 0), 'echec' => (int)($t['echec'] ?? 0)];
};

$resultat = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lancer'])) {
    $lot = array_slice(photosEnAttenteDetourage($pdo), 0, LOT_DETOURAGE);
    $ok = 0; $echecs = 0;
    foreach ($lot as $nom) { photoDetourerExistante($pdo, $nom) ? $ok++ : $echecs++; }
    $resultat = ['ok' => $ok, 'echecs' => $echecs];
}
$enAttente = photosEnAttenteDetourage($pdo);
$s = $stats();
$nbOk = $s['ok']; $nbEchecs = $s['echec'];
$toutes = count($enAttente) + $nbOk + $nbEchecs;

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
    <p><strong><?= $toutes ?></strong> photo(s) au total · <strong><?= $nbOk ?></strong> détourée(s) · <strong><?= $nbEchecs ?></strong> en échec · <strong><?= count($enAttente) ?></strong> à traiter (traitement automatique au démarrage du site)</p>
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
