<?php
// Page publique : toutes les critiques, anonymes (aucun nom ni matricule).
require_once __DIR__ . '/includes/init.php';

$commissions = listeCommissions();

// Envoi anonyme d'une critique (aucun lien vers qui que ce soit)
$erreurCritique = null;
$envoye = isset($_GET['envoye']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['envoyer_critique'])) {
    $com = $_POST['commission'] ?? '';
    $txt = trim($_POST['contenu'] ?? '');
    if (!in_array($com, $commissions, true)) $erreurCritique = "Choisissez une commission.";
    elseif (mb_strlen($txt) < 10) $erreurCritique = "Votre critique est trop courte (10 caractères minimum).";
    elseif (mb_strlen($txt) > 3000) $erreurCritique = "Votre critique est trop longue (3000 caractères maximum).";
    else {
        try {
            // La colonne doit accepter l'anonymat (NULL) : opération sans effet si déjà faite.
            try { $pdo->exec("ALTER TABLE critiques MODIFY seminariste_id INT NULL"); } catch (Throwable $e) {}
            $pdo->prepare("INSERT INTO critiques (seminariste_id, commission, contenu) VALUES (NULL,?,?)")->execute([$com, $txt]);
            redirect('/critiques?envoye=1#critiques');
        } catch (Throwable $e) {
            error_log('Critique anonyme non enregistrée : ' . $e->getMessage());
            $erreurCritique = "L'envoi n'a pas abouti. Merci de réessayer dans quelques instants.";
        }
    }
}

$filtre = $_GET['commission'] ?? '';
$sql = "SELECT commission, contenu, created_at FROM critiques WHERE 1=1";
$params = [];
if ($filtre !== '' && in_array($filtre, $commissions, true)) {
    $sql .= " AND commission = ?";
    $params[] = $filtre;
}
$sql .= " ORDER BY created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$critiques = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Critiques anonymes · JOSPIA 2026</title>
<style>
  body { margin:0; font-family: "Helvetica Neue", Arial, sans-serif; background:#fff; color:#222; }
  .haut { background:#E0701E; color:#fff; text-align:center; padding:28px 16px 22px; }
  .haut img { height:70px; background:#fff; padding:6px; border-radius:12px; }
  .haut h1 { margin:14px 0 4px; font-size:34px; letter-spacing:1px; }
  .haut p { margin:0; opacity:.95; }
  main { max-width:900px; margin:0 auto; padding:24px 16px 60px; }
  .filtre { margin-bottom:18px; }
  .filtre select { padding:8px 10px; font-size:16px; border:2px solid #E0701E; border-radius:8px; }
  .carte { border:2px solid #E0701E; border-radius:14px; padding:16px 18px; margin-bottom:16px; }
  .meta { display:flex; justify-content:space-between; gap:10px; font-size:14px; color:#666; margin-bottom:8px; flex-wrap:wrap; }
  .pill { background:#E0701E; color:#fff; border-radius:999px; padding:2px 12px; font-weight:700; font-size:13px; }
  .texte { font-size:17px; line-height:1.55; white-space:pre-wrap; }
  .vide { text-align:center; color:#888; padding:30px 0; }
  .formulaire { border:2px solid #E0701E; border-radius:14px; padding:18px; margin-bottom:30px; }
  .formulaire h2 { margin:0 0 6px; color:#E0701E; }
  .aide { margin:0 0 14px; color:#555; }
  .formulaire label { display:block; font-weight:700; margin-bottom:12px; }
  .formulaire select, .formulaire textarea { display:block; width:100%; box-sizing:border-box; margin-top:6px; padding:10px; font-size:16px; border:2px solid #E0701E; border-radius:8px; font-family:inherit; }
  .formulaire button { background:#E0701E; color:#fff; border:0; border-radius:10px; padding:12px 22px; font-size:17px; font-weight:700; cursor:pointer; }
  .ok { background:#e6f6e9; color:#1d6b2c; padding:10px 14px; border-radius:8px; margin-bottom:12px; font-weight:700; }
  .ko { background:#fdecea; color:#a12a1f; padding:10px 14px; border-radius:8px; margin-bottom:12px; font-weight:700; }
  .titre-liste { color:#E0701E; }
</style>
</head>
<body>
<header class="haut">
  <img src="/assets/img/logo.jpg" alt="JOSPIA 2026">
  <h1>Critiques</h1>
  <p>Votre avis compte · Anonyme</p>
</header>
<main>
  <section class="formulaire">
    <h2>Donner votre critique</h2>
    <p class="aide">Votre message est anonyme. Il est transmis à la commission choisie.</p>
    <?php if ($envoye): ?><div class="ok">Merci ! Votre critique a bien été envoyée.</div><?php endif; ?>
    <?php if ($erreurCritique): ?><div class="ko"><?= e($erreurCritique) ?></div><?php endif; ?>
    <form method="post" action="/critiques">
      <input type="hidden" name="envoyer_critique" value="1">
      <input type="hidden" name="_csrf" value="<?= e(csrfJeton()) ?>">
      <label>Commission
        <select name="commission" required>
          <option value="">— Choisir —</option>
          <?php foreach ($commissions as $c): ?>
            <option value="<?= e($c) ?>"><?= e($c) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Votre critique
        <textarea name="contenu" rows="6" maxlength="3000" required placeholder="Écrivez votre avis ici…"></textarea>
      </label>
      <button type="submit">Envoyer anonymement</button>
    </form>
  </section>

  <h2 id="critiques" class="titre-liste">Critiques reçues</h2>
  <form class="filtre" method="get">
    <select name="commission" onchange="this.form.submit()">
      <option value="">Toutes les commissions</option>
      <?php foreach ($commissions as $c): ?>
        <option value="<?= e($c) ?>" <?= $filtre === $c ? 'selected' : '' ?>><?= e($c) ?></option>
      <?php endforeach; ?>
    </select>
  </form>
  <?php foreach ($critiques as $c): ?>
    <div class="carte">
      <div class="meta">
        <span class="pill"><?= e($c['commission']) ?></span>
        <span><?= date('d/m/Y à H:i', strtotime($c['created_at'])) ?></span>
      </div>
      <div class="texte"><?= e($c['contenu']) ?></div>
    </div>
  <?php endforeach; ?>
  <?php if (!$critiques): ?><div class="vide">Aucune critique pour le moment.</div><?php endif; ?>
</main>
</body>
</html>
