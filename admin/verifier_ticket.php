<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['admin', 'superadmin']);
require_once __DIR__ . '/../includes/arrivee.php';
require_once __DIR__ . '/../includes/whatsapp.php';
date_default_timezone_set('Africa/Abidjan');
ticketsInscriptionPreparer($pdo);
arriveePreparer($pdo);

$saisie = trim((string)($_POST['ticket'] ?? ($_GET['ticket'] ?? '')));
$code = $saisie !== '' ? ticketNormaliser($saisie) : '';
$erreur = '';
$resultatEnvoi = null; // ['ok' => bool, 'texte' => string]

$chercher = function ($code) use ($pdo) {
    $st = $pdo->prepare("SELECT * FROM seminaristes WHERE ticket_code = ? LIMIT 1");
    $st->execute([$code]);
    return $st->fetch() ?: null;
};
$s = $code !== '' ? $chercher($code) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['present', 'renvoyer'], true) && $s) {
    $u = utilisateurCourant();
    $auteur = (string)($u['nom_affiche'] ?: ($u['identifiant'] ?? ''));
    $nouveau = false;
    if (($_POST['action'] ?? '') === 'present' && !$s['arrivee_camp']) {
        // Le « IS NULL » évite un double pointage si deux personnes cliquent en même temps.
        $up = $pdo->prepare("UPDATE seminaristes SET arrivee_camp = NOW(), arrivee_par = ? WHERE id = ? AND arrivee_camp IS NULL");
        $up->execute([$auteur, $s['id']]);
        $nouveau = $up->rowCount() > 0;
        if ($nouveau) journaliser($pdo, 'Arrivée sur le camp', $s['nom_prenoms'] . ' (' . $code . ')');
        $s = $chercher($code);
    }
    // Message au parent : automatique à l'arrivée si l'envoi est configuré et activé ; « renvoyer » relance à la demande.
    if ($nouveau || ($_POST['action'] ?? '') === 'renvoyer') {
        $texte = messageArriveeTexte($s);
        if (whatsappArriveeConfigure() && parametre('sms_arrivee_auto', '1') === '1') {
            $res = whatsappArriveeEnvoyer($s);
            $err = $res['ok'] ? null : $res['message'];
            messageParentJournaliser($pdo, $s['id'], $s['parent_contact'], $texte, 'whatsapp', $err === null ? 'envoyé' : 'échec', (string)$err);
            $resultatEnvoi = $err === null
                ? ['ok' => true, 'texte' => "WhatsApp envoyé au parent (" . $s['parent_contact'] . ")."]
                : ['ok' => false, 'texte' => "Le WhatsApp automatique n'est pas parti : $err. Envoyez-le avec un des boutons ci-dessous."];
        } elseif (smsAutoConfigure() && parametre('sms_arrivee_auto', '1') === '1') {
            $err = envoyerSmsParent($s['parent_contact'], $texte);
            messageParentJournaliser($pdo, $s['id'], $s['parent_contact'], $texte, 'sms_' . strtolower(smsServiceConfigure()), $err === null ? 'envoyé' : 'échec', (string)$err);
            $resultatEnvoi = $err === null
                ? ['ok' => true, 'texte' => "SMS envoyé au parent (" . $s['parent_contact'] . ")."]
                : ['ok' => false, 'texte' => "Le SMS automatique n'est pas parti : $err. Envoyez-le avec un des boutons ci-dessous."];
        }
    }
}
if ($code !== '' && !$s) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE code = ?");
    $st->execute([$code]);
    $erreur = (int)$st->fetchColumn()
        ? "Le ticket « $code » existe, mais aucun séminariste ne l'a encore utilisé pour s'inscrire."
        : "Le ticket « $code » n'est pas reconnu. Vérifiez le numéro inscrit sur le ticket.";
}

$historique = [];
if ($s) {
    $st = $pdo->prepare("SELECT * FROM messages_parents WHERE seminariste_id = ? ORDER BY id DESC LIMIT 5");
    $st->execute([$s['id']]);
    $historique = $st->fetchAll();
}
$stats = $pdo->query("SELECT COUNT(*) total, SUM(arrivee_camp IS NOT NULL) arrives FROM seminaristes")->fetch();

$titrePage = "Vérifier un séminariste (ticket)";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
?>
<section class="section">
    <div class="container form-wrap">
        <div class="section-titre"><span class="eyebrow">Administration</span><h2>Vérifier un séminariste</h2></div>
        <p style="color:var(--texte-doux);">Arrivés sur le camp : <strong><?= (int)$stats['arrives'] ?></strong> sur <?= (int)$stats['total'] ?> séminaristes inscrits.</p>
        <form method="post" class="carte" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
            <div class="form-group" style="flex:1;min-width:200px;margin:0;">
                <label>Numéro du ticket</label>
                <input type="text" name="ticket" value="<?= e($code ?: $saisie) ?>" placeholder="Ex : KI021" autocomplete="off" autocapitalize="characters" autofocus required>
            </div>
            <button type="submit" class="btn btn-primaire">Vérifier</button>
        </form>

        <?php if ($erreur): ?><div class="alert alert-erreur" style="margin-top:14px;"><?= e($erreur) ?></div><?php endif; ?>

        <?php if ($s):
            $paiement = statutPaiementSeminariste($pdo, $s['id']);
            $liens = liensMessageParent($s['parent_contact'], messageArriveeTexte($s)); ?>
        <div class="carte" style="margin-top:16px;">
            <?php if ($s['photo']): ?><img src="<?= BASE_URL ?>/uploads/photos/<?= e($s['photo']) ?>" alt="Photo" style="width:130px;height:155px;object-fit:cover;border-radius:8px;float:right;margin-left:16px;border:2px solid var(--vert);"><?php endif; ?>
            <h2 style="margin-top:0;"><?= e($s['nom_prenoms']) ?></h2>
            <p>
                <span class="pill pill-gris">Ticket <?= e($code) ?></span>
                <span class="pill <?= $paiement === 'validé' ? 'pill-vert' : 'pill-or' ?>">Paiement : <?= e($paiement) ?></span>
                <?php if ($s['arrivee_camp']): ?><span class="pill pill-vert">Présent depuis le <?= e(dateHeureAffiche($s['arrivee_camp'])) ?></span><?php endif; ?>
            </p>
            <p><strong>Matricule :</strong> <span class="mono"><?= e($s['matricule']) ?></span><br>
               <strong>Genre :</strong> <?= e($s['genre']) ?> - <strong>Âge :</strong> <?= e($s['age']) ?> ans<br>
               <strong>Niveau d'études :</strong> <?= e($s['niveau_etude']) ?><br>
               <strong>Sous-comité :</strong> <?= e($s['anyama']) ?> - <?= e($s['section']) ?><br>
               <strong>Dortoir :</strong> <?= e($s['dortoir'] ?: '-') ?><?php if ($s['test_complete']): ?> - <strong>Niveau :</strong> <?= e($s['niveau_affecte']) ?><?php endif; ?><br>
               <strong>Lieu de résidence :</strong> <?= e($s['lieu_residence']) ?><br>
               <strong>Contact :</strong> <?= e($s['contact']) ?><br>
               <strong>Santé :</strong> <?= e($s['maladie']) ?><?= $s['maladie_autre'] ? ' - ' . e($s['maladie_autre']) : '' ?></p>
            <p><strong>Parent / tuteur :</strong> <?= e($s['parent_nom']) ?><?= $s['parent_lien'] ? ' (' . e($s['parent_lien']) . ')' : '' ?> - <?= e($s['parent_contact']) ?></p>
            <div style="clear:both;"></div>

            <?php if ($resultatEnvoi): ?><div class="alert <?= $resultatEnvoi['ok'] ? 'alert-succes' : 'alert-erreur' ?>"><?= e($resultatEnvoi['texte']) ?></div><?php endif; ?>

            <?php if (!$s['arrivee_camp']): ?>
                <form method="post" style="margin-top:10px;">
                    <input type="hidden" name="ticket" value="<?= e($code) ?>">
                    <button type="submit" name="action" value="present" class="btn btn-primaire" style="font-size:1.15rem;padding:14px 28px;">Marquer présent</button>
                </form>
                <?php if (!smsAutoConfigure()): ?><p class="help-text">Après le pointage, envoyez le message au parent avec WhatsApp ou SMS (l'envoi automatique n'est pas encore activé).</p><?php endif; ?>
            <?php else: ?>
                <p class="help-text">Pointé présent par <?= e($s['arrivee_par'] ?: '-') ?>.</p>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <?php if ($liens): ?>
                        <a href="<?= e($liens['whatsapp']) ?>" target="_blank" rel="noopener" class="btn btn-primaire">Prévenir le parent par WhatsApp</a>
                        <a href="<?= e($liens['sms']) ?>" class="btn btn-outline">Prévenir par SMS</a>
                    <?php else: ?>
                        <span class="alert alert-erreur">Le numéro du parent est invalide : corrigez-le dans la fiche du séminariste.</span>
                    <?php endif; ?>
                    <?php if (smsAutoConfigure()): ?>
                        <form method="post" style="display:inline;"><input type="hidden" name="ticket" value="<?= e($code) ?>"><button type="submit" name="action" value="renvoyer" class="btn btn-outline">Renvoyer le SMS automatique</button></form>
                    <?php endif; ?>
                    <a href="<?= BASE_URL ?>/admin/seminariste_detail?id=<?= (int)$s['id'] ?>" class="btn btn-outline">Fiche complète</a>
                </div>
            <?php endif; ?>

            <?php if ($historique): ?>
                <h3 style="margin-top:18px;">Messages au parent</h3>
                <ul style="margin:0;padding-left:18px;">
                <?php foreach ($historique as $h): ?>
                    <li><?= e(dateHeureAffiche($h['created_at'])) ?> - <?= e($h['statut']) ?><?= $h['erreur'] ? ' (' . e($h['erreur']) . ')' : '' ?></li>
                <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
