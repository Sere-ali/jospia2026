<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/tv.php';
date_default_timezone_set('Africa/Abidjan');
tvPreparer($pdo);

$titrePage = "JOSPIA TV — Direct";
$manifestPage = '/tv/manifest.php';
$iconeTactile = '/assets/icons/tv-apple-touch-icon.png';
$d = tvEtat($pdo);
$e = $d['etat'];
$archives = $pdo->query("SELECT id, titre, date_activite, source_type, source_url FROM tv_archives ORDER BY COALESCE(date_activite, created_at) DESC, id DESC LIMIT 24")->fetchAll();
$etatInitial = [
    'statut' => $e['statut'],
    'statut_libelle' => TV_STATUTS[$e['statut']] ?? 'Hors antenne',
    'titre' => $e['titre'],
    'bandeau' => $e['bandeau'],
    'source_type' => $e['source_type'],
    'source_url' => $e['statut'] === 'direct' ? $e['source_url'] : '',
    'programme' => $d['programme'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<section class="tv">
<div class="container">

    <div class="tv-entete">
        <div>
            <span class="tv-logo">JOSPIA <span>TV</span></span>
            <p class="tv-sous">Les activités des JOSPIA 2026, en direct et en replay.</p>
        </div>
        <div class="tv-badge" id="tv-badge"><span class="tv-point"></span><span id="tv-badge-texte"><?= e($etatInitial['statut_libelle']) ?></span></div>
    </div>

    <div class="tv-grille">
        <div class="tv-ecran-bloc">
            <div class="tv-ecran" id="tv-ecran">
                <div class="tv-hors" id="tv-hors">
                    <p class="tv-hors-titre">Hors antenne</p>
                    <p class="tv-hors-sous" id="tv-hors-sous">La diffusion reprendra bientôt.</p>
                </div>
            </div>
            <div class="tv-infos">
                <h2 id="tv-titre"><?= e($etatInitial['titre'] ?: 'JOSPIA TV') ?></h2>
                <p class="tv-maj" id="tv-maj">Mise à jour automatique</p>
            </div>
            <div class="tv-bandeau" id="tv-bandeau" <?= $etatInitial['bandeau'] === '' ? 'hidden' : '' ?>><span id="tv-bandeau-texte"><?= e($etatInitial['bandeau']) ?></span></div>
        </div>

        <aside class="tv-programme">
            <h3>Programme</h3>
            <ul id="tv-prog-liste" class="tv-prog-liste"></ul>
        </aside>
    </div>

    <div class="tv-archives-bloc">
        <h3>Replays</h3>
        <?php if (!$archives): ?>
            <p class="tv-note">Les replays des activités apparaîtront ici.</p>
        <?php else: ?>
        <div class="tv-archives">
            <?php foreach ($archives as $a): ?>
                <a class="tv-archive" href="<?= e($a['source_url']) ?>" target="_blank" rel="noopener">
                    <span class="tv-archive-play">▶</span>
                    <span class="tv-archive-titre"><?= e($a['titre']) ?></span>
                    <span class="tv-archive-date"><?= $a['date_activite'] ? date('d/m/Y', strtotime($a['date_activite'])) : '' ?></span>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

</div>
</section>

<script src="https://cdnjs.cloudflare.com/ajax/libs/hls.js/1.5.13/hls.min.js" defer></script>
<script>
(function () {
    var ETAT = <?= json_encode($etatInitial, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    var ECRAN = document.getElementById('tv-ecran');
    // Boutons du téléspectateur : son et plein écran. Pas de pause ni de déplacement.
    ECRAN.style.position = 'relative';
    var CMD = document.createElement('div');
    CMD.style.cssText = 'position:absolute;right:12px;bottom:12px;display:flex;gap:8px;z-index:5';
    CMD.innerHTML = '<button type="button" id="tv-son" style="padding:8px 14px;border:0;border-radius:8px;background:rgba(0,0,0,.6);color:#fff;font-weight:600;cursor:pointer">🔊 Activer le son</button>'
        + '<button type="button" id="tv-plein" style="padding:8px 14px;border:0;border-radius:8px;background:rgba(0,0,0,.6);color:#fff;font-weight:600;cursor:pointer">⛶ Plein écran</button>';
    // Les boutons apparaissent au toucher ou au clic sur l'écran, puis disparaissent après quelques secondes.
    CMD.style.transition = 'opacity .3s'; CMD.style.opacity = '0'; CMD.style.pointerEvents = 'none';
    ECRAN.appendChild(CMD);
    var timerCmd = null;
    function cacherCommandes() { CMD.style.opacity = '0'; CMD.style.pointerEvents = 'none'; }
    function montrerCommandes() {
        CMD.style.opacity = '1'; CMD.style.pointerEvents = 'auto';
        clearTimeout(timerCmd); timerCmd = setTimeout(cacherCommandes, 3500);
    }
    ['click', 'touchstart', 'mousemove'].forEach(function (ev) { ECRAN.addEventListener(ev, montrerCommandes, { passive: true }); });
    var BTN_SON = CMD.querySelector('#tv-son');
    function majBoutonSon() { BTN_SON.textContent = (video && !video.muted) ? '🔇 Couper le son' : '🔊 Activer le son'; }
    BTN_SON.addEventListener('click', function () {
        sonAutorise = true;
        if (video) { video.muted = !video.muted; if (video.paused) video.play().catch(function () {}); }
        majBoutonSon();
    });
    CMD.querySelector('#tv-plein').addEventListener('click', function () {
        var f = ECRAN.requestFullscreen || ECRAN.webkitRequestFullscreen;
        if (f) f.call(ECRAN);
    });
    var HORS = document.getElementById('tv-hors');
    var BADGE = document.getElementById('tv-badge');
    var BADGE_TXT = document.getElementById('tv-badge-texte');
    var TITRE = document.getElementById('tv-titre');
    var MAJ = document.getElementById('tv-maj');
    var BANDEAU = document.getElementById('tv-bandeau');
    var BANDEAU_TXT = document.getElementById('tv-bandeau-texte');
    var LISTE = document.getElementById('tv-prog-liste');
    var HORS_SOUS = document.getElementById('tv-hors-sous');
    var sourceCourante = null;
    // Son : le navigateur n'autorise le son automatique qu'après un premier geste du téléspectateur sur la page.
    var sonAutorise = false;
    ['click', 'keydown', 'touchstart'].forEach(function (ev) {
        document.addEventListener(ev, function () { sonAutorise = true; if (video && video.muted) video.muted = false; });
    });
    var video = null, hls = null;

    function heure(s) { var d = new Date(s.replace(' ', 'T')); return d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }); }
    function jour(s) { var d = new Date(s.replace(' ', 'T')); return d.toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short' }); }

    function arreterLecteur() {
        if (hls) { hls.destroy(); hls = null; }
        if (video) { video.pause(); video.removeAttribute('src'); video.load(); video = null; }
        Array.prototype.slice.call(ECRAN.querySelectorAll('iframe, video')).forEach(function (n) { n.remove(); });
    }

    // Clé d'un élément diffusé : deux publicités identiques restent deux éléments distincts.
    function cleEtat(e) { return e.item_id ? e.item_id + '|' + e.source_url : e.source_url; }
    function rafraichir() { fetch('<?= BASE_URL ?>/tv/etat.php', { cache: 'no-store' }).then(function (r) { return r.json(); }).then(appliquer).catch(function () {}); }

    function afficherSource(type, url, cle, typeElt, position, reste) {
        if (cle === sourceCourante) return;
        arreterLecteur();
        sourceCourante = cle;
        HORS.hidden = !!url;
        if (!url) return;
        if (type === 'mp4') {
            video = document.createElement('video');
            video.src = url; video.autoplay = true; video.loop = (typeElt === 'aleatoire'); video.muted = !sonAutorise;
            video.controls = false; video.playsInline = true;
            // Comme une télé : pas de pause ni de déplacement pour le téléspectateur.
            video.addEventListener('pause', function () { if (video && !video.ended) video.play().catch(function () {}); });
            video.addEventListener('contextmenu', function (ev) { ev.preventDefault(); });
            // Synchronisation « télé » : on reprend au point où la chaîne en est, pour tous les spectateurs.
            video.addEventListener('loadedmetadata', function () {
                if (!position || position <= 0) return;
                if (typeElt === 'aleatoire' && video.duration > 0) { video.currentTime = position % video.duration; return; }
                if (position < video.duration - 0.5) { video.currentTime = position; return; }
                // Activité déjà passée jusqu'au bout : on garde la dernière image jusqu'à la suite du programme.
                video.currentTime = Math.max(0, video.duration - 0.2); video.pause();
            });
            // Son activé dès que le navigateur l'autorise ; sinon la vidéo démarre en silence, et le son revient au premier geste.
            video.play().catch(function () { video.muted = true; video.play().catch(function () {}); });
            majBoutonSon();
            // Fin de la vidéo : pas de répétition. La chaîne reste sur « fin de diffusion »
            // jusqu'à la prochaine activité ou au prochain passage en direct.
            video.addEventListener('ended', function () {
                var courant = video;
                // Élément de la liste (tirage au hasard) : il repart tout de suite, en boucle, jusqu'au prochain programme.
                if (typeElt === 'aleatoire') { courant.currentTime = 0; courant.play().catch(function () { courant.muted = true; courant.play().catch(function () {}); }); return; }
                // Publicité finie : on demande la suite. Si c'est la même publicité encore prévue, on la rejoue.
                // Activité finie : on affiche la fin, puis la chaîne passe à la suite dès qu'elle commence.
                fetch('<?= BASE_URL ?>/tv/etat.php', { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) {
                    if (typeElt === 'publicite' && cleEtat(j) === cle && courant) {
                        courant.currentTime = 0; courant.play().catch(function () {});
                    } else if (typeElt === 'aleatoire' && cleEtat(j) === cle) {
                        // Élément de la liste terminé avant la fin de sa durée : la chaîne ne passe pas en « hors antenne ».
                        // On attend la fin de la durée, puis la liste reprend (même élément, ou suivant).
                        setTimeout(function () { sourceCourante = null; rafraichir(); }, Math.max(1, j.reste_secondes || 1) * 1000);
                    } else {
                        appliquer(j);
                        if (cleEtat(j) === cle) {
                            arreterLecteur();
                            HORS.hidden = false;
                            HORS_SOUS.textContent = 'Fin de la diffusion. Merci de votre attention.';
                        }
                    }
                }).catch(function () {});
            });
            ECRAN.appendChild(video);
        } else if (type === 'hls') {
            video = document.createElement('video');
            video.controls = false; video.autoplay = true; video.playsInline = true;
            video.addEventListener('pause', function () { if (video && !video.ended) video.play().catch(function () {}); });
            video.addEventListener('contextmenu', function (ev) { ev.preventDefault(); });
            ECRAN.appendChild(video);
            if (video.canPlayType('application/vnd.apple.mpegurl')) { video.src = url; }
            else if (window.Hls && Hls.isSupported()) { hls = new Hls({ liveSyncDurationCount: 3 }); hls.loadSource(url); hls.attachMedia(video); }
            else { video.remove(); video = null; HORS.hidden = false; HORS_SOUS.textContent = "Votre navigateur ne peut pas lire ce flux."; }
        } else {
            var f = document.createElement('iframe');
            f.src = url; f.allow = 'autoplay; fullscreen; encrypted-media; picture-in-picture';
            f.allowFullscreen = true; f.setAttribute('title', 'JOSPIA TV en direct');
            ECRAN.appendChild(f);
        }
    }

    function majProgramme(prog) {
        var maintenant = Date.now();
        LISTE.innerHTML = '';
        if (!prog.length) { LISTE.innerHTML = '<li class="tv-vide">Programme à venir.</li>'; return; }
        prog.forEach(function (p) {
            var debut = new Date(p.debut.replace(' ', 'T')).getTime();
            var fin = p.fin ? new Date(p.fin.replace(' ', 'T')).getTime() : debut + 3600000;
            var etat = p.statut === 'annule' ? 'annule' : (maintenant >= debut && maintenant < fin ? 'encours' : (maintenant >= fin ? 'passe' : 'avenir'));
            var li = document.createElement('li');
            li.className = 'tv-prog-item ' + etat;
            var lib = etat === 'encours' ? '<span class="tv-tag">En cours</span>' : (etat === 'annule' ? '<span class="tv-tag gris">Annulé</span>' : (p.statut === 'reporte' ? '<span class="tv-tag or">Reporté</span>' : ''));
            li.innerHTML = '<div class="tv-prog-heure">' + jour(p.debut) + ' · ' + heure(p.debut) + (p.fin ? ' – ' + heure(p.fin) : '') + '</div>'
                + '<div class="tv-prog-titre">' + lib + ' ' + '<span></span></div>'
                + (p.lieu ? '<div class="tv-prog-lieu">' + p.lieu + '</div>' : '');
            li.querySelector('.tv-prog-titre span').textContent = p.titre;
            LISTE.appendChild(li);
        });
    }

    var syncRef = null;
    // Recalage toutes les 2 secondes : si l'appareil a pris du retard, il revient sur le point de la chaîne.
    setInterval(function () {
        if (!video || !syncRef || !video.duration || !isFinite(video.duration) || video.paused) return;
        var attendu = syncRef.pos + (Date.now() - syncRef.at) / 1000;
        var duree = video.duration;
        if (syncRef.type === 'aleatoire') {
            attendu = attendu % duree;
            var ecart = Math.abs(video.currentTime - attendu);
            ecart = Math.min(ecart, duree - ecart);
            if (ecart > 2) video.currentTime = attendu;
        } else if (attendu < duree) {
            if (Math.abs(video.currentTime - attendu) > 2) video.currentTime = attendu;
        }
    }, 2000);
    function appliquer(e) {
        var direct = e.statut === 'direct' && e.source_url;
        BADGE.className = 'tv-badge ' + (direct ? 'live' : '');
        BADGE_TXT.textContent = direct ? 'EN DIRECT' : e.statut_libelle;
        TITRE.textContent = e.titre || 'JOSPIA TV';
        if (e.bandeau) { BANDEAU.hidden = false; BANDEAU_TXT.textContent = e.bandeau; } else { BANDEAU.hidden = true; }
        HORS_SOUS.textContent = e.statut === 'pause' ? "Pause : la diffusion reprend bientôt." : "La diffusion reprendra bientôt.";
        if (direct) {
            // Point de référence de la chaîne : chaque appareil s'y recale (même minute partout).
            syncRef = { pos: e.position_secondes || 0, at: Date.now(), type: e.item_type };
            afficherSource(e.source_type, e.source_url, cleEtat(e), e.item_type, e.position_secondes, e.reste_secondes);
        }
        else { arreterLecteur(); sourceCourante = null; HORS.hidden = false; }
        majProgramme(e.programme || []);
        MAJ.textContent = 'Mis à jour à ' + new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }

    appliquer(ETAT);
    // La commission pilote l'antenne : la page se met à jour toute seule.
    setInterval(rafraichir, 10000);
    setInterval(function () { majProgramme(ETAT.programme || []); }, 60000);
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
