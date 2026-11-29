<?php
// Écran de scène : prestation de slam de « L'Immature Sage » (page publique, plein écran, à projeter).
require_once __DIR__ . '/includes/init.php';
header('X-Robots-Tag: noindex, nofollow');
$B = BASE_URL;
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&family=Playfair+Display:ital,wght@0,700;0,900;1,700&display=swap">
<title>L'Immature Sage — Slam · JOSPIA 2026</title>
<style>
:root{--v:#385745;--vf:#16291f;--o:#FD7521;--oc:#FFA45E;--or:#F2B722;--b:#fff;--u:min(1vw,1.78vh)}
*{box-sizing:border-box;margin:0;padding:0}
html,body{width:100%;height:100%;overflow:hidden;background:var(--vf);color:var(--b);font-family:'Poppins',system-ui,'Segoe UI',Arial,sans-serif;-webkit-tap-highlight-color:transparent}
#fond{position:fixed;inset:0;background:radial-gradient(ellipse 60% 70% at 28% 50%,#4c7a60 0,#2d4a3a 50%,#16291f 100%)}
#cv{position:fixed;inset:0;width:100%;height:100%;z-index:1}
/* projecteurs de scène */
.faisceau{position:fixed;top:-12vh;width:34vmax;height:130vh;z-index:1;transform-origin:50% 0;mix-blend-mode:screen;opacity:.55;background:linear-gradient(180deg,rgba(255,214,120,.55),rgba(255,214,120,0) 78%);clip-path:polygon(46% 0,54% 0,100% 100%,0 100%);filter:blur(10px)}
.f1{left:-4vmax;animation:bal1 7s ease-in-out infinite alternate}
.f2{right:-4vmax;animation:bal2 8.5s ease-in-out infinite alternate;background:linear-gradient(180deg,rgba(253,117,33,.55),rgba(253,117,33,0) 78%)}
@keyframes bal1{from{transform:rotate(-14deg)}to{transform:rotate(18deg)}}
@keyframes bal2{from{transform:rotate(14deg)}to{transform:rotate(-20deg)}}
.cadre{position:fixed;inset:clamp(8px,2vmin,22px);z-index:3;border:2px solid rgba(242,183,34,.55);border-radius:clamp(14px,3vmin,30px);pointer-events:none;box-shadow:inset 0 0 70px rgba(242,183,34,.12)}
.haut{position:fixed;top:clamp(14px,3.4vmin,34px);left:0;right:0;z-index:6;display:flex;justify-content:center;pointer-events:none}
.haut img{height:clamp(30px,8vmin,80px);width:auto;max-width:92vw;display:block;filter:drop-shadow(0 4px 10px rgba(0,0,0,.35));animation:desc 1.1s .2s cubic-bezier(.2,.9,.2,1) both}
@keyframes desc{from{opacity:0;transform:translateY(-40px)}}
/* mise en page */
#scene{position:fixed;inset:0;z-index:5;display:grid;grid-template-columns:minmax(0,.82fr) minmax(0,1.18fr);align-items:center;gap:calc(var(--u)*3);padding:calc(var(--u)*12) calc(var(--u)*8) calc(var(--u)*7)}
@media(max-aspect-ratio:1/1){#scene{grid-template-columns:minmax(0,1fr);grid-template-rows:minmax(0,1.2fr) auto;--u:min(2.2vw,1.4vh);padding:calc(var(--u)*13) calc(var(--u)*4) calc(var(--u)*6);gap:calc(var(--u)*2)}}
.portrait{position:relative;height:100%;max-height:calc(var(--u)*62);display:flex;justify-content:center;align-items:center;min-height:0}
.arche{position:relative;height:100%;aspect-ratio:632/1000;max-width:100%;border-radius:999px 999px calc(var(--u)*3) calc(var(--u)*3);overflow:hidden;border:calc(var(--u)*.55) solid var(--or);box-shadow:0 0 0 calc(var(--u)*1.2) rgba(242,183,34,.18),0 30px 80px rgba(0,0,0,.6),0 0 90px rgba(242,183,34,.35);animation:apparait 1.6s .5s cubic-bezier(.2,1,.3,1) both}
.arche img{width:100%;height:100%;object-fit:cover;object-position:50% 30%;display:block;animation:respire 12s ease-in-out infinite alternate}
@keyframes respire{to{transform:scale(1.07)}}
@keyframes apparait{from{opacity:0;transform:translateY(8vh) scale(.85);clip-path:inset(100% 0 0 0)}to{opacity:1;transform:none;clip-path:inset(0)}}
.arche::after{content:"";position:absolute;inset:0;background:linear-gradient(180deg,transparent 60%,rgba(22,41,31,.55));pointer-events:none}
.anneau{position:absolute;inset:-4%;border-radius:999px;border:2px dashed rgba(242,183,34,.5);animation:tourne 40s linear infinite;pointer-events:none}
@keyframes tourne{to{transform:rotate(360deg)}}
.badge{position:absolute;bottom:3%;left:50%;transform:translateX(-50%);z-index:3;background:var(--o);color:#fff;font-weight:800;letter-spacing:.2em;font-size:calc(var(--u)*1.5);padding:.5em 1.4em;border-radius:999px;box-shadow:0 8px 24px rgba(253,117,33,.55);white-space:nowrap;animation:entre 1s 2.2s both}
/* texte */
.texte{display:flex;flex-direction:column;gap:calc(var(--u)*1.6);min-width:0}
.in{opacity:0;animation:entre 1s cubic-bezier(.2,.9,.2,1) both;animation-delay:var(--d,0s)}
@keyframes entre{from{opacity:0;transform:translateY(calc(var(--u)*4)) scale(.94);filter:blur(10px)}to{opacity:1;transform:none;filter:none}}
.eyebrow{font-weight:700;letter-spacing:.32em;color:var(--oc);font-size:calc(var(--u)*1.7);text-transform:uppercase}
.slam{display:flex;align-items:center;gap:calc(var(--u)*1.6);color:var(--or);font-weight:900;letter-spacing:.5em;font-size:calc(var(--u)*2.6)}
.slam::after{content:"";height:3px;flex:1;max-width:calc(var(--u)*26);background:linear-gradient(90deg,var(--or),transparent)}
.nom{font-family:'Playfair Display',Georgia,serif;font-weight:900;line-height:.98;font-size:calc(var(--u)*9.2);text-shadow:0 10px 40px rgba(0,0,0,.45)}
.nom .l{display:block}.nom .s{color:var(--or);font-style:italic}
.mot{display:inline-block;white-space:nowrap}
.mot span{display:inline-block;opacity:0;animation:lettre .9s cubic-bezier(.2,1.3,.3,1) both;animation-delay:calc(var(--d,0s) + var(--i)*.06s)}
@keyframes lettre{from{opacity:0;transform:translateY(calc(var(--u)*8)) rotateX(90deg) scale(.6)}to{opacity:1;transform:none}}
.role{font-weight:600;font-size:calc(var(--u)*2.6);color:#fff}
.role b{color:var(--oc)}
.sep{width:calc(var(--u)*28);height:5px;border-radius:5px;background:linear-gradient(90deg,var(--or),var(--o),transparent)}
/* phrases qui tournent */
.verbe{position:relative;height:calc(var(--u)*7.4);overflow:hidden}
.verbe div{position:absolute;inset:0;display:flex;align-items:center;font-family:'Playfair Display',Georgia,serif;font-style:italic;font-weight:700;font-size:calc(var(--u)*3.4);line-height:1.2;color:#ffe9b8;opacity:0;transform:translateY(40%);transition:opacity .9s,transform .9s}
.verbe div.on{opacity:1;transform:none}
.verbe div.off{opacity:0;transform:translateY(-40%)}
/* égaliseur */
.eq{display:flex;align-items:flex-end;gap:calc(var(--u)*.6);height:calc(var(--u)*5)}
.eq i{display:block;width:calc(var(--u)*.7);border-radius:4px;background:linear-gradient(var(--or),var(--o));height:20%;animation:eq 1s ease-in-out infinite alternate;animation-delay:calc(var(--k)*-.13s);transform-origin:bottom}
@keyframes eq{to{height:100%}}
.lieu{display:flex;gap:calc(var(--u)*1.6);align-items:center;flex-wrap:wrap}
.pill{display:inline-block;background:rgba(255,255,255,.12);border:1.5px solid rgba(255,255,255,.28);border-radius:999px;padding:.35em 1.1em;font-weight:600;font-size:calc(var(--u)*1.7);backdrop-filter:blur(4px)}
.pill.o{background:var(--o);border-color:var(--o)}
.pied{position:fixed;left:0;right:0;bottom:clamp(14px,3.2vmin,34px);z-index:7;text-align:center;font-weight:600;font-size:calc(var(--u)*1.6);color:var(--oc);letter-spacing:.06em;opacity:.9}
.btnf{position:fixed;left:clamp(16px,3.6vmin,40px);bottom:clamp(8px,2.4vmin,26px);z-index:8;width:42px;height:42px;border-radius:50%;border:0;background:rgba(255,255,255,.16);color:#fff;font-size:1.1rem;cursor:pointer;opacity:.6}
.btnf:hover{opacity:1;background:var(--o)}
#flash{position:fixed;inset:0;z-index:9;pointer-events:none;background:radial-gradient(circle at 30% 50%,#fff,transparent 60%);opacity:0;animation:fl 1.4s .2s ease-out}
@keyframes fl{0%{opacity:.9}100%{opacity:0}}
</style>
</head>
<body>
<div id="fond"></div><div class="faisceau f1"></div><div class="faisceau f2"></div><canvas id="cv"></canvas>
<div class="cadre"></div>
<div class="haut"><img src="<?= $B ?>/assets/img/pres_bandeau.png" alt="AEEMCI · JOSPIA 2026"></div>
<div id="flash"></div>

<main id="scene">
  <div class="portrait">
    <div class="anneau"></div>
    <div class="arche"><img src="<?= $B ?>/assets/img/slam/immature_sage.jpg" alt="L'Immature Sage, slameur"></div>
    <div class="badge">🎤 SLAM</div>
  </div>
  <div class="texte">
    <div class="eyebrow in" style="--d:.4s">Place à la poésie</div>
    <div class="slam in" style="--d:.8s">SLAM</div>
    <div class="nom"><span class="l"><span class="mot" data-l="L'IMMATURE" style="--d:1.2s"></span></span><span class="l s"><span class="mot" data-l="SAGE" style="--d:2s"></span></span></div>
    <div class="sep in" style="--d:2.8s"></div>
    <div class="role in" style="--d:3.1s"><b>Slameur</b> · Prestation en direct</div>
    <div class="verbe in" id="verbe" style="--d:3.6s"></div>
    <div class="lieu in" style="--d:4s"><span class="pill o">Lancement officiel des JOSPIA 2026</span><span class="pill">15<sup>ème</sup> édition</span><div class="eq" aria-hidden="true"><i style="--k:0"></i><i style="--k:1"></i><i style="--k:2"></i><i style="--k:3"></i><i style="--k:4"></i><i style="--k:5"></i><i style="--k:6"></i></div></div>
  </div>
</main>
<div class="pied">JOSPIA, votre formation, notre priorité ! · AEEMCI, pour une identité islamique !</div>
<button class="btnf" id="bf" type="button" title="Plein écran (F)" aria-label="Plein écran">&#x26F6;</button>
<script>
(function(){
  [].forEach.call(document.querySelectorAll('[data-l]'),function(m){var t=m.getAttribute('data-l');m.setAttribute('aria-label',t);
    t.split('').forEach(function(ch,i){var s=document.createElement('span');s.style.setProperty('--i',i);s.textContent=ch;s.setAttribute('aria-hidden','true');m.appendChild(s)})});
  /* phrases qui défilent (thème du séminaire) */
  var PH=['Le transfert entre génération à l\'épreuve du temps','Pérennisé l\'héritage de l\'AEEMCI','Des mots pour transmettre, des voix pour inspirer','La jeunesse parle, la sagesse écoute'],vb=document.getElementById('verbe'),k=0;
  PH.forEach(function(t){var d=document.createElement('div');d.textContent=t;vb.appendChild(d)});
  function tour(){var ds=vb.children;[].forEach.call(ds,function(d,i){d.className=i===k?'on':(i===(k+ds.length-1)%ds.length?'off':'')});k=(k+1)%ds.length}
  setTimeout(function(){tour();setInterval(tour,4200)},4200);
  function pl(){var d=document.documentElement;if(!document.fullscreenElement){(d.requestFullscreen||d.webkitRequestFullscreen||function(){}).call(d)}else{(document.exitFullscreen||document.webkitExitFullscreen).call(document)}}
  document.getElementById('bf').onclick=pl;document.addEventListener('keydown',function(e){if(e.key==='f'||e.key==='F')pl()});
  /* particules dorées et notes */
  var cv=document.getElementById('cv'),cx=cv.getContext('2d'),W,H,DPR=Math.min(2,devicePixelRatio||1),ps=[];
  var MOTS=['♪','♫','“','”','✦','✧'];
  function nv(init){var mot=Math.random()<.14;return{x:Math.random()*W,y:init?Math.random()*H:H+20,r:1+Math.random()*3.2,v:.3+Math.random()*1,d:Math.random()*6.28,o:.35+Math.random()*.6,m:mot?MOTS[Math.floor(Math.random()*MOTS.length)]:null,s:16+Math.random()*26}}
  function taille(){W=innerWidth;H=innerHeight;cv.width=W*DPR;cv.height=H*DPR;cx.setTransform(DPR,0,0,DPR,0,0);ps=[];var N=Math.round(W*H/15000)+24;for(var i=0;i<N;i++)ps.push(nv(true))}
  function boucle(t){cx.clearRect(0,0,W,H);
    ps.forEach(function(p,i){p.y-=p.v;p.x+=Math.sin(t/1300+p.d)*.5;if(p.y<-40)ps[i]=nv(false);
      if(p.m){cx.fillStyle='rgba(242,183,34,'+(p.o*.7)+')';cx.font=p.s+'px Georgia,serif';cx.fillText(p.m,p.x,p.y)}
      else{var g=cx.createRadialGradient(p.x,p.y,0,p.x,p.y,p.r*4);g.addColorStop(0,'rgba(255,214,120,'+p.o+')');g.addColorStop(1,'rgba(255,214,120,0)');cx.fillStyle=g;cx.beginPath();cx.arc(p.x,p.y,p.r*4,0,6.283);cx.fill()}});
    requestAnimationFrame(boucle)}
  addEventListener('resize',taille);taille();requestAnimationFrame(boucle);
  /* adaptation : si le contenu dépasse l'écran, il est réduit */
  function ajuster(){var s=document.getElementById('scene');[].forEach.call(s.children,function(c){c.style.zoom=1});
    var t=s.querySelector('.texte');t.style.zoom=1;var cs=getComputedStyle(s),max=innerHeight-parseFloat(cs.paddingTop)-parseFloat(cs.paddingBottom);
    var h=t.getBoundingClientRect().height,w=t.getBoundingClientRect().width,sw=t.scrollWidth;var z=Math.min(1,h>max?max/h:1,sw>w+1?w/sw:1);if(z<1)t.style.zoom=Math.max(.5,z)}
  addEventListener('resize',ajuster);if(document.fonts&&document.fonts.ready)document.fonts.ready.then(ajuster);setTimeout(ajuster,300);
})();
</script>
</body>
</html>
