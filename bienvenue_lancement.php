<?php
// Écran d'accueil animé de la cérémonie de lancement officiel des JOSPIA 2026 (page publique, plein écran).
require_once __DIR__ . '/includes/init.php';
header('X-Robots-Tag: noindex, nofollow');
$B = BASE_URL;
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&family=Amiri:wght@400;700&display=swap">
<title>Bienvenue — Lancement officiel des JOSPIA 2026</title>
<style>
:root{--v:#385745;--vf:#1f382b;--o:#FD7521;--oc:#FFA45E;--b:#fff;--u:min(1vw,1.78vh)}
*{box-sizing:border-box;margin:0;padding:0}
html,body{width:100%;height:100%;overflow:hidden;background:var(--vf);color:var(--b);font-family:'Poppins',system-ui,'Segoe UI',Arial,sans-serif;-webkit-tap-highlight-color:transparent}
#fond{position:fixed;inset:0;background:radial-gradient(ellipse 80% 70% at 50% 45%,#4a7a5f 0,#385745 45%,#1f382b 100%)}
#cv{position:fixed;inset:0;width:100%;height:100%;z-index:1}
.rayons{position:fixed;left:50%;top:50%;width:200vmax;height:200vmax;margin:-100vmax 0 0 -100vmax;z-index:1;opacity:.5;background:repeating-conic-gradient(from 0deg,rgba(255,255,255,.07) 0 4deg,transparent 4deg 16deg);animation:tourne 140s linear infinite;-webkit-mask-image:radial-gradient(circle,#000 0,transparent 38%);mask-image:radial-gradient(circle,#000 0,transparent 38%)}
@keyframes tourne{to{transform:rotate(360deg)}}
.cadre{position:fixed;inset:clamp(8px,2vmin,22px);z-index:3;border:2px solid rgba(253,117,33,.55);border-radius:clamp(14px,3vmin,30px);pointer-events:none;box-shadow:inset 0 0 60px rgba(253,117,33,.12)}
.cadre::before,.cadre::after{display:none;content:"";position:absolute;width:clamp(30px,7vmin,70px);height:clamp(30px,7vmin,70px);border:4px solid var(--o);border-radius:50%;background:var(--vf);top:calc(clamp(30px,7vmin,70px)/-2);left:50%;margin-left:calc(clamp(30px,7vmin,70px)/-2);box-shadow:0 0 24px rgba(253,117,33,.8)}
.cadre::after{top:auto;bottom:calc(clamp(30px,7vmin,70px)/-2)}
.haut{position:fixed;top:clamp(14px,3.4vmin,34px);left:0;right:0;z-index:6;display:flex;justify-content:center;pointer-events:none}
.haut img{height:clamp(30px,8.4vmin,86px);width:auto;max-width:92vw;display:block;filter:drop-shadow(0 4px 10px rgba(0,0,0,.35));animation:descend 1.1s .2s cubic-bezier(.2,.9,.2,1) both}
@keyframes descend{from{opacity:0;transform:translateY(-40px)}}
.scene{position:fixed;inset:0;z-index:5;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:calc(var(--u)*12) calc(var(--u)*5) calc(var(--u)*8);gap:calc(var(--u)*1.6);visibility:hidden}
.scene.on{visibility:visible}
.scene>*{flex-shrink:0}
.scene.out{animation:sortie .8s ease-in both}
@keyframes sortie{to{opacity:0;transform:scale(1.06);filter:blur(8px)}}
/* éléments d'entrée */
.in{opacity:0}
.on .in{animation:entre 1s cubic-bezier(.2,.9,.2,1) both;animation-delay:var(--d,0s)}
@keyframes entre{from{opacity:0;transform:translateY(calc(var(--u)*4)) scale(.94);filter:blur(10px)}to{opacity:1;transform:none;filter:none}}
.on .zoom{animation:zoom 1.3s cubic-bezier(.2,1.4,.3,1) both;animation-delay:var(--d,0s)}
@keyframes zoom{from{opacity:0;transform:scale(.2) rotate(-12deg)}to{opacity:1;transform:none}}
.eyebrow{font-weight:700;letter-spacing:.3em;color:var(--oc);font-size:calc(var(--u)*1.7);text-transform:uppercase}
.ar{font-family:'Amiri','Traditional Arabic',serif;direction:rtl;font-weight:700;line-height:1.3}
.or{color:var(--o)}
/* mots lettre par lettre */
.mot{display:inline-block;white-space:nowrap}
.mot span{display:inline-block;opacity:0}
.on .mot span{animation:lettre .9s cubic-bezier(.2,1.3,.3,1) both;animation-delay:calc(var(--d,0s) + var(--i)*.07s)}
@keyframes lettre{from{opacity:0;transform:translateY(calc(var(--u)*8)) rotateX(90deg) scale(.6)}to{opacity:1;transform:none}}
.gros{font-weight:900;line-height:1;letter-spacing:.02em;text-shadow:0 8px 40px rgba(0,0,0,.35)}
/* scène 1 : logo et anneaux */
.logoZone{position:relative;width:calc(var(--u)*25);height:calc(var(--u)*25);display:grid;place-items:center}
.logoZone .an{position:absolute;inset:0;border-radius:50%;border:3px dashed rgba(253,117,33,.7);animation:tourne 22s linear infinite}
.logoZone .an.b{inset:-8%;border:2px solid rgba(255,255,255,.25);animation:tourne 34s linear infinite reverse}
.logoZone .an.c{inset:-18%;border:2px dotted rgba(255,164,94,.6);animation:tourne 50s linear infinite}
.logoZone .halo{position:absolute;inset:6%;border-radius:50%;background:radial-gradient(circle,rgba(253,117,33,.5),transparent 70%);animation:pulse 3s ease-in-out infinite}
@keyframes pulse{50%{transform:scale(1.18);opacity:.6}}
.logoZone img{position:relative;width:78%;height:auto;background:#fff;border-radius:calc(var(--u)*3);padding:calc(var(--u)*1.4) calc(var(--u)*2);box-shadow:0 20px 60px rgba(0,0,0,.45)}
.bienv{font-size:calc(var(--u)*8.6)}
.sal{font-size:calc(var(--u)*3.5);color:var(--oc)}
/* scène 2 */
.t2{font-size:calc(var(--u)*5.6)}
.ed{display:inline-block;line-height:1.3;background:var(--o);color:#fff;font-weight:800;border-radius:999px;padding:.25em 1.2em;font-size:calc(var(--u)*3.3);box-shadow:0 10px 30px rgba(253,117,33,.5);position:relative;overflow:hidden}
.ed::after{content:"";position:absolute;top:0;bottom:0;width:30%;left:-40%;background:linear-gradient(100deg,transparent,rgba(255,255,255,.55),transparent);animation:brille 2.6s 1.5s infinite}
@keyframes brille{to{left:130%}}
.dates{display:flex;gap:calc(var(--u)*2);align-items:center;font-weight:700;font-size:calc(var(--u)*3)}
.dates b{font-size:calc(var(--u)*6);color:var(--o);font-weight:900;line-height:1}
/* scène 3 : thème */
.theme{max-width:calc(var(--u)*82);font-weight:700;font-size:calc(var(--u)*4.1);line-height:1.35}
.theme em{font-style:normal;color:var(--o)}
.guil{font-size:calc(var(--u)*16);color:var(--o);line-height:.5;font-family:Georgia,serif;height:calc(var(--u)*6)}
/* scène lieu */
.lieuS{display:flex;flex-direction:column;align-items:center;gap:calc(var(--u)*1.2)}
.au{background:#fff4ec;color:var(--o);font-weight:900;letter-spacing:.2em;border-radius:999px;padding:.3em 1.4em;font-size:calc(var(--u)*2.4)}
.col1{font-weight:600;font-size:calc(var(--u)*3);opacity:.95}
.perr{font-weight:900;line-height:1;letter-spacing:-.01em;font-size:calc(var(--u)*8.5);background:linear-gradient(100deg,#fff 35%,#ffd2b3 50%,#fff 65%) 0 0/250% 100%;-webkit-background-clip:text;background-clip:text;color:transparent;animation:lueur 3.2s 2.2s ease-in-out infinite}
@keyframes lueur{to{background-position:-150% 0}}
.ville{font-weight:800;letter-spacing:.35em;color:var(--oc);font-size:calc(var(--u)*2.8)}
.photoL{width:auto;height:calc(var(--u)*22);max-width:88vw;object-fit:cover;border-radius:calc(var(--u)*2);box-shadow:0 20px 60px rgba(0,0,0,.5);border:3px solid rgba(255,255,255,.7);display:block;animation:kb 12s ease-in-out infinite alternate}
@keyframes kb{from{transform:scale(1)}to{transform:scale(1.04)}}
/* scène 4 : présence */
.pres{display:flex;gap:calc(var(--u)*6);align-items:center;justify-content:center;flex-wrap:wrap}
.qr{background:#fff;border-radius:calc(var(--u)*2.4);padding:calc(var(--u)*1.2);box-shadow:0 20px 60px rgba(0,0,0,.5);position:relative}
.qr img{display:block;width:calc(var(--u)*24);height:auto}
.qr::after{content:"";position:absolute;left:4%;right:4%;height:4px;border-radius:4px;background:var(--o);box-shadow:0 0 18px 5px rgba(253,117,33,.8);top:6%;animation:bal 2.4s ease-in-out infinite}
@keyframes bal{50%{top:92%}}
.cpts{display:flex;flex-direction:column;gap:calc(var(--u)*1.4);align-items:flex-start;text-align:left}
.cpts .l{display:flex;gap:calc(var(--u)*1.6)}
.cpts .c{background:rgba(255,255,255,.1);border:1.5px solid rgba(255,255,255,.25);border-radius:calc(var(--u)*2);padding:calc(var(--u)*1) calc(var(--u)*2.4);text-align:center;min-width:calc(var(--u)*13);backdrop-filter:blur(4px)}
.cpts b{display:block;font-size:calc(var(--u)*7.5);font-weight:900;color:var(--o);line-height:1}
.cpts small{font-size:calc(var(--u)*1.7);opacity:.9}
.vivant{display:inline-flex;align-items:center;gap:.6em;font-weight:700;letter-spacing:.2em;font-size:calc(var(--u)*1.7);color:var(--oc)}
.vivant i{width:.8em;height:.8em;border-radius:50%;background:#ff4d4d;animation:cl 1.2s infinite}
@keyframes cl{50%{opacity:.2}}
/* scène 5 : slogans */
.slog{font-weight:800;font-size:calc(var(--u)*5.6);line-height:1.2}
.slog2{font-weight:600;font-size:calc(var(--u)*3.6);color:var(--oc)}
.sep{width:calc(var(--u)*30);height:5px;border-radius:5px;background:linear-gradient(90deg,transparent,var(--o),transparent)}
/* commandes */
.pied{position:fixed;left:0;right:0;bottom:clamp(14px,3.4vmin,34px);z-index:7;display:flex;justify-content:center;gap:10px;align-items:center}
.pt{width:clamp(8px,1.4vmin,13px);height:clamp(8px,1.4vmin,13px);border-radius:50%;background:rgba(255,255,255,.3);transition:.4s}
.pt.on{background:var(--o);transform:scale(1.7);box-shadow:0 0 12px var(--o)}
.aide{position:fixed;right:clamp(16px,3.6vmin,40px);bottom:clamp(14px,3.4vmin,34px);z-index:8;font-size:clamp(.55rem,1.5vmin,.8rem);opacity:.55;text-align:right}
.btnf{position:fixed;left:clamp(16px,3.6vmin,40px);bottom:clamp(8px,2.4vmin,26px);z-index:8;width:42px;height:42px;border-radius:50%;border:0;background:rgba(255,255,255,.16);color:#fff;font-size:1.1rem;cursor:pointer;opacity:.7}
.btnf:hover{opacity:1;background:var(--o)}
@media(max-aspect-ratio:1/1){:root{--u:min(2.4vw,1.5vh)}.scene{padding:calc(var(--u)*14) calc(var(--u)*3) calc(var(--u)*10)}.theme{max-width:92vw}.pres{flex-direction:column;gap:calc(var(--u)*3)}.cpts{align-items:center}.bienv{font-size:calc(var(--u)*9)}.t2{font-size:calc(var(--u)*5.4)}.slog{font-size:calc(var(--u)*4.6)}.logoZone{width:calc(var(--u)*26);height:calc(var(--u)*26)}.qr img{width:calc(var(--u)*20)}}
</style>
</head>
<body>
<div id="fond"></div><div class="rayons"></div><canvas id="cv"></canvas>
<div class="cadre"></div>
<div class="haut"><img src="<?= $B ?>/assets/img/pres_bandeau.png" alt="AEEMCI · JOSPIA 2026"></div>

<!-- 1 · Bienvenue -->
<section class="scene" data-t="9500">
  <div class="ar sal in" style="--d:.2s">السلام عليكم ورحمة الله وبركاته</div>
  <div class="logoZone zoom" style="--d:.5s"><span class="halo"></span><span class="an"></span><span class="an b"></span><span class="an c"></span><img src="<?= $B ?>/assets/img/pres_logo.png" alt="JOSPIA 2026"></div>
  <div class="gros bienv"><span class="mot" data-lettres="BIENVENUE" style="--d:1.3s"></span></div>
  <div class="eyebrow in" style="--d:2.6s">à la cérémonie de lancement</div>
</section>

<!-- 2 · Lancement officiel -->
<section class="scene" data-t="9500">
  <div class="eyebrow in" style="--d:.2s">Aujourd'hui, c'est le grand jour</div>
  <div class="gros t2"><span class="mot" data-lettres="LANCEMENT" style="--d:.4s"></span><br><span class="mot or" data-lettres="OFFICIEL" style="--d:1s"></span></div>
  <div class="gros" style="font-size:calc(var(--u)*4.6)"><span class="mot" data-lettres="DES JOSPIA 2026" style="--d:1.7s"></span></div>
  <div class="ed in" style="--d:2.8s">15<sup>ème</sup> ÉDITION</div>
  <div class="dates in" style="--d:3.5s"><span>Du</span><b>22</b><span>au</span><b>28</b><span>décembre 2026</span></div>
</section>

<!-- 2b · Lieu -->
<section class="scene" data-t="9500">
  <div class="eyebrow in" style="--d:.2s">Rendez-vous</div>
  <div class="lieuS">
    <div class="au in" style="--d:.5s">AU</div>
    <div class="col1 in" style="--d:.9s">Collège Privé Technique Professionnel</div>
    <div class="perr zoom" style="--d:1.3s">LA PERRUCHE</div>
    <div class="ville in" style="--d:2s">ANYAMA</div>
  </div>
  <img class="photoL zoom" style="--d:2.6s" src="<?= $B ?>/assets/img/lieu_perruche_bienv.jpg" alt="Collège Privé Technique Professionnel La Perruche, Anyama">
</section>

<!-- 3 · Thème -->
<section class="scene" data-t="10500">
  <div class="eyebrow in" style="--d:.2s">Thème central</div>
  <div class="guil in" style="--d:.5s">“</div>
  <div class="theme in" style="--d:.8s">Le transfert entre génération à l'épreuve du temps :<br><em>pérennisé l'héritage de l'AEEMCI.</em></div>
  <div class="sep in" style="--d:2s"></div>
  <div class="ar sal in" style="--d:2.4s;font-size:calc(var(--u)*3.6)">أهلاً وسهلاً بكم جميعاً</div>
</section>

<!-- 4 · Présence -->
<section class="scene" data-t="12000">
  <div class="vivant in" style="--d:.1s"><i></i>EN DIRECT</div>
  <div class="gros" style="font-size:calc(var(--u)*5.6)"><span class="mot" data-lettres="Enregistrez votre présence" style="--d:.3s"></span></div>
  <div class="pres">
    <div class="qr zoom" style="--d:1.2s"><img src="<?= $B ?>/assets/img/pres_site/qr_presence.png" alt="QR code de la liste de présence"></div>
    <div class="cpts in" style="--d:1.8s">
      <div class="eyebrow">Scannez avec votre téléphone</div>
      <div class="l"><div class="c"><b id="cT">0</b><small>Présents</small></div><div class="c"><b id="cH">0</b><small>Hommes</small></div><div class="c"><b id="cF">0</b><small>Femmes</small></div></div>
    </div>
  </div>
</section>

<!-- 5 · Slogans -->
<section class="scene" data-t="10000">
  <div class="logoZone zoom" style="--d:.2s;width:calc(var(--u)*20);height:calc(var(--u)*20)"><span class="halo"></span><span class="an"></span><span class="an b"></span><img src="<?= $B ?>/assets/img/pres_logo.png" alt="JOSPIA 2026"></div>
  <div class="slog in" style="--d:.9s">JOSPIA, votre formation,<br><span class="or">notre priorité !</span></div>
  <div class="sep in" style="--d:1.6s"></div>
  <div class="slog2 in" style="--d:2s">AEEMCI, pour une identité islamique !</div>
  <div class="eyebrow in" style="--d:3s">Soyez les bienvenus · Barakallahu fikum</div>
</section>

<div class="pied" id="pts"></div>
<button class="btnf" id="bf" type="button" title="Plein écran (F)" aria-label="Plein écran">&#x26F6;</button>
<div class="aide">F : plein écran · ← → : changer d'écran · Espace : pause</div>

<script>
(function(){
  var BASE=<?= json_encode($B) ?>;
  /* lettres animées */
  [].forEach.call(document.querySelectorAll('[data-lettres]'),function(m){var t=m.getAttribute('data-lettres');m.setAttribute('aria-label',t);
    t.split('').forEach(function(ch,i){var s=document.createElement('span');s.style.setProperty('--i',i);s.textContent=ch===' '?' ':ch;s.setAttribute('aria-hidden','true');m.appendChild(s)})});
  var sc=[].slice.call(document.querySelectorAll('.scene')),n=sc.length,cur=-1,tm=null,pause=false,pts=document.getElementById('pts');
  sc.forEach(function(_,i){var d=document.createElement('span');d.className='pt';pts.appendChild(d)});
  function montrer(i){
    var prev=cur>=0?sc[cur]:null;cur=(i+n)%n;
    if(prev){prev.classList.add('out');setTimeout(function(){prev.classList.remove('on','out')},800)}
    setTimeout(function(){var s=sc[cur];s.classList.remove('on');void s.offsetWidth;s.classList.add('on');
      [].forEach.call(pts.children,function(p,k){p.classList.toggle('on',k===cur)});
      if(cur===0||cur===1)confetti(cur===1?160:90);
      if(s.querySelector('#cT'))lire()},prev?820:0);
    planifier()}
  function planifier(){clearTimeout(tm);if(pause)return;tm=setTimeout(function(){montrer(cur+1)},+sc[cur].getAttribute('data-t')+820)}
  document.addEventListener('keydown',function(e){
    if(e.key==='ArrowRight')montrer(cur+1);else if(e.key==='ArrowLeft')montrer(cur-1);
    else if(e.key===' '){e.preventDefault();pause=!pause;if(pause)clearTimeout(tm);else planifier()}
    else if(e.key==='f'||e.key==='F')pl()});
  document.addEventListener('click',function(e){if(e.target.closest&&e.target.closest('.btnf'))return;var x=e.clientX/innerWidth;if(x<.25)montrer(cur-1);else if(x>.75)montrer(cur+1)});
  function pl(){var d=document.documentElement;if(!document.fullscreenElement){(d.requestFullscreen||d.webkitRequestFullscreen||function(){}).call(d)}else{(document.exitFullscreen||document.webkitExitFullscreen).call(document)}}
  document.getElementById('bf').onclick=pl;
  /* compteur de présence en direct */
  function lire(){fetch(BASE+'/presence_lancement?compteur=1',{cache:'no-store'}).then(function(r){return r.json()}).then(function(d){
    ['T:total','H:hommes','F:femmes'].forEach(function(p){var a=p.split(':'),el=document.getElementById('c'+a[0]),v=d[a[1]];if(el&&el.textContent!==String(v)){el.textContent=v;el.style.transform='scale(1.3)';setTimeout(function(){el.style.transform=''},300)}})}).catch(function(){})}
  setInterval(function(){if(cur>=0&&sc[cur].querySelector('#cT'))lire()},4000);
  /* fond animé : étoiles à 8 branches, étincelles et confettis */
  var cv=document.getElementById('cv'),cx=cv.getContext('2d'),W,H,DPR=Math.min(2,devicePixelRatio||1),etoiles=[],etincelles=[],conf=[];
  function taille(){W=innerWidth;H=innerHeight;cv.width=W*DPR;cv.height=H*DPR;cx.setTransform(DPR,0,0,DPR,0,0);
    etoiles=[];var N=Math.round(W*H/90000)+6;for(var i=0;i<N;i++)etoiles.push({x:Math.random()*W,y:Math.random()*H,r:20+Math.random()*60,a:Math.random()*6.28,v:(Math.random()-.5)*.004,o:.05+Math.random()*.1});
    etincelles=[];var M=Math.round(W*H/16000)+20;for(var j=0;j<M;j++)etincelles.push(nv(true))}
  function nv(init){return{x:Math.random()*W,y:init?Math.random()*H:H+10,r:1+Math.random()*3,v:.25+Math.random()*.9,d:Math.random()*6.28,o:.3+Math.random()*.6}}
  function etoile(x,y,r,a){cx.beginPath();for(var k=0;k<16;k++){var rr=k%2?r*.62:r,t=a+k*Math.PI/8;cx[k?'lineTo':'moveTo'](x+Math.cos(t)*rr,y+Math.sin(t)*rr)}cx.closePath()}
  function confetti(nb){var cols=['#FD7521','#FFA45E','#ffffff','#ffd9b8','#7be0a6'];for(var i=0;i<nb;i++){var side=i%2;conf.push({x:side?W+10:-10,y:H*.55+Math.random()*H*.2,vx:(side?-1:1)*(6+Math.random()*12),vy:-(10+Math.random()*16),w:6+Math.random()*8,h:10+Math.random()*10,r:Math.random()*6,vr:(Math.random()-.5)*.4,c:cols[i%cols.length],l:0})}}
  var t0=0;
  function boucle(t){cx.clearRect(0,0,W,H);
    cx.lineWidth=1.6;etoiles.forEach(function(s){s.a+=s.v;cx.strokeStyle='rgba(255,255,255,'+s.o+')';etoile(s.x,s.y,s.r,s.a);cx.stroke()});
    etincelles.forEach(function(p,i){p.y-=p.v;p.x+=Math.sin(t/1200+p.d)*.4;if(p.y<-10)etincelles[i]=nv(false);
      var g=cx.createRadialGradient(p.x,p.y,0,p.x,p.y,p.r*4);g.addColorStop(0,'rgba(255,164,94,'+p.o+')');g.addColorStop(1,'rgba(255,164,94,0)');cx.fillStyle=g;cx.beginPath();cx.arc(p.x,p.y,p.r*4,0,6.283);cx.fill()});
    conf=conf.filter(function(c){return c.y<H+40&&c.l<400});
    conf.forEach(function(c){c.l++;c.vy+=.38;c.vx*=.985;c.x+=c.vx;c.y+=c.vy;c.r+=c.vr;cx.save();cx.translate(c.x,c.y);cx.rotate(c.r);cx.fillStyle=c.c;cx.fillRect(-c.w/2,-c.h/2,c.w,c.h*Math.abs(Math.cos(c.r*1.5)));cx.restore()});
    requestAnimationFrame(boucle)}
  addEventListener('resize',taille);taille();requestAnimationFrame(boucle);
  /* adaptation : si une scène dépasse l'écran, son contenu est réduit */
  function ajuster(){sc.forEach(function(s){var was=s.style.visibility;s.style.visibility='hidden';s.style.display='flex';s.style.zoom=1;
    var cs=getComputedStyle(s),max=innerHeight-parseFloat(cs.paddingTop)-parseFloat(cs.paddingBottom),h=0,k=[].slice.call(s.children),g=parseFloat(cs.rowGap)||0;
    var wmax=0,lim=innerWidth-parseFloat(cs.paddingLeft)-parseFloat(cs.paddingRight);
    k.forEach(function(c){h+=c.offsetHeight;wmax=Math.max(wmax,c.scrollWidth)}); h+=g*(k.length-1);
    var z=Math.min(1,h>max?max/h:1,wmax>lim?lim/wmax:1);if(z<1)s.style.zoom=Math.max(.4,z);s.style.display='';s.style.visibility=was})}
  addEventListener('resize',ajuster);if(document.fonts&&document.fonts.ready)document.fonts.ready.then(ajuster);ajuster();
  setTimeout(function(){montrer(0)},300);
})();
</script>
</body>
</html>
