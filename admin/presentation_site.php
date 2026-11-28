<?php
require_once __DIR__ . '/../includes/init.php';
if (!defined('PRESENTATION_PUBLIQUE')) { exigerRole(['admin', 'superadmin']); }

/* Chiffres réels du site (affichés en direct sur la diapositive « tableau de bord »). */
$chiffres = ['seminaristes' => 0, 'membres' => 0, 'tests' => 0, 'places' => 0];
try {
    $n = function ($sql) use ($pdo) { try { return (int)$pdo->query($sql)->fetchColumn(); } catch (Throwable $e) { return 0; } };
    $chiffres = [
        'seminaristes' => $n("SELECT COUNT(*) FROM seminaristes"),
        'membres' => $n("SELECT COUNT(*) FROM membres_commission"),
        'tests' => $n("SELECT COUNT(*) FROM seminaristes WHERE test_complete = 1"),
        'places' => $n("SELECT COALESCE(SUM(capacite),0) FROM dortoirs"),
    ];
} catch (Throwable $e) {}

/* Trois vraies questions du test d'entrée, tirées au hasard à chaque ouverture. */
$questions = [];
$f = __DIR__ . '/../includes/data/test_entree_2026.json';
if (is_file($f)) {
    $tout = json_decode((string)file_get_contents($f), true) ?: [];
    shuffle($tout);
    foreach (array_slice($tout, 0, 3) as $q) {
        $questions[] = ['q' => $q['enonce'], 'o' => ['A' => $q['a'], 'B' => $q['b'], 'C' => $q['c'], 'D' => $q['d']], 'r' => strtoupper($q['rep'])];
    }
}
$site = rtrim(function_exists('urlSite') ? urlSite() : '', '/');
if ($site === '') $site = 'https://jospia26.site';
$B = BASE_URL;
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap">
<title>Présentation du site — JOSPIA 2026</title>
<style>
:root{--vh:1vh;--v:#385745;--vf:#2A4636;--vc:#46705a;--o:#FD7521;--oc:#FF9A4D;--b:#fff;--g:rgba(255,255,255,.09);--gb:rgba(255,255,255,.2);--ok:#7be0a6;--ko:#ff8a7a}
*{box-sizing:border-box;margin:0;padding:0}
html,body{width:100%;height:100%;overflow:hidden;background:var(--v);color:var(--b);font-family:'Poppins','Inter',system-ui,'Segoe UI',Arial,sans-serif;-webkit-tap-highlight-color:transparent;touch-action:manipulation;overscroll-behavior:none}
.fond{position:fixed;inset:0;background:radial-gradient(ellipse at 20% 0,#46705a 0,transparent 60%),radial-gradient(ellipse at 100% 100%,#2c4a3a 0,transparent 60%),#385745}
.fond::after{content:"";position:absolute;inset:0;opacity:.7;background:url("data:image/svg+xml,%3Csvg%20xmlns%3D%27http%3A//www.w3.org/2000/svg%27%20width%3D%27160%27%20height%3D%27160%27%20viewBox%3D%270%200%20160%20160%27%20fill%3D%27none%27%20stroke%3D%27white%27%20stroke-opacity%3D%27.06%27%20stroke-width%3D%273%27%3E%3Ccircle%20cx%3D%2740%27%20cy%3D%2740%27%20r%3D%2726%27/%3E%3Ccircle%20cx%3D%2740%27%20cy%3D%2740%27%20r%3D%2712%27/%3E%3Cpath%20d%3D%27M120%2014l26%2026-26%2026-26-26z%27/%3E%3Cpath%20d%3D%27M14%20120h52M40%2094v52M22%20102l36%2036M58%20102l-36%2036%27/%3E%3Ccircle%20cx%3D%27120%27%20cy%3D%27120%27%20r%3D%2726%27/%3E%3Cpath%20d%3D%27M94%20120h52M120%2094v52%27/%3E%3C/svg%3E") 0 0/160px 160px}
.barre{position:fixed;top:0;left:0;height:5px;width:0;background:linear-gradient(90deg,var(--o),var(--oc));transition:width .5s;z-index:30}
.haut{position:fixed;top:5px;left:0;right:0;z-index:20;display:flex;justify-content:center;padding:4px 12px 0;pointer-events:none}
.haut img{width:min(100vw - 24px,520px,calc(var(--vh)*62));height:auto;display:block;filter:drop-shadow(0 2px 6px rgba(0,0,0,.25))}
#scene{position:fixed;inset:0;z-index:5}
.slide{position:absolute;inset:0;display:none;align-items:center;overflow:hidden;padding:calc(var(--vh)*13) clamp(14px,4vw,56px) calc(var(--vh)*11)}
.slide.actif{display:flex;animation:ent .55s cubic-bezier(.2,.8,.2,1) both}
@keyframes ent{from{opacity:0;transform:translateY(22px) scale(.985)}}
.contenu{width:100%;max-width:1240px;margin:0 auto;display:flex;flex-direction:column;justify-content:center;gap:clamp(8px,1.6vh,18px)}
.eyebrow{align-self:flex-start;font-size:clamp(.62rem,1.5vh,.85rem);font-weight:700;letter-spacing:.22em;color:var(--o);text-transform:uppercase}
h1{font-size:clamp(1.7rem,6vh,4rem);font-weight:800;line-height:1.08;letter-spacing:-.01em}
h2{font-size:clamp(1.25rem,4.3vh,2.5rem);font-weight:800;line-height:1.12}
h1 em,h2 em{font-style:normal;color:var(--o)}
.sous{font-size:clamp(.78rem,2.1vh,1.15rem);opacity:.85;max-width:62ch;line-height:1.5}
.cols>*{min-width:0}
.cols{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:clamp(12px,2.4vw,34px);align-items:center}
.cols.t{grid-template-columns:minmax(0,1.1fr) minmax(0,.9fr)}
@media(max-width:820px){.cols,.cols.t{grid-template-columns:minmax(0,1fr)}}
.carte{background:var(--g);border:1px solid var(--gb);border-radius:18px;padding:clamp(10px,2vh,20px);backdrop-filter:blur(4px)}
.pts{list-style:none;display:flex;flex-direction:column;gap:clamp(5px,1.1vh,12px)}
.pts li{display:flex;gap:10px;align-items:flex-start;font-size:clamp(.74rem,2vh,1.08rem);line-height:1.4}
.pts li i{flex:none;width:1.5em;height:1.5em;border-radius:50%;background:var(--o);color:#fff;font:700 .78em/1.5em Poppins,sans-serif;text-align:center;font-style:normal}
.pts li b{color:var(--oc)}
[data-s]{opacity:0;transform:translateY(18px);transition:opacity .5s,transform .5s;pointer-events:none}
[data-s].on{opacity:1;transform:none;pointer-events:auto}
.btn{display:inline-flex;align-items:center;gap:8px;border:0;border-radius:999px;padding:.6em 1.2em;font:600 clamp(.72rem,1.9vh,.98rem) Poppins,sans-serif;background:var(--o);color:#fff;cursor:pointer;text-decoration:none;transition:transform .15s,filter .15s}
.btn:hover{transform:translateY(-2px);filter:brightness(1.08)}
.btn.s{background:transparent;border:1.5px solid var(--gb);color:#fff}
.btn.s.on{background:#fff;color:var(--vf);border-color:#fff}
.chips{display:flex;flex-wrap:wrap;gap:8px}
.pill{display:inline-block;padding:.25em .75em;border-radius:999px;background:rgba(253,117,33,.18);border:1px solid rgba(253,117,33,.5);color:#ffd2b0;font-size:clamp(.6rem,1.5vh,.8rem);font-weight:600}
.lien{margin-top:4px;font-size:clamp(.62rem,1.55vh,.82rem);opacity:.8}
.lien a{color:var(--oc);text-decoration:none;font-weight:600;border-bottom:1px dashed var(--oc)}
/* ouverture / fin */
.ouv{align-items:center;text-align:center}
.ouv img.logo{width:min(66vw,calc(var(--vh)*30),400px);height:auto;background:#fff;border-radius:22px;padding:clamp(8px,1.8vh,18px) clamp(14px,3vh,30px);box-shadow:0 14px 40px rgba(0,0,0,.35)}
.ouv .eyebrow{align-self:center}
.ouv .url{font-weight:700;font-size:clamp(.9rem,2.6vh,1.4rem);background:var(--o);padding:.3em 1.1em;border-radius:999px;display:inline-block}
/* tuiles de la diapositive 2 */
.tuiles{display:grid;grid-template-columns:repeat(3,1fr);gap:clamp(8px,1.6vh,16px)}
@media(max-width:700px){.tuiles{grid-template-columns:repeat(2,1fr)}}
.tu{padding:clamp(8px,1.8vh,18px);border-radius:16px;background:var(--g);border:1px solid var(--gb)}
.tu .ic{font-size:clamp(1.3rem,4.4vh,2.4rem);line-height:1}
.tu h3{font-size:clamp(.78rem,2.2vh,1.15rem);margin:.35em 0 .2em}
.tu p{font-size:clamp(.62rem,1.55vh,.84rem);opacity:.85;line-height:1.35}
.tu s{opacity:.55}.tu b{color:var(--oc)}
/* parcours */
.etapes{display:flex;flex-wrap:wrap;gap:8px}
.etapes button{flex:1 1 auto;border:1.5px solid var(--gb);background:var(--g);color:#fff;border-radius:14px;padding:.55em .8em;font:600 clamp(.64rem,1.65vh,.88rem) Poppins,sans-serif;cursor:pointer;transition:.2s;text-align:left}
.etapes button b{display:block;color:var(--oc);font-size:.8em}
.etapes button.on{background:#fff;color:var(--vf);border-color:#fff;transform:translateY(-3px)}
.etapes button.on b{color:var(--o)}
.tel{width:min(100%,300px);margin:0 auto;border-radius:30px;background:#10261b;padding:10px;box-shadow:0 18px 50px rgba(0,0,0,.4);border:2px solid rgba(255,255,255,.18)}
.ecran{background:#fff;color:#14301F;border-radius:22px;padding:14px;min-height:clamp(200px,34vh,330px);display:flex;flex-direction:column;gap:8px;font-size:clamp(.66rem,1.6vh,.84rem)}
.ecran h4{font-size:1.05em;color:var(--v)}
.ecran .ln{height:30px;border-radius:8px;background:#eef3ef;border:1px solid #d3ddd6;display:flex;align-items:center;padding:0 10px;color:#5b6f62}
.ecran .bt{margin-top:auto;background:var(--o);color:#fff;border-radius:999px;text-align:center;padding:.6em;font-weight:700}
.ecran .ok{background:#e4f6ec;color:#176c3f;border-radius:10px;padding:8px 10px;font-weight:600}
.anim{animation:ent .45s both}
/* démo ticket */
.champ{display:flex;gap:8px;flex-wrap:wrap}
.champ input{flex:1 1 150px;min-width:0;padding:.7em 1em;border-radius:12px;border:2px solid var(--gb);background:rgba(0,0,0,.18);color:#fff;font:700 clamp(.9rem,2.4vh,1.3rem) Poppins,sans-serif;letter-spacing:.12em;text-transform:uppercase}
.champ input:focus{outline:none;border-color:var(--o)}
.verdict{min-height:3.4em;border-radius:14px;padding:.8em 1em;font-weight:600;font-size:clamp(.72rem,1.9vh,1rem);line-height:1.35;background:rgba(0,0,0,.15);border:1px dashed var(--gb)}
.verdict.ok{background:rgba(123,224,166,.16);border:1px solid var(--ok);color:#c9f7dc}
.verdict.ko{background:rgba(255,138,122,.14);border:1px solid var(--ko);color:#ffd2cb}
/* ticket visuel */
.tk{position:relative;display:flex;border-radius:16px;overflow:hidden;background:#fff;color:#14301F;box-shadow:0 14px 34px rgba(0,0,0,.35);min-height:clamp(78px,15vh,120px)}
.tk .souche{width:24%;background:var(--o);color:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;font-weight:800;border-right:3px dashed #fff;padding:6px;text-align:center;font-size:clamp(.6rem,1.5vh,.8rem)}
.tk .souche b{font-size:2.1em;line-height:1}
.tk .corps{flex:1;padding:10px 14px;display:flex;flex-direction:column;justify-content:center}
.tk .corps small{color:var(--o);font-weight:700;letter-spacing:.18em;font-size:clamp(.55rem,1.3vh,.7rem)}
.tk .corps strong{font-size:clamp(.82rem,2.4vh,1.35rem);color:var(--v)}
.tk .num{font-weight:800;font-size:clamp(1.1rem,3.6vh,2rem);color:var(--o);letter-spacing:.06em}
.lettres{display:flex;gap:8px;flex-wrap:wrap}
.souches{display:grid;grid-template-columns:repeat(5,1fr);gap:8px}
.sc{border-radius:12px;background:var(--g);border:1px solid var(--gb);padding:.5em .3em;text-align:center;font-size:clamp(.58rem,1.5vh,.8rem);font-weight:600;animation:ent .4s both}
.sc b{display:block;color:var(--oc);font-size:1.1em}
@media(max-width:560px){.souches{grid-template-columns:repeat(3,1fr)}}
/* reçu */
.recu{background:#fff;color:#14301F;border-radius:16px;padding:14px;position:relative;overflow:hidden;box-shadow:0 14px 34px rgba(0,0,0,.35);display:flex;gap:14px;align-items:center}
.recu img{width:clamp(88px,22vh,170px);height:auto;border-radius:8px;display:block}
.recu h4{color:var(--v);font-size:clamp(.82rem,2vh,1.1rem)}
.recu p{font-size:clamp(.62rem,1.6vh,.85rem);margin-top:2px;color:#41584b}
.scan{position:absolute;left:0;right:0;height:4px;background:var(--o);box-shadow:0 0 14px 4px rgba(253,117,33,.7);top:-6px;opacity:0}
.scan.go{opacity:1;animation:sc 1.4s ease-in-out}
@keyframes sc{0%{top:-6px}50%{top:100%}100%{top:-6px}}
/* quiz */
.qz{display:flex;flex-direction:column;gap:8px}
.qz h4{font-size:clamp(.82rem,2.3vh,1.2rem);line-height:1.35}
.qz .o{display:flex;gap:10px;align-items:center;text-align:left;border:1.5px solid var(--gb);background:var(--g);color:#fff;border-radius:12px;padding:.55em .8em;font:500 clamp(.7rem,1.8vh,.95rem) Poppins,sans-serif;cursor:pointer;transition:.2s}
.qz .o b{flex:none;width:1.8em;height:1.8em;border-radius:50%;background:rgba(255,255,255,.18);display:grid;place-items:center;font-size:.85em}
.qz .o:hover{border-color:#fff}
.qz .o.bon{background:rgba(123,224,166,.22);border-color:var(--ok)}.qz .o.mauvais{background:rgba(255,138,122,.2);border-color:var(--ko)}
.qz .prog{height:7px;border-radius:9px;background:rgba(255,255,255,.18);overflow:hidden}.qz .prog i{display:block;height:100%;width:0;background:var(--o);transition:width .5s}
/* visuels */
.duo{display:flex;gap:clamp(8px,2vw,22px);justify-content:center;align-items:center}
.duo img{max-height:calc(var(--vh)*50);max-width:46%;height:auto;border-radius:12px;box-shadow:0 14px 34px rgba(0,0,0,.4);background:#fff}
/* commissions */
.grille{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
@media(max-width:560px){.grille{grid-template-columns:repeat(2,1fr)}}
.grille button{border:1.5px solid var(--gb);background:var(--g);color:#fff;border-radius:14px;padding:.6em .4em;font:600 clamp(.62rem,1.6vh,.86rem) Poppins,sans-serif;cursor:pointer;transition:.2s}
.grille button span{display:block;font-size:1.7em;margin-bottom:2px}
.grille button.on{background:#fff;color:var(--vf);border-color:#fff;transform:translateY(-3px)}
/* chiffres */
.chif{display:grid;grid-template-columns:repeat(2,1fr);gap:10px}
.chif div{background:var(--g);border:1px solid var(--gb);border-radius:16px;padding:clamp(8px,2vh,18px);text-align:center}
.chif b{display:block;font-size:clamp(1.6rem,6.5vh,3.6rem);font-weight:800;color:var(--o);line-height:1}
.chif small{font-size:clamp(.6rem,1.5vh,.82rem);opacity:.85}
/* sortie */
.flux{display:flex;gap:6px;align-items:stretch}
.flux div{flex:1;text-align:center;border-radius:12px;padding:.6em .3em;background:var(--g);border:1.5px solid var(--gb);font-size:clamp(.58rem,1.45vh,.8rem);font-weight:600;opacity:.45;transition:.4s}
.flux div span{display:block;font-size:1.7em}
.flux div.fait{opacity:1;background:rgba(123,224,166,.16);border-color:var(--ok)}
.flux div.cour{opacity:1;background:#fff;color:var(--vf);border-color:#fff;transform:translateY(-4px)}
/* présence en direct */
.qrbox{background:#fff;border-radius:22px;padding:clamp(8px,1.6vh,16px);display:inline-block;box-shadow:0 18px 50px rgba(0,0,0,.4)}
.qrbox img{display:block;width:min(70vw,calc(var(--vh)*40),340px);height:auto}
.live{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
.live div{background:var(--g);border:1px solid var(--gb);border-radius:14px;text-align:center;padding:.6em .3em}
.live b{display:block;font-size:clamp(1.3rem,5.5vh,3rem);font-weight:800;color:var(--o);line-height:1}
.live small{font-size:clamp(.56rem,1.4vh,.78rem);opacity:.85}
.point{display:inline-block;width:.7em;height:.7em;border-radius:50%;background:#ff4d4d;margin-right:6px;animation:cl 1.2s infinite}
@keyframes cl{50%{opacity:.2}}
/* démo directe */
.acces{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
@media(max-width:620px){.acces{grid-template-columns:repeat(2,1fr)}}
.acces a{display:block;text-decoration:none;color:#fff;background:var(--g);border:1.5px solid var(--gb);border-radius:16px;padding:clamp(8px,1.8vh,16px);transition:.2s}
.acces a:hover{background:#fff;color:var(--vf);transform:translateY(-3px)}
.acces a span{font-size:clamp(1.3rem,4vh,2.2rem);display:block}
.acces a b{display:block;font-size:clamp(.72rem,1.9vh,1rem)}
.acces a small{font-size:clamp(.58rem,1.4vh,.78rem);opacity:.8}
/* barre du bas */
.bas{position:fixed;left:0;right:0;bottom:0;z-index:25;display:flex;justify-content:space-between;align-items:center;gap:10px;padding:8px clamp(10px,3vw,30px) calc(8px + env(safe-area-inset-bottom));background:linear-gradient(transparent,rgba(16,38,27,.7))}
.nav{display:flex;gap:8px;align-items:center}
.nav button,.nav a{width:42px;height:42px;border-radius:50%;border:0;background:var(--o);color:#fff;font-size:1.2rem;cursor:pointer;display:grid;place-items:center;text-decoration:none}
.nav button:disabled{opacity:.3;cursor:default}
.nav .sec{background:rgba(255,255,255,.18)}
.cpt{font-weight:600;font-size:.8rem;opacity:.85;min-width:3.4em;text-align:right}
.points{display:flex;gap:5px;flex-wrap:wrap;justify-content:center}
.points span{width:9px;height:9px;border-radius:50%;background:rgba(255,255,255,.28);cursor:pointer;transition:.3s}
.points span.on{background:var(--o);transform:scale(1.5)}
@media(max-width:560px){.points{display:none}}
</style>
</head>
<body>
<div class="fond"></div><div class="barre" id="barre"></div>
<div class="haut"><img src="<?= $B ?>/assets/img/pres_bandeau.png" alt="AEEMCI · JOSPIA 2026"></div>
<div id="scene">

<!-- 1 · Ouverture -->
<section class="slide" data-steps="1"><div class="contenu ouv">
  <img class="logo" src="<?= $B ?>/assets/img/pres_logo.png" alt="JOSPIA 2026">
  <span class="eyebrow">15<sup>e</sup> édition · AEEMCI</span>
  <h1>Le site officiel des <em>JOSPIA 2026</em></h1>
  <p class="sous">Inscriptions, paiements, tickets, test d'entrée, badges, rapports : tout le séminaire, au même endroit.</p>
  <span class="url">jospia26.site</span>
  <p class="sous" style="font-size:clamp(.66rem,1.7vh,.9rem)">Présenté par la commission Administration</p>
</div></section>

<!-- 2 · Pourquoi -->
<section class="slide" data-steps="7"><div class="contenu">
  <span class="eyebrow">Pourquoi un site ?</span>
  <h2>Passer des fiches papier à <em>un seul outil</em></h2>
  <div class="tuiles">
    <div class="tu" data-s="1"><div class="ic">📝</div><h3>Inscriptions</h3><p><s>Fiches papier</s><br><b>Formulaire en ligne</b>, matricule et dortoir automatiques</p></div>
    <div class="tu" data-s="2"><div class="ic">🎟️</div><h3>Tickets</h3><p><s>Risque de fraude</s><br><b>500 tickets contrôlés</b>, un ticket = une inscription</p></div>
    <div class="tu" data-s="3"><div class="ic">💳</div><h3>Paiements</h3><p><s>Reçus à la main</s><br><b>Reçu avec QR code</b> vérifiable par scan</p></div>
    <div class="tu" data-s="4"><div class="ic">🧠</div><h3>Test d'entrée</h3><p><s>Une feuille pour tous</s><br><b>Test personnalisé</b> pour chaque séminariste</p></div>
    <div class="tu" data-s="5"><div class="ic">🪪</div><h3>Badges et diplômes</h3><p><s>Montage manuel</s><br><b>Générés automatiquement</b> avec la photo</p></div>
    <div class="tu" data-s="6"><div class="ic">📊</div><h3>Suivi et rapports</h3><p><s>Messages dispersés</s><br><b>Rapports journaliers</b> et tableau de bord</p></div>
  </div>
</div></section>

<!-- 3 · Parcours -->
<section class="slide" data-steps="1"><div class="contenu">
  <span class="eyebrow">Parcours du séminariste</span>
  <h2>De l'inscription au badge, <em>en 6 étapes</em></h2>
  <p class="sous">Touchez une étape pour voir ce que le séminariste voit à l'écran.</p>
  <div class="cols t">
    <div class="etapes" id="etapes"></div>
    <div class="tel"><div class="ecran" id="ecranEtape"></div></div>
  </div>
</div></section>

<!-- 4 · Ticket -->
<section class="slide" data-steps="1"><div class="contenu">
  <span class="eyebrow">Étape 1 · À essayer en direct</span>
  <h2>Pas de ticket valide, <em>pas d'inscription</em></h2>
  <div class="cols">
    <div style="display:flex;flex-direction:column;gap:10px">
      <p class="sous">Le séminariste saisit le numéro de son ticket. Le site vérifie qu'il existe et qu'il n'a pas déjà servi.</p>
      <div class="champ"><input id="tkIn" maxlength="6" placeholder="Ex : AS042" autocomplete="off" spellcheck="false"><button class="btn" id="tkOk" type="button">Vérifier</button></div>
      <div class="chips"><button class="btn s" data-t="AS042" type="button">AS042</button><button class="btn s" data-t="KI007" type="button">KI007</button><button class="btn s" data-t="ZZ999" type="button">ZZ999</button></div>
      <div class="verdict" id="tkVerdict">Saisissez un numéro ou touchez un exemple.</div>
    </div>
    <div style="display:flex;flex-direction:column;gap:10px">
      <div class="tk"><div class="souche"><span>SOUCHE</span><b id="tkL">AS</b><span>n° <span id="tkN">042</span></span></div><div class="corps"><small>15<sup>e</sup> ÉDITION · AEEMCI</small><strong>JOSPIA 2026</strong><span class="num" id="tkNum">AS042</span></div></div>
      <p class="lien">Démonstration : « KI007 » est un ticket déjà utilisé, « ZZ999 » n'existe pas.</p>
    </div>
  </div>
</div></section>

<!-- 5 · 500 tickets -->
<section class="slide" data-steps="1"><div class="contenu">
  <span class="eyebrow">Commission finance</span>
  <h2><em>500 tickets</em> en 5 séries</h2>
  <p class="sous">Chaque série compte 5 souches de 20 tickets. La commission finance génère les lots, avec une page de garde par souche. Touchez une série.</p>
  <div class="lettres" id="lettres"></div>
  <div class="souches" id="souches"></div>
  <div class="chips"><span class="pill">20 tickets par lot</span><span class="pill">Jamais deux fois la même lettre de suite</span><span class="pill">Suppression impossible pour la finance</span></div>
</div></section>

<!-- 6 · Paiement -->
<section class="slide" data-steps="1"><div class="contenu">
  <span class="eyebrow">Étape 3 · Finance</span>
  <h2>Un reçu qu'on peut <em>vérifier en un scan</em></h2>
  <div class="cols">
    <ul class="pts">
      <li><i>1</i><span>Le séminariste remet les frais en espèces à la commission Finance.</span></li>
      <li><i>2</i><span>La finance valide le paiement, le séminariste reçoit son <b>reçu avec QR code</b>.</span></li>
      <li><i>3</i><span>Les identifiants de connexion sont <b>créés après le paiement</b>.</span></li>
      <li><i>4</i><span>Le scanner vérifie n'importe quel reçu, tout de suite.</span></li>
    </ul>
    <div style="display:flex;flex-direction:column;gap:10px;align-items:stretch">
      <div class="recu" id="recu"><div class="scan" id="scan"></div><img src="<?= $B ?>/assets/img/pres_site/qr_site.png" alt="QR code du reçu"><div><h4>REÇU DE PAIEMENT</h4><p>JOSPIA 2026 · N° 000123</p><p><b>Exemple :</b> KOUASSI Yao</p><p id="recuEtat" style="font-weight:700;margin-top:6px">En attente de vérification</p></div></div>
      <button class="btn" id="scanBtn" type="button">📷 Scanner ce reçu</button>
    </div>
  </div>
</div></section>

<!-- 7 · Test d'entrée -->
<section class="slide" data-steps="1"><div class="contenu">
  <span class="eyebrow">Étape 4 · À essayer en direct</span>
  <h2>Le <em>test d'entrée</em> en ligne</h2>
  <div class="cols t">
    <div class="carte qz" id="qz"></div>
    <ul class="pts">
      <li><i>✓</i><span><b>500 questions</b>, 50 questionnaires.</span></li>
      <li><i>✓</i><span>Avec plus de 450 personnes, <b>personne ne reçoit le même test</b> : questionnaires tirés au sort, réponses mélangées.</span></li>
      <li><i>✓</i><span>Accessible dès l'inscription, <b>même avant la validation du paiement</b>.</span></li>
      <li><i>✓</i><span>La note donne le <b>niveau</b> du séminariste.</span></li>
    </ul>
  </div>
</div></section>

<!-- 8 · Badges -->
<section class="slide" data-steps="1"><div class="contenu">
  <span class="eyebrow">Étape 6 · Génération automatique</span>
  <h2>Badges et diplômes, <em>prêts à imprimer</em></h2>
  <div class="cols">
    <div class="duo"><img src="<?= $B ?>/assets/img/modeles/badge_seminariste.webp" alt="Badge séminariste"><img src="<?= $B ?>/assets/img/modeles/certificat_seminariste.jpg" alt="Diplôme"></div>
    <ul class="pts">
      <li><i>✓</i><span>Générés <b>automatiquement</b> avec nom, photo et matricule.</span></li>
      <li><i>✓</i><span>Un badge pour les séminaristes et un pour les membres de commission.</span></li>
      <li><i>✓</i><span>Téléchargeables en PDF, ou imprimés par lots par l'administration.</span></li>
      <li><i>✓</i><span>Publiés <b>au moment choisi</b> par l'administration.</span></li>
    </ul>
  </div>
</div></section>

<!-- 9 · Commissions -->
<section class="slide" data-steps="1"><div class="contenu">
  <span class="eyebrow">Chaque commission a son espace</span>
  <h2>Un compte, <em>les bons outils</em></h2>
  <p class="sous">Touchez une commission pour voir ce qu'elle gère sur le site.</p>
  <div class="cols t">
    <div class="grille" id="grille"></div>
    <div class="carte" id="detCom" style="min-height:clamp(120px,26vh,240px)"></div>
  </div>
</div></section>

<!-- 10 · Tableau de bord -->
<section class="slide" data-steps="1"><div class="contenu">
  <span class="eyebrow">Tableau de bord · chiffres réels</span>
  <h2>Le séminaire <em>en un coup d'œil</em></h2>
  <div class="chif">
    <div><b data-cu="<?= (int)$chiffres['seminaristes'] ?>">0</b><small>Séminaristes inscrits</small></div>
    <div><b data-cu="<?= (int)$chiffres['membres'] ?>">0</b><small>Membres de commission</small></div>
    <div><b data-cu="<?= (int)$chiffres['tests'] ?>">0</b><small>Tests d'entrée complétés</small></div>
    <div><b data-cu="<?= (int)$chiffres['places'] ?>">0</b><small>Places en dortoir</small></div>
  </div>
  <p class="lien">Ces chiffres sont lus en direct dans la base du site.</p>
</div></section>

<!-- 11 · Sortie du camp -->
<section class="slide" data-steps="1"><div class="contenu">
  <span class="eyebrow">Sécurité · À essayer en direct</span>
  <h2>La <em>sortie du camp</em> encadrée</h2>
  <div class="flux" id="flux"></div>
  <div class="cols">
    <div class="verdict" id="fluxTxt"></div>
    <div style="display:flex;gap:10px;flex-wrap:wrap"><button class="btn" id="fluxSuiv" type="button">Faire avancer la demande →</button><button class="btn s" id="fluxRaz" type="button">Recommencer</button></div>
  </div>
  <div class="chips"><span class="pill">Visiteurs : arrivée et sortie notées</span><span class="pill">Aucune sortie sans accord du MG / MGA</span></div>
</div></section>

<!-- 12 · Confiance -->
<section class="slide" data-steps="5"><div class="contenu">
  <span class="eyebrow">Fiabilité et sécurité</span>
  <h2>Chacun voit <em>ce qui le concerne</em></h2>
  <div class="tuiles">
    <div class="tu" data-s="1"><div class="ic">🔐</div><h3>Accès par rôle</h3><p>Finance, scientifique, sécurité, protocole, MG : chaque compte a ses pages.</p></div>
    <div class="tu" data-s="2"><div class="ic">🧾</div><h3>Journal d'activité</h3><p>Qui a fait quoi, sur qui, et quand.</p></div>
    <div class="tu" data-s="3"><div class="ic">🛡️</div><h3>Anti-fraude</h3><p>Tickets uniques, tests personnalisés, reçus vérifiables.</p></div>
    <div class="tu" data-s="4"><div class="ic">📑</div><h3>Rapports journaliers</h3><p>Chaque commission rend compte au comité managérial.</p></div>
    <div class="tu" data-s="5"><div class="ic">📱</div><h3>Tous les écrans</h3><p>Téléphone, tablette ou ordinateur : le site s'adapte.</p></div>
  </div>
</div></section>

<!-- 13 · Présence en direct -->
<section class="slide" data-steps="1"><div class="contenu">
  <span class="eyebrow"><span class="point"></span>En direct · cérémonie de lancement</span>
  <h2>Enregistrez votre présence <em>maintenant</em></h2>
  <div class="cols">
    <div style="text-align:center"><div class="qrbox"><img src="<?= $B ?>/assets/img/pres_site/qr_presence.png" alt="QR code de la liste de présence"></div></div>
    <div style="display:flex;flex-direction:column;gap:12px">
      <p class="sous">Scannez avec votre téléphone : nom, genre, profession et contact. La liste se remplit sous nos yeux.</p>
      <div class="live"><div><b id="lvT">0</b><small>Présents</small></div><div><b id="lvH">0</b><small>Hommes</small></div><div><b id="lvF">0</b><small>Femmes</small></div></div>
      <a class="btn" href="<?= $B ?>/presence_lancement" target="_blank" rel="noopener" style="align-self:flex-start">Ouvrir le formulaire →</a>
    </div>
  </div>
</div></section>

<!-- 14 · Protocole -->
<section class="slide" data-steps="1"><div class="contenu">
  <span class="eyebrow">Commission protocole</span>
  <h2>La base des <em>officiels</em></h2>
  <div class="cols">
    <ul class="pts">
      <li><i>1</i><span>Un compte <b>Protocole</b> est créé par l'administrateur.</span></li>
      <li><i>2</i><span>Au séminaire, chaque officiel est enregistré : <b>nom, profession, genre, contact</b>.</span></li>
      <li><i>3</i><span>Le formulaire et la base sont sur <b>deux pages séparées</b>.</span></li>
      <li><i>4</i><span>Liste des hommes, liste des femmes, impression et export Excel.</span></li>
    </ul>
    <div class="carte"><div class="chips" style="margin-bottom:10px"><span class="pill">Total</span><span class="pill">Hommes</span><span class="pill">Femmes</span></div>
      <div class="ecran" style="min-height:0;border-radius:12px"><h4>Base des officiels</h4><div class="ln">M. le Préfet · Homme</div><div class="ln">Mme la Magistrate · Femme</div><div class="ln">Guide religieux · Homme</div><div class="bt">+ Enregistrer un officiel</div></div></div>
  </div>
</div></section>

<!-- 15 · Démonstration -->
<section class="slide" data-steps="1"><div class="contenu">
  <span class="eyebrow">Démonstration en direct</span>
  <h2>Voyons <em>le vrai site</em></h2>
  <p class="sous">Chaque bouton ouvre la vraie page dans un nouvel onglet.</p>
  <div class="acces">
    <a href="<?= $B ?>/index" target="_blank" rel="noopener"><span>🏠</span><b>Accueil</b><small>Le site public</small></a>
    <a href="<?= $B ?>/inscription_seminariste" target="_blank" rel="noopener"><span>📝</span><b>Inscription séminariste</b><small>Avec le numéro de ticket</small></a>
    <a href="<?= $B ?>/inscription_commission" target="_blank" rel="noopener"><span>👥</span><b>Inscription commission</b><small>Membres et responsables</small></a>
    <a href="<?= $B ?>/visiteur" target="_blank" rel="noopener"><span>🚪</span><b>Visiteurs</b><small>Enregistrement</small></a>
    <a href="<?= $B ?>/presence_lancement" target="_blank" rel="noopener"><span>✅</span><b>Liste de présence</b><small>Cérémonie de lancement</small></a>
    <a href="<?= $B ?>/login" target="_blank" rel="noopener"><span>🔑</span><b>Connexion</b><small>Espaces par commission</small></a>
  </div>
</div></section>

<!-- 16 · Merci -->
<section class="slide" data-steps="1"><div class="contenu ouv">
  <img class="logo" src="<?= $B ?>/assets/img/pres_logo.png" alt="JOSPIA 2026">
  <h1><em>Merci</em> pour votre attention</h1>
  <p class="sous">JOSPIA, votre formation, notre priorité ! AEEMCI, pour une identité islamique !</p>
  <span class="url">jospia26.site</span>
</div></section>

</div>
<div class="bas">
  <div class="nav"><button id="prec" type="button" aria-label="Précédent">&#8592;</button><button id="suiv" type="button" aria-label="Suivant">&#8594;</button></div>
  <div class="points" id="points"></div>
  <div class="nav"><?php if (!defined('PRESENTATION_PUBLIQUE')): ?><a class="sec" href="<?= $B ?>/admin/dashboard" title="Quitter" aria-label="Quitter">&#10005;</a><?php endif; ?><button class="sec" id="plein" type="button" title="Plein écran (F)" aria-label="Plein écran">&#x26F6;</button><div class="cpt" id="cpt"></div></div>
</div>
<script>
(function(){
  var BASE=<?= json_encode($B) ?>, QUESTIONS=<?= json_encode($questions, JSON_UNESCAPED_UNICODE) ?>;
  function vh(){document.documentElement.style.setProperty('--vh',(window.innerHeight/100)+'px')}
  vh();addEventListener('resize',vh);addEventListener('orientationchange',vh);
  var sl=[].slice.call(document.querySelectorAll('.slide')),n=sl.length,c=-1,st=0,pts=document.getElementById('points'),cpt=document.getElementById('cpt'),bar=document.getElementById('barre');
  /* adaptation à la taille de l'écran : le contenu est réduit si besoin, jamais coupé */
  function ajuster(){sl.forEach(function(s){var k=s.querySelector('.contenu');if(!k)return;var cache=!s.classList.contains('actif');
    if(cache){s.style.display='flex';s.style.visibility='hidden';s.style.animation='none'}
    var cs=getComputedStyle(s),max=s.clientHeight-parseFloat(cs.paddingTop)-parseFloat(cs.paddingBottom);
    /* taille maximale qui tient dans l'écran (de .3 à 1,7 fois la taille de base) ; la largeur est compensée pour rester dans l'écran */
    function ok(z){k.style.zoom=z;k.style.width=(100/z)+'%';return k.getBoundingClientRect().height<=max}
    var lo=.3,hi=1.7;if(ok(hi)){lo=hi}else{for(var i=0;i<13;i++){var m=(lo+hi)/2;if(ok(m))lo=m;else hi=m}}
    ok(lo);
    if(cache){s.style.display='';s.style.visibility='';s.style.animation=''}})}
  var rt;function replan(){clearTimeout(rt);rt=setTimeout(ajuster,150)}
  addEventListener('resize',replan);addEventListener('orientationchange',replan);
  if(document.fonts&&document.fonts.ready)document.fonts.ready.then(ajuster);
  sl.forEach(function(s,i){var d=document.createElement('span');d.onclick=function(){go(i,0)};pts.appendChild(d)});
  function fm(v){return String(Math.round(v)).replace(/\B(?=(\d{3})+(?!\d))/g,'.')}
  function cu(el){var v=+el.getAttribute('data-cu'),t0=null;el.textContent='0';function f(t){if(t0===null)t0=t;var p=Math.min(1,(t-t0)/1500);el.textContent=fm(v*(1-Math.pow(1-p,3)));if(p<1)requestAnimationFrame(f)}requestAnimationFrame(f)}
  function maj(){var s=sl[c];[].forEach.call(s.querySelectorAll('[data-s]'),function(e){e.classList.toggle('on',st>=+e.getAttribute('data-s'))});
    document.getElementById('prec').disabled=(c===0&&st===0);document.getElementById('suiv').disabled=(c===n-1&&st>=+sl[c].getAttribute('data-steps')-1)}
  function go(i,step){if(i<0||i>=n)return;if(i===c){st=step;maj();return}
    sl.forEach(function(s,k){s.classList.toggle('actif',k===i)});
    [].forEach.call(pts.children,function(p,k){p.classList.toggle('on',k===i)});
    cpt.textContent=(i+1)+' / '+n;bar.style.width=((i+1)/n*100)+'%';
    try{history.replaceState(null,'','#'+(i+1))}catch(e){}
    [].forEach.call(sl[i].querySelectorAll('[data-cu]'),cu);
    c=i;st=step;maj();if(sl[i].querySelector('#lvT'))presence()}
  function suivant(){var max=+sl[c].getAttribute('data-steps')-1;if(st<max){st++;maj()}else go(c+1,0)}
  function precedent(){if(st>0){st--;maj()}else if(c>0){go(c-1,+sl[c-1].getAttribute('data-steps')-1)}}
  document.getElementById('prec').onclick=precedent;document.getElementById('suiv').onclick=suivant;
  document.addEventListener('keydown',function(e){
    if(e.target&&/INPUT|TEXTAREA|SELECT/.test(e.target.tagName))return;
    if(['ArrowRight','PageDown',' ','Enter'].indexOf(e.key)>=0){e.preventDefault();suivant()}
    else if(['ArrowLeft','PageUp','Backspace'].indexOf(e.key)>=0){e.preventDefault();precedent()}
    else if(e.key==='Home')go(0,0);else if(e.key==='End')go(n-1,0);else if(e.key==='f'||e.key==='F')pl()});
  var x0=null,y0=null;
  document.addEventListener('touchstart',function(e){x0=e.touches[0].clientX;y0=e.touches[0].clientY},{passive:true});
  document.addEventListener('touchend',function(e){if(x0===null)return;var dx=e.changedTouches[0].clientX-x0,dy=e.changedTouches[0].clientY-y0;x0=null;
    if(Math.abs(dx)>70&&Math.abs(dx)>Math.abs(dy)*1.6&&!(e.target.closest&&e.target.closest('input,button,a'))){dx<0?suivant():precedent()}},{passive:true});
  function pl(){var d=document.documentElement;if(!document.fullscreenElement){(d.requestFullscreen||d.webkitRequestFullscreen||function(){}).call(d)}else{(document.exitFullscreen||document.webkitExitFullscreen).call(document)}}
  document.getElementById('plein').onclick=pl;
  function $(id){return document.getElementById(id)}

  /* ---- 3 · parcours ---- */
  var ET=[
   ['1','Ticket','Saisir son numéro de ticket','<h4>Inscription séminariste</h4><div class="ln">Numéro de ticket : AS042</div><div class="ok">✓ Ticket valide</div><div class="bt">Continuer</div>'],
   ['2','Inscription','Remplir le formulaire','<h4>Mes informations</h4><div class="ln">Nom et prénoms</div><div class="ln">Date de naissance</div><div class="ln">Section / sous-comité</div><div class="bt">M\'inscrire</div>'],
   ['3','Paiement','Payer à la commission Finance','<h4>Mon paiement</h4><div class="ok">Frais remis en espèces</div><div class="ln">Statut : en attente</div><div class="bt">Voir mon reçu</div>'],
   ['4','Compte','Recevoir ses identifiants','<h4>Mon compte</h4><div class="ok">✓ Paiement validé</div><div class="ln">Identifiant : JOS-042</div><div class="bt">Me connecter</div>'],
   ['5','Test','Passer le test d\'entrée','<h4>Test d\'entrée</h4><div class="ln">Question 1 / 10</div><div class="ln">○ Réponse A</div><div class="ln">● Réponse B</div><div class="bt">Valider</div>'],
   ['6','Badge','Télécharger badge et diplôme','<h4>Mon espace</h4><div class="ok">Dortoir attribué</div><div class="ln">🪪 Mon badge</div><div class="ln">📜 Mon diplôme</div><div class="bt">Télécharger</div>']];
  var eb=$('etapes'),ec=$('ecranEtape');
  ET.forEach(function(e,i){var b=document.createElement('button');b.innerHTML='<b>Étape '+e[0]+'</b>'+e[1]+'<br><small style="font-weight:400;opacity:.8">'+e[2]+'</small>';b.onclick=function(){sel(i)};eb.appendChild(b)});
  function sel(i){[].forEach.call(eb.children,function(b,k){b.classList.toggle('on',k===i)});ec.innerHTML='<div class="anim" style="display:flex;flex-direction:column;gap:8px;flex:1">'+ET[i][3]+'</div>'}
  sel(0);

  /* ---- 4 · ticket ---- */
  var SER=['KI','AS','MS','OK','NS'];
  function verifTicket(v){v=(v||'').toUpperCase().replace(/\s+/g,'');var m=/^([A-Z]{2})(\d{3})$/.exec(v),t=$('tkVerdict');
    if(!m){t.className='verdict ko';t.textContent='✗ Format invalide : deux lettres puis trois chiffres (ex : AS042).';return}
    $('tkL').textContent=m[1];$('tkN').textContent=m[2];$('tkNum').textContent=v;
    if(SER.indexOf(m[1])<0||+m[2]<1||+m[2]>100){t.className='verdict ko';t.textContent='✗ Ticket inconnu : inscription impossible.';return}
    if(v==='KI007'){t.className='verdict ko';t.textContent='✗ Ticket déjà utilisé : un ticket ne sert qu\'une seule fois.';return}
    t.className='verdict ok';t.textContent='✓ Ticket valide : le séminariste peut passer à l\'inscription.'}
  $('tkOk').onclick=function(){verifTicket($('tkIn').value)};
  $('tkIn').addEventListener('keydown',function(e){if(e.key==='Enter')verifTicket(this.value)});
  [].forEach.call(document.querySelectorAll('[data-t]'),function(b){b.onclick=function(){$('tkIn').value=b.getAttribute('data-t');verifTicket(b.getAttribute('data-t'))}});

  /* ---- 5 · lots de tickets ---- */
  var lt=$('lettres'),sc=$('souches');
  function pad(x){return ('00'+x).slice(-3)}
  SER.forEach(function(l,i){var b=document.createElement('button');b.className='btn s';b.textContent='Série '+l;b.onclick=function(){serie(l)};lt.appendChild(b)});
  function serie(l){[].forEach.call(lt.children,function(b){b.classList.toggle('on',b.textContent==='Série '+l)});sc.innerHTML='';
    for(var k=0;k<5;k++){var d=document.createElement('div');d.className='sc';d.style.animationDelay=(k*70)+'ms';d.innerHTML='<b>Souche '+(k+1)+'</b>'+l+pad(k*20+1)+' → '+l+pad(k*20+20)+'<br><small>20 tickets</small>';sc.appendChild(d)}}
  serie('KI');

  /* ---- 6 · reçu ---- */
  $('scanBtn').onclick=function(){var s=$('scan'),e=$('recuEtat');e.textContent='Vérification…';e.style.color='#41584b';s.className='scan';void s.offsetWidth;s.className='scan go';
    setTimeout(function(){e.textContent='✓ Paiement vérifié · reçu authentique';e.style.color='#176c3f'},1400)};

  /* ---- 7 · test ---- */
  (function(){var box=$('qz'),i=0,pts=0,rep=false;
    if(!QUESTIONS.length){box.innerHTML='<p class="sous">Les questions s\'afficheront ici.</p>';return}
    function aff(){rep=false;var q=QUESTIONS[i];
      box.innerHTML='<div class="prog"><i style="width:'+(i/QUESTIONS.length*100)+'%"></i></div><small style="opacity:.8">Question '+(i+1)+' / '+QUESTIONS.length+'</small><h4>'+q.q+'</h4>';
      Object.keys(q.o).forEach(function(k){var b=document.createElement('button');b.className='o';b.type='button';b.innerHTML='<b>'+k+'</b><span>'+q.o[k]+'</span>';b.onclick=function(){if(rep)return;rep=true;
        if(k===q.r){pts++;b.classList.add('bon')}else{b.classList.add('mauvais');[].forEach.call(box.querySelectorAll('.o'),function(x){if(x.firstChild.textContent===q.r)x.classList.add('bon')})}
        setTimeout(function(){i++;if(i<QUESTIONS.length)aff();else fin()},1100)};box.appendChild(b)})}
    function fin(){var niv=pts>=3?'Niveau avancé':pts===2?'Niveau intermédiaire':'Niveau débutant';
      box.innerHTML='<div class="prog"><i style="width:100%"></i></div><h4>Résultat : '+pts+' / '+QUESTIONS.length+'</h4><div class="verdict ok">'+niv+' : le séminariste est orienté vers le groupe adapté.</div><button class="btn" id="qzRaz" type="button">Refaire la démo</button>';
      $('qzRaz').onclick=function(){i=0;pts=0;aff()}}
    aff()})();

  /* ---- 9 · commissions ---- */
  var COM=[['🗂️','Administration','Inscrits, dortoirs, badges et diplômes, comptes, paramètres du site.'],
   ['💰','Finance','Validation des paiements, scanner de reçus, génération des 500 tickets.'],
   ['📚','Scientifique','Notes, bulletins, test d\'entrée, matières, programme journalier.'],
   ['🛡️','Sécurité','Visiteurs (arrivée, sortie) et confirmation des sorties du camp.'],
   ['🎩','Protocole','Enregistrement des officiels : nom, profession, genre, contact.'],
   ['⭐','MG / MGA','Comité managérial : accepte les sorties, lit les rapports journaliers.']];
  var gr=$('grille'),dc=$('detCom');
  COM.forEach(function(x,i){var b=document.createElement('button');b.type='button';b.innerHTML='<span>'+x[0]+'</span>'+x[1];b.onclick=function(){com(i)};gr.appendChild(b)});
  function com(i){[].forEach.call(gr.children,function(b,k){b.classList.toggle('on',k===i)});dc.innerHTML='<div class="anim"><h2 style="font-size:clamp(1rem,3.2vh,1.7rem);margin-bottom:8px"><em>'+COM[i][1]+'</em></h2><p class="sous" style="max-width:none">'+COM[i][2]+'</p></div>'}
  com(0);

  /* ---- 11 · sortie du camp ---- */
  var FL=[['📝','Demande','Le séminariste demande à sortir depuis son espace.'],['⭐','MG / MGA','Le MG ou le MGA accepte ou refuse la demande.'],['🛡️','Sécurité','La commission Sécurité confirme la sortie à la porte.'],['🏕️','Retour','Le retour est enregistré : on sait qui est dans le camp.']];
  var fx=$('flux'),fi=0;
  function aff(){fx.innerHTML='';FL.forEach(function(f,k){var d=document.createElement('div');d.className=k<fi?'fait':k===fi?'cour':'';d.innerHTML='<span>'+(k<fi?'✅':f[0])+'</span>'+f[1];fx.appendChild(d)});
    $('fluxTxt').className='verdict'+(fi>=FL.length?' ok':'');$('fluxTxt').textContent=fi>=FL.length?'✓ Parcours terminé : la sortie et le retour sont tracés.':FL[fi][2];$('fluxSuiv').style.display=fi>=FL.length?'none':''}
  $('fluxSuiv').onclick=function(){fi++;aff()};$('fluxRaz').onclick=function(){fi=0;aff()};aff();

  /* ---- 13 · présence en direct ---- */
  var pt=null;
  function presence(){clearInterval(pt);function lire(){if(c<0||!sl[c].querySelector('#lvT'))return;fetch(BASE+'/presence_lancement?compteur=1',{cache:'no-store'}).then(function(r){return r.json()}).then(function(d){$('lvT').textContent=d.total;$('lvH').textContent=d.hommes;$('lvF').textContent=d.femmes}).catch(function(){})}
    lire();pt=setInterval(lire,4000)}

  addEventListener('hashchange',function(){var q=parseInt((location.hash||'').slice(1),10);if(q>=1&&q<=n&&q-1!==c)go(q-1,0)});
  ajuster();
  var h=parseInt((location.hash||'').slice(1),10);go(h>=1&&h<=n?h-1:0,0);
})();
</script>
</body>
</html>
