<?php
// Présentation « fonctionnement du site » (back-end) pour la session 2 de la Bataille de Kirina.
// Réservée aux administrateurs : elle décrit l'organisation interne du site.
require_once __DIR__ . '/../includes/init.php';
exigerRole(['admin', 'superadmin']);
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Kirina 2 – Fonctionnement du site</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  :root {
    --ink: #14213D; --ink-2: #1d2d52; --paper: #FBFBF8; --panel: #ECEAE2;
    --accent: #E8A33D; --accent-text: #8A5200; --muted: #4A5568; --muted-dark: #C9D3E3;
    --ease: cubic-bezier(.2,.7,.2,1);
  }
  * { box-sizing: border-box; }
  html, body { margin: 0; height: 100%; background: var(--ink); font-family: 'Inter', Arial, sans-serif; color: var(--ink); overflow: hidden; }
  h1, h2, h3 { font-family: 'Space Grotesk', Arial, sans-serif; margin: 0; line-height: 1.1; }

  /* Barre de progression */
  .progression { position: fixed; top: 0; left: 0; height: 4px; width: 0; background: var(--accent); z-index: 10; transition: width .6s var(--ease); }

  /* Diapositives */
  .deck { position: fixed; inset: 0 0 64px 0; }
  .slide { position: absolute; inset: 0; display: none; flex-direction: column; gap: clamp(16px, 2.4vh, 28px); padding: clamp(28px, 5vw, 96px); overflow: auto; background: var(--paper); }
  .slide.sombre { background: var(--ink); color: var(--paper); }
  .slide.actif { display: flex; animation: entree .55s var(--ease) both; }
  @keyframes entree { from { opacity: 0; transform: translateX(28px); } to { opacity: 1; transform: none; } }

  /* Apparition des éléments, décalée */
  .rv { opacity: 0; }
  .slide.actif .rv { animation: monte .7s var(--ease) both; animation-delay: calc(var(--d, 0) * 110ms + 180ms); }
  @keyframes monte { from { opacity: 0; transform: translateY(22px); } to { opacity: 1; transform: none; } }
  .slide.actif h2.rv, .slide.actif h1.rv { animation-name: glisse; }
  @keyframes glisse { from { opacity: 0; transform: translateX(-30px); clip-path: inset(0 0 0 100%); } to { opacity: 1; transform: none; clip-path: inset(0 0 0 0); } }

  .kicker { font-size: clamp(14px, 1.5vw, 20px); font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--accent-text); margin: 0; }
  .sombre .kicker { color: var(--accent); }
  h1 { font-size: clamp(38px, 5.6vw, 88px); max-width: 1200px; }
  h2 { font-size: clamp(30px, 4vw, 60px); }
  h3 { font-size: clamp(20px, 2.2vw, 30px); margin-bottom: 10px; }
  p { margin: 0; font-size: clamp(17px, 1.7vw, 24px); line-height: 1.45; }
  .lead { color: var(--muted); max-width: 1100px; }
  .sombre .lead { color: var(--muted-dark); }
  .pied { margin-top: auto; font-size: 15px; color: var(--muted); }
  .sombre .pied { color: var(--muted-dark); }

  .cartes { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; }
  .carte { background: #fff; border: 1px solid #e2e0d6; border-top: 4px solid var(--accent); border-radius: 14px; padding: 26px; transition: transform .3s var(--ease), box-shadow .3s var(--ease); }
  .carte:hover { transform: translateY(-4px); box-shadow: 0 14px 30px rgba(20,33,61,.12); }
  .carte p { font-size: 17px; color: var(--muted); }

  .deux { display: grid; grid-template-columns: 1.3fr 1fr; gap: clamp(20px, 3vw, 48px); align-items: start; }
  @media (max-width: 800px) { .deux { grid-template-columns: 1fr; } }
  .bloc { background: var(--panel); border-radius: 14px; padding: 24px 28px; }
  .bloc h3 { font-size: 18px; text-transform: uppercase; letter-spacing: .06em; color: var(--accent-text); }
  .chemin { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: clamp(15px, 1.4vw, 20px); background: var(--ink); color: #F5F3EC; padding: 10px 14px; border-radius: 8px; display: block; margin: 8px 0; word-break: break-all; }

  ul.pts { margin: 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: 12px; font-size: clamp(17px, 1.7vw, 24px); line-height: 1.4; }
  ul.pts li { position: relative; padding-left: 28px; }
  ul.pts li::before { content: ''; position: absolute; left: 0; top: .55em; width: 10px; height: 10px; border-radius: 50%; background: var(--accent); }
  .sombre ul.pts li::before { background: var(--accent); }

  .tableau { width: 100%; border-collapse: collapse; font-size: clamp(15px, 1.5vw, 20px); background: #fff; border-radius: 12px; overflow: hidden; }
  .tableau th, .tableau td { text-align: left; padding: 12px 16px; border-bottom: 1px solid #e6e4da; vertical-align: top; }
  .tableau th { background: var(--ink); color: #fff; font-weight: 600; }
  .tableau tbody tr:nth-child(even) { background: #f7f6f1; }
  .tableau code { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: .9em; color: var(--ink-2, #1d2d52); }

  .chiffre { font-family: 'Space Grotesk', Arial, sans-serif; font-size: clamp(56px, 8vw, 120px); font-weight: 700; color: var(--accent); line-height: 1; }

  /* Barre du bas */
  .barre { position: fixed; left: 0; right: 0; bottom: 0; height: 64px; display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 0 16px; background: #0b1222; color: #e5e9f2; font-size: 15px; z-index: 10; }
  .barre button, .barre a { background: var(--ink-2); color: #fff; border: 0; border-radius: 8px; padding: 9px 14px; font: inherit; cursor: pointer; text-decoration: none; transition: background .2s; }
  .barre button:hover, .barre a:hover { background: #2a3f6b; }
  .barre button:disabled { opacity: .35; cursor: default; background: var(--ink-2); }
  .barre select { background: var(--ink-2); color: #fff; border: 0; border-radius: 8px; padding: 9px 10px; font: inherit; max-width: 46vw; }
  .compteur { min-width: 70px; text-align: center; font-variant-numeric: tabular-nums; }
  .groupe { display: flex; align-items: center; gap: 8px; }

  @media (prefers-reduced-motion: reduce) {
    *, *::before, *::after { animation: none !important; transition: none !important; }
    .rv { opacity: 1; }
  }
  @media print {
    html, body { overflow: visible; background: #fff; }
    .deck { position: static; }
    .slide { position: relative; display: flex !important; height: 100vh; page-break-after: always; animation: none; }
    .progression, .barre { display: none; }
  }
</style>
</head>
<body>
<div class="progression" id="progression"></div>
<div class="deck" id="deck">

  <!-- 1 · Couverture -->
  <section class="slide sombre" data-titre="Accueil" aria-label="Couverture">
    <p class="kicker rv" style="--d:0">Bataille de Kirina · Session 2</p>
    <h1 class="rv" style="--d:1">Le fonctionnement du site JOSPIA 2026</h1>
    <p class="lead rv" style="--d:2">Accès par rôle, architecture, modules des commissions, JOSPIA TV et règles de sécurité.</p>
    <p class="pied rv" style="--d:3">Comité d’organisation · Collège La Perruche, Anyama · Dimanche 13 décembre 2026</p>
  </section>

  <!-- 2 · Accès -->
  <section class="slide" data-titre="1 · Accès par rôle">
    <p class="kicker rv" style="--d:0">1 · Accès</p>
    <h2 class="rv" style="--d:1">Un seul site, un menu selon votre rôle</h2>
    <p class="lead rv" style="--d:2">Chacun voit uniquement les boutons de son rôle. Le serveur vérifie le rôle sur chaque page protégée : masquer un bouton ne suffit pas.</p>
    <div class="cartes">
      <div class="carte rv" style="--d:3"><h3>Public</h3><p>Accueil, inscription commission, inscription séminariste et JOSPIA TV.</p></div>
      <div class="carte rv" style="--d:4"><h3>Administration</h3><p>Tableau de bord, administration, comité managérial, rapports et gestion des utilisateurs.</p></div>
      <div class="carte rv" style="--d:5"><h3>Commissions</h3><p>Un bouton par commission : scientifique, finance, sécurité, santé, protocole et JOSPIA TV.</p></div>
    </div>
    <p class="pied rv" style="--d:6">Menu : includes/header.php · Contrôle d’accès : exigerRole() · Refus : erreur 403</p>
  </section>

  <!-- 3 · Architecture -->
  <section class="slide" data-titre="2 · Architecture technique">
    <p class="kicker rv" style="--d:0">2 · Architecture technique</p>
    <h2 class="rv" style="--d:1">Ce qui fait tourner le site</h2>
    <div class="cartes">
      <div class="carte rv" style="--d:2"><h3>PHP</h3><p>Pages en PHP sans framework. Un dossier par module : finance, sante, securite, protocole, admin, espace, tv.</p></div>
      <div class="carte rv" style="--d:3"><h3>MariaDB</h3><p>Base de données : inscriptions, paiements, présences et état de JOSPIA TV.</p></div>
      <div class="carte rv" style="--d:4"><h3>Render</h3><p>Hébergement. Chaque mise à jour validée sur la branche principale est déployée automatiquement.</p></div>
    </div>
    <ul class="pts">
      <li class="rv" style="--d:5">Adresse publique : jospia26.site · JOSPIA TV : jospia26.site/tv/</li>
      <li class="rv" style="--d:6">Connexion et rôles gérés par les fonctions communes du dossier includes/</li>
      <li class="rv" style="--d:7">Configuration de la base dans config/db.php : aucun mot de passe n’est à partager dans une conversation</li>
    </ul>
  </section>

  <!-- 4 · Récapitulatif -->
  <section class="slide" data-titre="3 · Récapitulatif des boutons">
    <p class="kicker rv" style="--d:0">3 · Mémo pratique</p>
    <h2 class="rv" style="--d:1">Quel bouton, quelle page, quel accès</h2>
    <table class="tableau rv" style="--d:2">
      <thead><tr><th>Bouton du menu</th><th>Page d’entrée</th><th>Qui y accède</th></tr></thead>
      <tbody>
        <tr class="rv" style="--d:3"><td>Tableau de bord</td><td><code>/admin/dashboard</code></td><td>Admin, superadmin</td></tr>
        <tr class="rv" style="--d:4"><td>Comité managérial</td><td><code>/admin/comite_manageriale</code></td><td>Rôle MG</td></tr>
        <tr class="rv" style="--d:5"><td>Commission scientifique</td><td><code>/admin/commission_scientifique</code></td><td>Rôle scientifique</td></tr>
        <tr class="rv" style="--d:6"><td>Commission finance</td><td><code>/finance/paiements</code></td><td>Rôle finance</td></tr>
        <tr class="rv" style="--d:7"><td>Commission sécurité</td><td><code>/securite/visiteurs</code></td><td>Rôle sécurité</td></tr>
        <tr class="rv" style="--d:8"><td>Commission santé</td><td><code>/sante/index</code></td><td>Rôle santé</td></tr>
        <tr class="rv" style="--d:9"><td>Commission protocole</td><td><code>/protocole/officiels</code></td><td>Rôle protocole</td></tr>
        <tr class="rv" style="--d:10"><td>Pilotage JOSPIA TV</td><td><code>/tv/pilotage</code></td><td>Commission MIC (communication), admin</td></tr>
        <tr class="rv" style="--d:11"><td>JOSPIA TV (public)</td><td><code>/tv/</code></td><td>Tout le monde</td></tr>
      </tbody>
    </table>
  </section>

  <!-- 5 · Commission scientifique -->
  <section class="slide" data-titre="Commission scientifique">
    <p class="kicker rv" style="--d:0">3 · Commissions</p>
    <h2 class="rv" style="--d:1">Commission scientifique</h2>
    <p class="lead rv" style="--d:2">Espace de travail du volet scientifique : ressources et travaux partagés entre les membres.</p>
    <div class="deux">
      <div class="bloc rv" style="--d:3">
        <h3>Pages du module</h3>
        <span class="chemin">admin/commission_scientifique</span>
        <span class="chemin">admin/ressources_scientifique</span>
        <p style="margin-top:12px;color:var(--muted);font-size:16px">Dossier des ressources : ressources_scientifique</p>
      </div>
      <div class="bloc rv" style="--d:4">
        <h3>Accès</h3>
        <ul class="pts"><li>Membres reconnus comme scientifiques dans le système</li><li>Les autres rôles n’ont pas le bouton</li></ul>
      </div>
    </div>
    <p class="pied rv" style="--d:5">À vérifier avant la séance : le détail de chaque écran de cette page.</p>
  </section>

  <!-- 6 · Commission finance -->
  <section class="slide" data-titre="Commission finance">
    <p class="kicker rv" style="--d:0">3 · Commissions</p>
    <h2 class="rv" style="--d:1">Commission finance</h2>
    <p class="lead rv" style="--d:2">Paiements, saisie, justificatifs et trésorerie. La visibilité des montants dépend du rôle.</p>
    <div class="deux">
      <div class="bloc rv" style="--d:3">
        <h3>Pages du module</h3>
        <span class="chemin">finance/paiements</span>
        <span class="chemin">finance/saisie</span>
        <span class="chemin">finance/scanner · finance/verifier</span>
        <span class="chemin">finance/tresorerie · finance/rapport</span>
      </div>
      <div class="bloc rv" style="--d:4">
        <h3>Règles</h3>
        <ul class="pts"><li>Montants visibles selon le rôle</li><li>Suppression réservée au superadmin</li><li>Une commission peut retirer ou remettre, jamais supprimer</li></ul>
      </div>
    </div>
  </section>

  <!-- 7 · Commission sécurité -->
  <section class="slide" data-titre="Commission sécurité">
    <p class="kicker rv" style="--d:0">3 · Commissions</p>
    <h2 class="rv" style="--d:1">Commission sécurité</h2>
    <p class="lead rv" style="--d:2">Suivi des visiteurs qui entrent sur le site et des sorties du camp.</p>
    <div class="cartes">
      <div class="carte rv" style="--d:3"><h3>Visiteurs</h3><p>Page d’entrée du module.</p><span class="chemin">securite/visiteurs</span></div>
      <div class="carte rv" style="--d:4"><h3>Sorties du camp</h3><p>Suivi des sorties autorisées.</p><span class="chemin">securite/sorties</span></div>
    </div>
  </section>

  <!-- 8 · Commission santé -->
  <section class="slide" data-titre="Commission santé">
    <p class="kicker rv" style="--d:0">3 · Commissions</p>
    <h2 class="rv" style="--d:1">Commission santé</h2>
    <p class="lead rv" style="--d:2">Vue d’ensemble des participants et dossier santé de chacun.</p>
    <div class="cartes">
      <div class="carte rv" style="--d:3"><h3>Vue d’ensemble</h3><span class="chemin">sante/index</span></div>
      <div class="carte rv" style="--d:4"><h3>Dossier participant</h3><span class="chemin">sante/dossier</span></div>
    </div>
    <p class="pied rv" style="--d:5">Données sensibles : ne pas les projeter ni les copier dans un message.</p>
  </section>

  <!-- 9 · Commission protocole -->
  <section class="slide" data-titre="Commission protocole">
    <p class="kicker rv" style="--d:0">3 · Commissions</p>
    <h2 class="rv" style="--d:1">Commission protocole</h2>
    <p class="lead rv" style="--d:2">Liste des officiels attendus et enregistrement de leur arrivée, sur deux pages distinctes.</p>
    <div class="cartes">
      <div class="carte rv" style="--d:3"><h3>Consulter</h3><span class="chemin">protocole/officiels</span></div>
      <div class="carte rv" style="--d:4"><h3>Enregistrer une arrivée</h3><span class="chemin">protocole/enregistrer</span></div>
    </div>
  </section>

  <!-- 10 · JOSPIA TV -->
  <section class="slide" data-titre="JOSPIA TV">
    <p class="kicker rv" style="--d:0">4 · JOSPIA TV</p>
    <h2 class="rv" style="--d:1">Une seule antenne pour tout le monde</h2>
    <p class="lead rv" style="--d:2">La page publique diffuse la même image au même moment sur tous les appareils. Le rôle communication pilote l’antenne.</p>
    <div class="cartes">
      <div class="carte rv" style="--d:3"><h3>Pilotage</h3><p>Choisir le mode : Direct, Programme, Aléatoire ou Hors antenne.</p></div>
      <div class="carte rv" style="--d:4"><h3>Programme</h3><p>Activités et publicités avec horaires de début et de fin.</p></div>
      <div class="carte rv" style="--d:5"><h3>Playlist</h3><p>Ajouter, classer, retirer ou remettre les vidéos de diffusion aléatoire.</p></div>
    </div>
    <p class="pied rv" style="--d:6">Pilotage : /tv/pilotage · Public : jospia26.site/tv/ · Bouton : « Commission MIC (JOSPIA TV) »</p>
  </section>

  <!-- 11 · Règles -->
  <section class="slide sombre" data-titre="Règles de sécurité">
    <p class="kicker rv" style="--d:0">5 · Règles de sécurité</p>
    <h2 class="rv" style="--d:1">Ce que chacun doit respecter</h2>
    <ul class="pts">
      <li class="rv" style="--d:2">La suppression est réservée au superadmin. Une commission peut seulement retirer ou remettre un élément.</li>
      <li class="rv" style="--d:3">Les clés de diffusion vidéo sont secrètes : jamais dans un message ni sur une capture.</li>
      <li class="rv" style="--d:4">Un film d’un tiers n’est diffusé qu’avec l’autorisation écrite de ses ayants droit.</li>
      <li class="rv" style="--d:5">Les modifications passent par le déploiement contrôlé, jamais par une copie de fichiers à la main.</li>
    </ul>
    <p class="pied rv" style="--d:6">En cas de doute, demander au responsable du site avant d’agir.</p>
  </section>

  <!-- 12 · Clôture -->
  <section class="slide sombre" data-titre="Questions">
    <p class="kicker rv" style="--d:0">Questions</p>
    <h2 class="rv" style="--d:1">Merci</h2>
    <p class="lead rv" style="--d:2">Retour au tableau de bord : administration. Touches : flèches pour naviguer, F pour le plein écran, Échap pour quitter.</p>
  </section>
</div>

<nav class="barre" aria-label="Navigation de la présentation">
  <div class="groupe">
    <a href="<?= BASE_URL ?>/admin/administration" title="Quitter (Échap)">✕ Quitter</a>
    <button type="button" id="plein" title="Plein écran (F)">⛶</button>
  </div>
  <div class="groupe">
    <button type="button" id="prec" title="Précédent (←)">←</button>
    <span class="compteur" id="compteur" aria-live="polite">1 / 12</span>
    <button type="button" id="suiv" title="Suivant (→)">→</button>
  </div>
  <select id="sommaire" aria-label="Aller à une diapositive"></select>
</nav>

<script>
(function () {
  var slides = Array.prototype.slice.call(document.querySelectorAll('.slide'));
  var total = slides.length, idx = 0;
  var prec = document.getElementById('prec'), suiv = document.getElementById('suiv');
  var cpt = document.getElementById('compteur'), barre = document.getElementById('progression');
  var sommaire = document.getElementById('sommaire'), plein = document.getElementById('plein');
  var progression = document.getElementById('progression');

  slides.forEach(function (s, i) {
    var o = document.createElement('option');
    o.value = i; o.textContent = (i + 1) + '. ' + (s.getAttribute('data-titre') || '');
    sommaire.appendChild(o);
  });

  function aller(n, sansHistorique) {
    if (n < 0 || n >= total) return;
    slides[idx].classList.remove('actif');
    idx = n;
    slides[idx].classList.add('actif');
    slides[idx].scrollTop = 0;
    cpt.textContent = (idx + 1) + ' / ' + total;
    prec.disabled = idx === 0;
    suiv.disabled = idx === total - 1;
    sommaire.value = idx;
    progression.style.width = ((idx + 1) / total * 100) + '%';
    if (!sansHistorique) { try { history.replaceState(null, '', '#' + (idx + 1)); } catch (e) {} }
  }

  prec.addEventListener('click', function () { aller(idx - 1); });
  suiv.addEventListener('click', function () { aller(idx + 1); });
  sommaire.addEventListener('change', function () { aller(parseInt(sommaire.value, 10)); });

  function basculerPlein() {
    try {
      if (!document.fullscreenElement) { document.documentElement.requestFullscreen(); }
      else { document.exitFullscreen(); }
    } catch (e) {}
  }
  plein.addEventListener('click', basculerPlein);

  document.addEventListener('keydown', function (e) {
    if (e.target && e.target.tagName === 'SELECT') return;
    switch (e.key) {
      case 'ArrowRight': case 'PageDown': case ' ': case 'Enter': e.preventDefault(); aller(idx + 1); break;
      case 'ArrowLeft': case 'PageUp': e.preventDefault(); aller(idx - 1); break;
      case 'Home': e.preventDefault(); aller(0); break;
      case 'End': e.preventDefault(); aller(total - 1); break;
      case 'f': case 'F': basculerPlein(); break;
      case 'Escape': window.location.href = '<?= BASE_URL ?>/admin/administration'; break;
    }
  });

  var touchX = null;
  document.addEventListener('touchstart', function (e) { touchX = e.touches[0].clientX; }, { passive: true });
  document.addEventListener('touchend', function (e) {
    if (touchX === null) return;
    var dx = e.changedTouches[0].clientX - touchX;
    if (Math.abs(dx) > 50) aller(idx + (dx < 0 ? 1 : -1));
    touchX = null;
  }, { passive: true });

  var depart = parseInt((location.hash || '').replace('#', ''), 10);
  aller(isNaN(depart) ? 0 : Math.min(Math.max(depart - 1, 0), total - 1), true);
  slides.forEach(function (s, i) { if (i === idx) s.classList.add('actif'); });
})();
</script>
</body>
</html>
