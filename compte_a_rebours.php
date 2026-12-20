<?php
/**
 * Compte à rebours en direct des activités du camp (public, à afficher pendant le direct).
 * ?json=1 renvoie les activités à venir (rafraîchi automatiquement par la page).
 */
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/activites.php';
date_default_timezone_set('Africa/Abidjan');

try {
    $liste = activitesAVenir($pdo, 30);
} catch (Throwable $e) { $liste = []; }

$donnees = array_map(function ($a) {
    return [
        'titre' => $a['titre'],
        'lieu' => $a['lieu'],
        'debut' => strtotime($a['date_debut']) * 1000,
        'fin' => $a['date_fin'] ? strtotime($a['date_fin']) * 1000 : null,
    ];
}, $liste);

if (isset($_GET['json'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['maintenant' => time() * 1000, 'activites' => $donnees], JSON_UNESCAPED_UNICODE);
    exit;
}
$titrePage = "Compte à rebours JOSPIA 2026";
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Compte à rebours — JOSPIA 2026</title>
<style>
  :root { --vert: #0B6A3A; --or: #F28B1E; --fond: #0b1f15; --texte: #f5f7f4; --doux: #b9c8bf; }
  * { box-sizing: border-box; }
  html, body { margin: 0; height: 100%; background: var(--fond); color: var(--texte); font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
  body { display: flex; flex-direction: column; min-height: 100vh; }
  header { display: flex; justify-content: space-between; align-items: center; padding: 18px 28px; background: var(--vert); }
  header h1 { font-size: clamp(18px, 2.4vw, 28px); margin: 0; font-weight: 700; letter-spacing: .3px; }
  header span { color: #e9f5ec; font-size: clamp(13px, 1.6vw, 18px); }
  main { flex: 1; display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: 28px; padding: 28px; align-items: stretch; }
  @media (max-width: 860px) { main { grid-template-columns: 1fr; padding: 18px; } }
  .principal { background: linear-gradient(160deg, #123d26, #0b1f15); border: 2px solid var(--or); border-radius: 18px; padding: 32px; display: flex; flex-direction: column; justify-content: center; text-align: center; }
  .etiquette { color: var(--or); text-transform: uppercase; letter-spacing: 3px; font-weight: 700; font-size: clamp(14px, 1.8vw, 22px); }
  .titre-act { font-size: clamp(26px, 4.6vw, 64px); font-weight: 800; margin: 14px 0 8px; line-height: 1.15; }
  .lieu { color: var(--doux); font-size: clamp(16px, 2.2vw, 28px); margin-bottom: 22px; }
  .chrono { font-variant-numeric: tabular-nums; font-size: clamp(48px, 10vw, 150px); font-weight: 800; color: #fff; letter-spacing: 2px; line-height: 1; }
  .chrono-legende { color: var(--doux); font-size: clamp(14px, 1.8vw, 22px); margin-top: 12px; }
  .en-cours .chrono { color: #7CFC9A; }
  .liste { background: rgba(255,255,255,.04); border-radius: 18px; padding: 22px; overflow: auto; }
  .liste h2 { margin: 0 0 14px; font-size: clamp(18px, 2.2vw, 26px); color: var(--or); text-transform: uppercase; letter-spacing: 2px; }
  .ligne { display: grid; grid-template-columns: 1fr auto; gap: 12px; padding: 14px 0; border-bottom: 1px solid rgba(255,255,255,.1); }
  .ligne:last-child { border-bottom: 0; }
  .ligne .t { font-weight: 700; font-size: clamp(15px, 1.7vw, 20px); }
  .ligne .s { color: var(--doux); font-size: clamp(13px, 1.4vw, 16px); margin-top: 3px; }
  .ligne .c { font-variant-numeric: tabular-nums; font-weight: 700; color: var(--or); font-size: clamp(15px, 1.7vw, 20px); text-align: right; white-space: nowrap; }
  .ligne.live .c { color: #7CFC9A; }
  .vide { color: var(--doux); font-size: clamp(16px, 2vw, 24px); text-align: center; padding: 40px 10px; }
</style>
</head>
<body>
<header>
  <h1>JOSPIA 2026 · Activités du camp</h1>
  <span id="horloge"></span>
</header>
<main>
  <section class="principal" id="principal">
    <div class="vide">Chargement…</div>
  </section>
  <aside class="liste">
    <h2>À suivre</h2>
    <div id="liste"></div>
  </aside>
</main>
<script>
(function () {
  var DUREE_PAR_DEFAUT = 2 * 60 * 60 * 1000; // une activité sans heure de fin dure 2 h
  var donnees = <?= json_encode(['maintenant' => time() * 1000, 'activites' => $donnees], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var decalage = donnees.maintenant - Date.now();   // horloge du serveur, pour ne pas dépendre de l'appareil
  var activites = donnees.activites;

  function maintenant() { return Date.now() + decalage; }
  function fin(a) { return a.fin || (a.debut + DUREE_PAR_DEFAUT); }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function duree(ms) {
    var s = Math.max(0, Math.floor(ms / 1000));
    var j = Math.floor(s / 86400); s -= j * 86400;
    var h = Math.floor(s / 3600); s -= h * 3600;
    var m = Math.floor(s / 60); s -= m * 60;
    var hms = pad(h) + ':' + pad(m) + ':' + pad(s);
    return j > 0 ? j + ' j ' + hms : hms;
  }
  function heure(ms) {
    var d = new Date(ms);
    var jours = ['dim', 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam'];
    return jours[d.getUTCDay()] + ' ' + pad(d.getUTCDate()) + '/' + pad(d.getUTCMonth() + 1) + ' à ' + pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes());
  }
  function echapper(t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; }

  function rendre() {
    var t = maintenant();
    var d = new Date(t);
    document.getElementById('horloge').textContent = pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes()) + ':' + pad(d.getUTCSeconds());
    var encours = activites.filter(function (a) { return a.debut <= t && t < fin(a); });
    var avenir = activites.filter(function (a) { return a.debut > t; });
    var principal = document.getElementById('principal');
    var liste = document.getElementById('liste');
    var cible = encours[0] || avenir[0];
    if (!cible) {
      principal.className = 'principal';
      principal.innerHTML = '<div class="vide">Aucune activité prévue pour le moment.</div>';
    } else if (cible.debut <= t) {
      principal.className = 'principal en-cours';
      principal.innerHTML = '<div class="etiquette">En cours</div>'
        + '<div class="titre-act">' + echapper(cible.titre) + '</div>'
        + (cible.lieu ? '<div class="lieu">' + echapper(cible.lieu) + '</div>' : '')
        + '<div class="chrono">' + duree(fin(cible) - t) + '</div>'
        + '<div class="chrono-legende">temps restant avant la fin</div>';
    } else {
      principal.className = 'principal';
      principal.innerHTML = '<div class="etiquette">Prochaine activité dans</div>'
        + '<div class="titre-act">' + echapper(cible.titre) + '</div>'
        + '<div class="lieu">' + heure(cible.debut) + (cible.lieu ? ' · ' + echapper(cible.lieu) : '') + '</div>'
        + '<div class="chrono">' + duree(cible.debut - t) + '</div>';
    }
    var suite = (encours.concat(avenir)).filter(function (a) { return a !== cible; }).slice(0, 8);
    if (!suite.length) {
      liste.innerHTML = '<div class="vide">Rien d\'autre à venir.</div>';
    } else {
      liste.innerHTML = suite.map(function (a) {
        var enCours = a.debut <= t;
        var c = enCours ? 'En cours · ' + duree(fin(a) - t) : 'dans ' + duree(a.debut - t);
        return '<div class="ligne' + (enCours ? ' live' : '') + '"><div><div class="t">' + echapper(a.titre) + '</div>'
          + '<div class="s">' + heure(a.debut) + (a.lieu ? ' · ' + echapper(a.lieu) : '') + '</div></div>'
          + '<div class="c">' + c + '</div></div>';
      }).join('');
    }
  }

  function charger() {
    fetch('<?= BASE_URL ?>/compte_a_rebours?json=1', { cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (d) { decalage = d.maintenant - Date.now(); activites = d.activites; })
      .catch(function () { /* on garde la dernière liste */ });
  }
  rendre();
  setInterval(rendre, 1000);
  setInterval(charger, 60 * 1000);
})();
</script>
</body>
</html>
