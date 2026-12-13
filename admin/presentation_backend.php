<?php
// Présentation « fonctionnement du site » (back-end) pour la session 2 de la Bataille de Kirina.
// Réservée aux administrateurs : le contenu décrit l'organisation interne du site.
require_once __DIR__ . '/../includes/init.php';
exigerRole(['admin', 'superadmin']);

$slides = [
  ['Bataille de Kirina · Session 2', 'dark', 'Le fonctionnement du site JOSPIA 2026', null, 'Présentation du back-end : accès par rôle, commissions et JOSPIA TV', null, null],
  ['1 · Accès', 'light', 'Un seul site, un menu selon votre rôle', null, 'Chaque personne voit uniquement les boutons de son rôle. Le serveur vérifie aussi le rôle sur chaque page protégée : masquer un bouton ne suffit pas.', null, ['Public : accueil, inscription commission, inscription séminariste, JOSPIA TV.', 'Administration : tableau de bord, comité managérial, rapports, archives, gestion des utilisateurs.', 'Commissions : un bouton par commission (scientifique, finance, sécurité, santé, protocole, JOSPIA TV).']],
  ['2 · Architecture technique', 'light', 'Ce qui fait tourner le site', null, null, null, ['PHP sans framework : un dossier par module (finance, sante, securite, protocole, admin, espace, tv).', 'MariaDB : inscriptions, paiements, présences et état de JOSPIA TV.', 'Render : hébergement ; chaque mise à jour validée sur la branche principale est déployée automatiquement.', 'Adresse publique : jospia26.site (JOSPIA TV : jospia26.site/tv/).']],
  ['3 · Commissions', 'light', 'Commission scientifique', null, 'Espace réservé aux membres de la commission scientifique : ressources et travaux du volet scientifique.', 'Page : admin/commission_scientifique · Ressources : ressources_scientifique', null],
  ['3 · Commissions', 'light', 'Commission finance', null, 'Paiements, saisie et trésorerie. La visibilité des montants dépend du rôle de la personne.', 'Pages : finance/paiements, finance/saisie, finance/scanner, finance/verifier, finance/tresorerie, finance/rapport', null],
  ['3 · Commissions', 'light', 'Commission sécurité', null, 'Suivi des visiteurs et des sorties du camp.', 'Pages : securite/visiteurs, securite/sorties', null],
  ['3 · Commissions', 'light', 'Commission santé', null, 'Vue d’ensemble des participants et dossier santé de chacun. Accès réservé au rôle santé.', 'Pages : sante/index, sante/dossier', null],
  ['3 · Commissions', 'light', 'Commission protocole', null, 'Liste des officiels et enregistrement de leur arrivée, sur une page distincte.', 'Pages : protocole/officiels, protocole/enregistrer', null],
  ['4 · JOSPIA TV', 'light', 'JOSPIA TV : une seule antenne pour tout le monde', null, 'La page publique diffuse la même image au même moment sur tous les appareils. Le rôle communication pilote l’antenne.', 'Bouton : « Commission MIC (JOSPIA TV) » · Pilotage : /tv/pilotage · Public : jospia26.site/tv/', ['Pilotage : Direct, Programme, Aléatoire ou Hors antenne.', 'Programme : activités et publicités avec horaires de début et de fin.', 'Playlist : ajouter, classer, retirer ou remettre les vidéos de diffusion aléatoire.', 'Sans programme prévu, une vidéo de la playlist passe en boucle aléatoire ; un programme reprend l’antenne à l’heure prévue.']],
  ['5 · Règles de sécurité', 'dark', 'Ce que chacun doit respecter', null, null, 'En cas de doute, demander au responsable du site avant d’agir.', ['La suppression de quoi que ce soit est réservée au superadmin. Une commission peut seulement retirer ou remettre un élément.', 'Les clés de diffusion vidéo sont secrètes : ne jamais les écrire dans un message ni les montrer sur une capture.', 'Un film d’un tiers n’est diffusé qu’avec l’autorisation écrite de ses ayants droit.', 'Les modifications passent par le déploiement contrôlé, jamais par une copie de fichiers à la main.']],
];
$total = count($slides);
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Kirina 2 – Fonctionnement du site</title>
<style>
  :root { --ink:#14213D; --paper:#FBFBF8; --panel:#ECEAE2; --accent:#E8A33D; --accent-text:#8A5200; --muted:#4A5568; --muted-dark:#C9D3E3; }
  * { box-sizing: border-box; }
  html, body { margin:0; height:100%; background:#0b1222; font-family:'Inter', Arial, sans-serif; }
  .deck { position:relative; width:100vw; height:100vh; overflow:hidden; }
  .slide { position:absolute; inset:0; display:none; flex-direction:column; gap:28px; padding:clamp(24px,6vw,96px); overflow:auto; color:var(--ink); background:var(--paper); }
  .slide.actif { display:flex; }
  .slide.dark { background:var(--ink); color:var(--paper); }
  .slide h1, .slide h2 { font-family:'Space Grotesk', Arial, sans-serif; margin:0; line-height:1.1; font-weight:700; }
  .slide h1 { font-size:clamp(40px,6vw,96px); }
  .slide h2 { font-size:clamp(32px,4.5vw,64px); }
  .slide p { margin:0; font-size:clamp(18px,2vw,28px); line-height:1.4; }
  .kicker { font-size:clamp(16px,1.6vw,22px) !important; font-weight:600; color:var(--accent-text); }
  .slide.dark .kicker { color:var(--accent); }
  .lead { color:var(--muted); max-width:1200px; }
  .slide.dark .lead { color:var(--muted-dark); }
  .pied { margin-top:auto; font-size:16px !important; color:var(--muted); }
  .slide.dark .pied { color:var(--muted-dark); }
  .route { font-size:16px !important; font-weight:600; color:var(--accent-text); }
  ul.pts { margin:0; padding-left:28px; font-size:clamp(18px,2vw,28px); line-height:1.5; display:flex; flex-direction:column; gap:10px; }
  .barre { position:absolute; left:0; right:0; bottom:0; display:flex; align-items:center; justify-content:space-between; gap:12px; padding:12px 16px; background:#0b1222; color:#e5e9f2; font-size:16px; }
  .barre button, .barre a { background:#1d2b4a; color:#fff; border:0; border-radius:8px; padding:10px 16px; font-size:16px; cursor:pointer; text-decoration:none; }
  .barre button:disabled { opacity:.4; cursor:default; }
  .compteur { min-width:90px; text-align:center; }
</style>
</head>
<body>
<div class="deck" id="deck">
<?php foreach ($slides as $i => $s): [$kick, $cl, $titre, $titre2, $lead, $pied, $pts] = $s; unset($titre2); ?>
  <section class="slide <?= $cl ?><?= $i === 0 ? ' actif' : '' ?>" data-index="<?= $i ?>" lang="fr">
    <p class="kicker"><?= htmlspecialchars($kick, ENT_QUOTES, 'UTF-8') ?></p>
    <?php if ($i === 0): ?>
      <h1><?= htmlspecialchars($titre, ENT_QUOTES, 'UTF-8') ?></h1>
      <p class="lead"><?= htmlspecialchars($lead, ENT_QUOTES, 'UTF-8') ?></p>
    <?php else: ?>
      <h2><?= htmlspecialchars($titre, ENT_QUOTES, 'UTF-8') ?></h2>
      <?php if ($lead): ?><p class="lead"><?= htmlspecialchars($lead, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <?php endif; ?>
    <?php if ($pts): ?>
      <ul class="pts"><?php foreach ($pts as $p): ?><li><?= htmlspecialchars($p, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if ($i === 0): ?><p class="pied">Comité d’organisation · Collège La Perruche, Anyama · 13 décembre 2026</p><?php elseif ($pied): ?><p class="pied"><?= htmlspecialchars($pied, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
  </section>
<?php endforeach; ?>
  <div class="barre">
    <a href="<?= BASE_URL ?>/admin/administration">Quitter</a>
    <button type="button" id="prec">← Précédent</button>
    <span class="compteur" id="compteur">1 / <?= $total ?></span>
    <button type="button" id="suiv">Suivant →</button>
  </div>
</div>
<script>
(function () {
  var slides = document.querySelectorAll('.slide');
  var idx = 0, total = slides.length;
  var prec = document.getElementById('prec'), suiv = document.getElementById('suiv'), cpt = document.getElementById('compteur');
  function aller(n) {
    if (n < 0 || n >= total) return;
    slides[idx].classList.remove('actif');
    idx = n;
    slides[idx].classList.add('actif');
    slides[idx].scrollTop = 0;
    cpt.textContent = (idx + 1) + ' / ' + total;
    prec.disabled = idx === 0;
    suiv.disabled = idx === total - 1;
  }
  prec.addEventListener('click', function () { aller(idx - 1); });
  suiv.addEventListener('click', function () { aller(idx + 1); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowRight' || e.key === 'PageDown' || e.key === ' ') { e.preventDefault(); aller(idx + 1); }
    if (e.key === 'ArrowLeft' || e.key === 'PageUp') { e.preventDefault(); aller(idx - 1); }
  });
  prec.disabled = true;
})();
</script>
</body>
</html>
