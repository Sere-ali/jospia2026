<?php
// Page publique : toutes les critiques, anonymes (aucun nom ni matricule).
require_once __DIR__ . '/includes/init.php';

$filtre = $_GET['commission'] ?? '';
$commissions = listeCommissions();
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
</style>
</head>
<body>
<header class="haut">
  <img src="/assets/img/logo.jpg" alt="JOSPIA 2026">
  <h1>Critiques</h1>
  <p>Votre avis compte · Anonyme</p>
</header>
<main>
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
