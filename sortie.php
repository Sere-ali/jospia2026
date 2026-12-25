<?php
/**
 * Demande de sortie du camp, sans mot de passe.
 * La personne se désigne par son nom et ses prénoms, puis confirme son nom dans la liste.
 * La demande suit le circuit habituel : MG / MGA, puis commission Sécurité.
 */
require_once __DIR__ . '/includes/init.php';
date_default_timezone_set('Africa/Abidjan');
sortiesPreparer($pdo);
$titrePage = "Demande de sortie";

/** Personnes (séminaristes ou membres) dont le nom contient tous les mots saisis. */
function sortiePersonnesTrouvees(PDO $pdo, string $saisie): array {
    $mots = array_values(array_filter(preg_split('/\s+/u', trim($saisie)), fn($m) => $m !== ''));
    if (!$mots) return [];
    $cond = implode(' AND ', array_fill(0, count($mots), 'nom_prenoms LIKE ?'));
    $params = array_map(fn($m) => '%' . $m . '%', $mots);
    $res = [];
    $st = $pdo->prepare("SELECT id, nom_prenoms, dortoir, niveau_affecte FROM seminaristes WHERE $cond ORDER BY nom_prenoms LIMIT 10");
    $st->execute($params);
    foreach ($st->fetchAll() as $r) {
        $res[] = ['type' => 'seminariste', 'id' => (int)$r['id'], 'nom' => $r['nom_prenoms'], 'groupe' => 'Séminariste - ' . ($r['niveau_affecte'] ?: ($r['dortoir'] ?? ''))];
    }
    $st = $pdo->prepare("SELECT id, nom_prenoms, commission FROM membres_commission WHERE $cond ORDER BY nom_prenoms LIMIT 10");
    $st->execute($params);
    foreach ($st->fetchAll() as $r) {
        $res[] = ['type' => 'membre', 'id' => (int)$r['id'], 'nom' => $r['nom_prenoms'], 'groupe' => 'Commission ' . ($r['commission'] ?? '')];
    }
    return $res;
}

/** Une personne précise, relue en base (le nom n'est jamais pris dans le formulaire). */
function sortiePersonneParId(PDO $pdo, string $type, int $id): ?array {
    if ($type === 'seminariste') {
        $st = $pdo->prepare("SELECT id, nom_prenoms, dortoir, niveau_affecte FROM seminaristes WHERE id = ?");
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? ['type' => 'seminariste', 'id' => $id, 'nom' => $r['nom_prenoms'], 'groupe' => 'Séminariste - ' . ($r['niveau_affecte'] ?: ($r['dortoir'] ?? '')), 'compte' => null] : null;
    }
    if ($type === 'membre') {
        $st = $pdo->prepare("SELECT id, nom_prenoms, commission FROM membres_commission WHERE id = ?");
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ? ['type' => 'membre', 'id' => $id, 'nom' => $r['nom_prenoms'], 'groupe' => 'Commission ' . ($r['commission'] ?? ''), 'compte' => null] : null;
    }
    return null;
}

$erreurs = [];
$candidats = [];
$nomSaisi = '';
$choisi = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'chercher') {
        $nomSaisi = trim($_POST['nom'] ?? '');
        if (mb_strlen($nomSaisi) < 3) {
            $erreurs[] = "Tapez votre nom et vos prénoms (au moins 3 lettres).";
        } else {
            $candidats = sortiePersonnesTrouvees($pdo, $nomSaisi);
            if (!$candidats) $erreurs[] = "Personne introuvable : votre nom n'est pas dans la base des séminaristes. Vérifiez l'orthographe, ou adressez-vous au secrétariat.";
        }
    } elseif ($action === 'demander') {
        [$type, $id] = array_pad(explode(':', (string)($_POST['personne_choix'] ?? ''), 2), 2, '');
        $id = (int)$id;
        $choisi = in_array($type, ['seminariste', 'membre'], true) ? sortiePersonneParId($pdo, $type, $id) : null;
        $nomSaisi = trim($_POST['nom'] ?? '');
        if (!$choisi) $candidats = sortiePersonnesTrouvees($pdo, $nomSaisi);
        $motif = mb_substr(trim($_POST['motif'] ?? ''), 0, 255);
        $hs = dateHeureSaisie($_POST['heure_sortie'] ?? ''); $hr = dateHeureSaisie($_POST['heure_retour'] ?? '');
        if (!$choisi) $erreurs[] = "Choisissez votre nom dans la liste.";
        if ($motif === '') $erreurs[] = "Indiquez le motif de la sortie.";
        if (!$hs || !$hr) $erreurs[] = "Indiquez l'heure de sortie et l'heure de retour sur le camp.";
        elseif (strtotime($hr) <= strtotime($hs)) $erreurs[] = "L'heure de retour doit être après l'heure de sortie.";
        elseif (strtotime($hr) <= time()) $erreurs[] = "L'heure de retour est déjà passée.";
        if ($choisi && !$erreurs) {
            $actif = $pdo->prepare("SELECT COUNT(*) FROM sorties WHERE type = ? AND personne_id = ? AND statut IN ('attente_mg','attente_securite','autorisee')");
            $actif->execute([$type, $id]);
            if ($actif->fetchColumn() > 0) $erreurs[] = "Une demande est déjà en cours pour vous. Attendez sa réponse.";
        }
        // Plafond : tant que les personnes autorisées ne sont pas rentrées, on refuse les nouvelles sorties.
        $verrou = false;
        if (!$erreurs && $choisi) {
            $verrou = (bool)$pdo->query("SELECT GET_LOCK('jospia_sorties', 10)")->fetchColumn();
            $max = max(1, (int)parametre('sorties_max_dehors', 15));
            $dehors = (int)$pdo->query("SELECT COUNT(*) FROM sorties WHERE statut = 'autorisee'")->fetchColumn();
            if (!$verrou || $dehors >= $max) {
                $erreurs[] = $verrou
                    ? "Le nombre maximum de personnes dehors ($max) est atteint pour le moment. Réessayez après le retour d'une personne."
                    : "Le système est occupé. Réessayez dans un instant.";
            }
        }
        if (!$erreurs && $choisi) {
            $cpt = $pdo->prepare($type === 'seminariste' ? "SELECT id FROM comptes WHERE seminariste_id = ? LIMIT 1" : "SELECT id FROM comptes WHERE membre_id = ? LIMIT 1");
            $cpt->execute([$id]);
            $compteId = (int)($cpt->fetchColumn() ?: 0);
            // Validation automatique : plus besoin d'accord du MG ni de la Sécurité.
            $maintenant = date('Y-m-d H:i:s');
            $pdo->prepare("INSERT INTO sorties (compte_id, type, personne_id, nom, groupe, motif, heure_sortie, heure_retour, statut, mg_nom, mg_at, secu_nom, secu_at) VALUES (?,?,?,?,?,?,?,?,'autorisee','Validation automatique',?,'Validation automatique',?)")
                ->execute([$compteId, $type, $id, $choisi['nom'], $choisi['groupe'], $motif, $hs, $hr, $maintenant, $maintenant]);
            $sid = (int)$pdo->lastInsertId();
            if ($verrou) $pdo->query("SELECT RELEASE_LOCK('jospia_sorties')");
            journaliser($pdo, 'Demande de sortie du camp (sans mot de passe)', $choisi['nom'] . ' - ' . $motif);
            redirect('/sortie_statut?id=' . $sid . '&k=' . urlencode(sortieJeton($pdo, $sid)));
        }
        if ($verrou) $pdo->query("SELECT RELEASE_LOCK('jospia_sorties')");
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<section class="section">
    <div class="container" style="max-width:640px;">
        <div class="section-titre"><span class="eyebrow">Camp</span><h2>Demande de sortie</h2>
            <p>Pas de mot de passe : indiquez simplement votre nom. Votre demande est <strong>validée automatiquement</strong>. Présentez votre QR code à la Sécurité à la sortie et au retour.</p></div>

        <?php foreach ($erreurs as $err): ?><div class="alert alert-erreur"><?= e($err) ?></div><?php endforeach; ?>

        <?php if (!$candidats): ?>
        <form method="post" class="carte form-pro">
            <input type="hidden" name="_csrf" value="<?= e(csrfJeton()) ?>">
            <input type="hidden" name="action" value="chercher">
            <div class="form-group"><label>Votre nom et vos prénoms <span class="req">*</span></label>
                <input type="text" name="nom" required minlength="3" autocomplete="name" placeholder="Ex : Kouamé Jean" value="<?= e($nomSaisi) ?>"></div>
            <button class="btn btn-primaire">Continuer</button>
        </form>
        <?php else: ?>
        <form method="post" class="carte form-pro">
            <input type="hidden" name="_csrf" value="<?= e(csrfJeton()) ?>">
            <input type="hidden" name="action" value="demander">
            <h3>Qui êtes-vous ?</h3>
            <input type="hidden" name="nom" value="<?= e($nomSaisi) ?>">
            <?php foreach ($candidats as $c): ?>
                <label style="display:block;padding:10px;border:1px solid #e5e5e5;border-radius:10px;margin-bottom:8px;cursor:pointer;">
                    <input type="radio" name="personne_choix" value="<?= e($c['type'] . ':' . $c['id']) ?>" required>
                    <strong><?= e($c['nom']) ?></strong> <span class="text-muted">· <?= e($c['groupe']) ?></span>
                </label>
            <?php endforeach; ?>
            <div class="form-group"><label>Motif de la sortie <span class="req">*</span></label>
                <input type="text" name="motif" maxlength="255" required placeholder="Ex : rendez-vous médical, course urgente..."></div>
            <div class="form-row">
                <div class="form-group"><label>Heure de sortie <span class="req">*</span></label>
                    <input type="datetime-local" name="heure_sortie" required value="<?= e(date('Y-m-d\TH:i')) ?>"></div>
                <div class="form-group"><label>Heure de retour sur le camp <span class="req">*</span></label>
                    <input type="datetime-local" name="heure_retour" required></div>
            </div>
            <button class="btn btn-primaire">Envoyer ma demande</button>
        </form>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
