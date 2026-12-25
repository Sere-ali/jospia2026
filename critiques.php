<?php
// Page du QR code : formulaire d'envoi. L'auteur choisit son nom dans la base (séminaristes et membres de commission).
// La liste publique est sur /critiques_liste.
require_once __DIR__ . '/includes/init.php';
critiquesPreparer($pdo);

$commissions = listeCommissions();
$envoye = isset($_GET['envoye']);
$erreurCritique = null;
$nomSaisi = trim((string)($_POST['nom'] ?? ''));
$candidats = [];
$com = (string)($_POST['commission'] ?? '');
$txt = trim((string)($_POST['contenu'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['chercher'])) {
        if (mb_strlen($nomSaisi) < 3) {
            $erreurCritique = "Tapez au moins 3 lettres de votre nom.";
        } else {
            $candidats = sortiePersonnesTrouvees($pdo, $nomSaisi);
            if (!$candidats) $erreurCritique = "Aucun nom ne correspond dans la base. Vérifiez l'orthographe, ou adressez-vous au secrétariat.";
        }
    } elseif (isset($_POST['envoyer_critique'])) {
        [$type, $id] = array_pad(explode(':', (string)($_POST['personne_choix'] ?? ''), 2), 2, '');
        $choisi = in_array($type, ['seminariste', 'membre'], true) ? sortiePersonneParId($pdo, $type, (int)$id) : null;
        if (!$choisi) $erreurCritique = "Recherchez votre nom puis choisissez-le dans la liste.";
        elseif (!in_array($com, $commissions, true)) $erreurCritique = "Choisissez une commission.";
        elseif (mb_strlen($txt) < 10) $erreurCritique = "Votre critique est trop courte (10 caractères minimum).";
        elseif (mb_strlen($txt) > 3000) $erreurCritique = "Votre critique est trop longue (3000 caractères maximum).";
        else {
            try {
                $pdo->prepare("INSERT INTO critiques (seminariste_id, membre_id, commission, contenu) VALUES (?,?,?,?)")
                    ->execute([$choisi['type'] === 'seminariste' ? $choisi['id'] : null, $choisi['type'] === 'membre' ? $choisi['id'] : null, $com, $txt]);
                redirect('/critiques?envoye=1#critiques');
            } catch (Throwable $e) {
                error_log('Critique non enregistrée : ' . $e->getMessage());
                $erreurCritique = "L'envoi n'a pas abouti. Merci de réessayer dans quelques instants.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Critiques · JOSPIA 2026</title>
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
  <h1>Donner une critique</h1>
  <p>Votre avis compte</p>
</header>
<main>
  <section class="formulaire">
    <h2>Donner votre critique</h2>
    <p class="aide">Recherchez votre nom dans la base, choisissez-le, puis rédigez votre critique. Votre nom n'est visible que du super administrateur.</p>
    <?php if ($envoye): ?><div class="ok">Merci ! Votre critique a bien été envoyée.</div><?php endif; ?>
    <?php if ($erreurCritique): ?><div class="ko"><?= e($erreurCritique) ?></div><?php endif; ?>
    <form method="post" action="/critiques#critiques">
      <label>Votre nom et prénoms
        <input type="text" name="nom" value="<?= e($nomSaisi) ?>" placeholder="Tapez votre nom" style="display:block;width:100%;box-sizing:border-box;margin-top:6px;padding:10px;font-size:16px;border:2px solid #E0701E;border-radius:8px;font-family:inherit;">
      </label>
      <button type="submit" name="chercher" value="1" formnovalidate>Rechercher mon nom</button>
      <?php if ($candidats): ?>
        <fieldset style="border:2px solid #E0701E;border-radius:10px;margin:14px 0;padding:10px 14px;">
          <legend style="font-weight:700;color:#E0701E;padding:0 6px;">Choisissez votre nom</legend>
          <?php foreach ($candidats as $c): ?>
            <label style="font-weight:400;margin:8px 0;"><input type="radio" name="personne_choix" value="<?= e($c['type'] . ':' . $c['id']) ?>" required> <strong><?= e($c['nom']) ?></strong> <small style="color:#666;">· <?= e($c['groupe']) ?></small></label>
          <?php endforeach; ?>
        </fieldset>
        <label>Commission
          <select name="commission" required>
            <option value="">— Choisir —</option>
            <?php foreach ($commissions as $c): ?>
              <option value="<?= e($c) ?>" <?= $com === $c ? 'selected' : '' ?>><?= e($c) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Votre critique
          <textarea name="contenu" rows="6" maxlength="3000" required placeholder="Écrivez votre avis ici…"><?= e($txt) ?></textarea>
        </label>
        <button type="submit" name="envoyer_critique" value="1">Envoyer ma critique</button>
      <?php endif; ?>
    </form>
  </section>

  <p class="aide" style="text-align:center;margin-top:20px;"><a href="/critiques_liste" style="color:#E0701E;font-weight:700;">Voir toutes les critiques reçues</a></p>
</main>
</body>
</html>
