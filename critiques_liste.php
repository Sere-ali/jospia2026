<?php
// Lien commun : toutes les critiques reçues, anonymes, filtrables par commission.
// Suppression réservée au super administrateur.
require_once __DIR__ . '/includes/init.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer_critique'])) {
    if (estSuperAdmin()) {
        $pdo->prepare("DELETE FROM critiques WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
        $_SESSION['flash_succes'] = "Critique supprimée.";
    } else {
        $_SESSION['flash_erreur'] = "Seul le super administrateur peut supprimer une critique.";
    }
    redirect('/critiques_liste' . (($_POST['retour'] ?? '') !== '' ? '?commission=' . urlencode($_POST['retour']) : ''));
}

$commissions = listeCommissions();
$filtre = $_GET['commission'] ?? '';
$sql = "SELECT id, commission, contenu, created_at FROM critiques WHERE 1=1";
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
<title>Critiques reçues · JOSPIA 2026</title>
<style>
  body { margin:0; font-family: "Helvetica Neue", Arial, sans-serif; background:#fff; color:#222; }
  .haut { background:#E0701E; color:#fff; text-align:center; padding:26px 16px 20px; }
  .haut img { height:64px; background:#fff; padding:6px; border-radius:12px; }
  .haut h1 { margin:12px 0 4px; font-size:30px; letter-spacing:1px; }
  .haut p { margin:0; opacity:.95; }
  main { max-width:900px; margin:0 auto; padding:24px 16px 60px; }
  .filtre { margin-bottom:18px; }
  .filtre select { padding:8px 10px; font-size:16px; border:2px solid #E0701E; border-radius:8px; }
  .carte { border:2px solid #E0701E; border-radius:14px; padding:16px 18px; margin-bottom:16px; }
  .meta { display:flex; justify-content:space-between; align-items:center; gap:10px; font-size:14px; color:#666; margin-bottom:8px; flex-wrap:wrap; }
  .pill { background:#E0701E; color:#fff; border-radius:999px; padding:2px 12px; font-weight:700; font-size:13px; }
  .texte { font-size:17px; line-height:1.55; white-space:pre-wrap; }
  .supp { background:#fff; color:#a12a1f; border:2px solid #a12a1f; border-radius:8px; padding:4px 12px; font-weight:700; cursor:pointer; }
  .vide { text-align:center; color:#888; padding:30px 0; }
  .ok { background:#e6f6e9; color:#1d6b2c; padding:10px 14px; border-radius:8px; margin-bottom:12px; font-weight:700; }
  .ko { background:#fdecea; color:#a12a1f; padding:10px 14px; border-radius:8px; margin-bottom:12px; font-weight:700; }
  .lien { display:block; text-align:center; margin-bottom:18px; color:#E0701E; font-weight:700; }
</style>
</head>
<body>
<header class="haut">
  <img src="/assets/img/logo.jpg" alt="JOSPIA 2026">
  <h1>Critiques reçues</h1>
  <p>Anonymes · toutes commissions</p>
</header>
<main>
  <a class="lien" href="/critiques">Envoyer une critique</a>
  <?php if (!empty($_SESSION['flash_succes'])): ?><div class="ok"><?= e($_SESSION['flash_succes']) ?></div><?php unset($_SESSION['flash_succes']); endif; ?>
  <?php if (!empty($_SESSION['flash_erreur'])): ?><div class="ko"><?= e($_SESSION['flash_erreur']) ?></div><?php unset($_SESSION['flash_erreur']); endif; ?>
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
        <span><span class="pill"><?= e($c['commission']) ?></span> &nbsp; <?= date('d/m/Y à H:i', strtotime($c['created_at'])) ?></span>
        <?php if (estSuperAdmin()): ?>
        <form method="post" action="/critiques_liste" onsubmit="return confirm('Supprimer cette critique ?');" style="margin:0;">
          <input type="hidden" name="supprimer_critique" value="1">
          <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
          <input type="hidden" name="retour" value="<?= e($filtre) ?>">
          <button class="supp" type="submit">Supprimer</button>
        </form>
        <?php endif; ?>
      </div>
      <div class="texte"><?= e($c['contenu']) ?></div>
    </div>
  <?php endforeach; ?>
  <?php if (!$critiques): ?><div class="vide">Aucune critique pour le moment.</div><?php endif; ?>
</main>
</body>
</html>
