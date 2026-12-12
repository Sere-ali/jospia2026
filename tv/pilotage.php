<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/tv.php';
exigerRole(TV_ROLES);
date_default_timezone_set('Africa/Abidjan');
tvPreparer($pdo);

// ---------- Actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $nom = tvCompteNom();

    if ($action === 'antenne') {
        $statut = $_POST['statut'] ?? '';
        if (!array_key_exists($statut, TV_STATUTS)) {
            $_SESSION['flash_erreur'] = "Statut d'antenne inconnu.";
            redirect('/tv/pilotage');
        }
        $titre = mb_substr(trim((string)($_POST['titre'] ?? '')), 0, 255);
        $bandeau = mb_substr(trim((string)($_POST['bandeau'] ?? '')), 0, 255);
        $type = $_POST['source_type'] ?? 'youtube';
        $lien = (string)($_POST['source_url'] ?? '');
        // Sans nouveau lien, on garde la diffusion déjà enregistrée (pause puis reprise sans recoller le lien).
        $actuel = $pdo->query("SELECT source_type, source_url FROM tv_etat WHERE id = 1")->fetch();
        $sourceType = $actuel['source_type'];
        $sourceUrl = $actuel['source_url'];
        if (trim($lien) !== '') {
            [$t, $url] = tvSourceValide($type, $lien);
            if ($t === null) {
                $_SESSION['flash_erreur'] = $url;
                redirect('/tv/pilotage');
            }
            $sourceType = $t;
            $sourceUrl = $url;
        }
        if ($statut === 'direct' && $sourceUrl === '') {
            $_SESSION['flash_erreur'] = "Collez le lien de la diffusion pour passer en direct.";
            redirect('/tv/pilotage');
        }
        $arretD = DateTime::createFromFormat('Y-m-d\TH:i', trim((string)($_POST['arret_prevu'] ?? '')));
        $arretSql = $arretD ? $arretD->format('Y-m-d H:i:s') : null;
        $pdo->prepare("UPDATE tv_etat SET statut = ?, titre = ?, bandeau = ?, source_type = ?, source_url = ?, arret_prevu = ?, maj_nom = ?, maj_at = NOW() WHERE id = 1")
            ->execute([$statut, $titre, $bandeau, $sourceType, $sourceUrl, $arretSql, $nom]);
        $_SESSION['flash_succes'] = $statut === 'direct' ? "La chaîne est en direct." : "Antenne mise à jour : " . TV_STATUTS[$statut] . ".";
        redirect('/tv/pilotage');
    }

    if ($action === 'playlist_ajouter') {
        $titre = trim((string)($_POST['titre'] ?? ''));
        $duree = (int)($_POST['duree_min'] ?? 0);
        [$t, $url] = tvSourceValide($_POST['source_type'] ?? 'youtube', (string)($_POST['source_url'] ?? ''));
        if (mb_strlen($titre) < 2) { $_SESSION['flash_erreur'] = "Indiquez le titre de l'élément."; redirect('/tv/pilotage'); }
        if ($duree < 1 || $duree > 600) { $_SESSION['flash_erreur'] = "La durée doit être entre 1 et 600 minutes."; redirect('/tv/pilotage'); }
        if ($t === null) { $_SESSION['flash_erreur'] = $url; redirect('/tv/pilotage'); }
        $pdo->prepare("INSERT INTO tv_playlist (titre, source_type, source_url, duree_min, saisi_nom, ordre) VALUES (?,?,?,?,?,(SELECT x.m + 1 FROM (SELECT COALESCE(MAX(ordre),0) AS m FROM tv_playlist) x))")
            ->execute([mb_substr($titre, 0, 255), $t, $url, $duree, $nom]);
        $_SESSION['flash_succes'] = "Élément ajouté à la liste de diffusion.";
        redirect('/tv/pilotage');
    }

    if ($action === 'playlist_deplacer') {
        // Ordre de passage défini par la commission MIC : on échange avec l'élément voisin.
        $id = (int)($_POST['id'] ?? 0);
        $sens = ($_POST['sens'] ?? '') === 'haut' ? '<' : '>';
        $ordre = $pdo->prepare("SELECT ordre FROM tv_playlist WHERE id = ?"); $ordre->execute([$id]);
        $o = $ordre->fetchColumn();
        if ($o !== false) {
            $voisin = $pdo->prepare("SELECT id, ordre FROM tv_playlist WHERE ordre $sens ? ORDER BY ordre " . ($sens === '<' ? 'DESC' : 'ASC') . " LIMIT 1");
            $voisin->execute([$o]);
            if ($v = $voisin->fetch()) {
                $pdo->prepare("UPDATE tv_playlist SET ordre = ? WHERE id = ?")->execute([(int)$v['ordre'], $id]);
                $pdo->prepare("UPDATE tv_playlist SET ordre = ? WHERE id = ?")->execute([(int)$o, (int)$v['id']]);
            }
        }
        redirect('/tv/pilotage');
    }

    if ($action === 'playlist_activer') {
        // Retirer de la diffusion sans supprimer : la commission peut activer ou désactiver.
        $pdo->prepare("UPDATE tv_playlist SET actif = 1 - actif WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
        $_SESSION['flash_succes'] = "Liste de diffusion mise à jour.";
        redirect('/tv/pilotage');
    }

    if ($action === 'playlist_supprimer') {
        // Suppression réservée au super administrateur.
        if (!estSuperAdmin()) {
            $_SESSION['flash_erreur'] = "Seul le super administrateur peut supprimer un élément de la liste.";
            redirect('/tv/pilotage');
        }
        $pdo->prepare("DELETE FROM tv_playlist WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
        $_SESSION['flash_succes'] = "Élément retiré de la liste.";
        redirect('/tv/pilotage');
    }

    if ($action === 'arreter') {
        $pdo->prepare("UPDATE tv_etat SET statut = 'hors_antenne', arret_prevu = NULL, maj_nom = ?, maj_at = NOW() WHERE id = 1")
            ->execute([$nom]);
        $_SESSION['flash_succes'] = "Diffusion arrêtée.";
        redirect('/tv/pilotage');
    }

    if ($action === 'programme') {
        $debut = DateTime::createFromFormat('Y-m-d\TH:i', (string)($_POST['debut'] ?? ''));
        $fin = trim((string)($_POST['fin'] ?? ''));
        $finD = $fin !== '' ? DateTime::createFromFormat('Y-m-d\TH:i', $fin) : null;
        $titre = trim((string)($_POST['titre'] ?? ''));
        $lieu = mb_substr(trim((string)($_POST['lieu'] ?? '')), 0, 150);
        $description = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 2000);
        if (!$debut) { $_SESSION['flash_erreur'] = "Date et heure de début invalides."; redirect('/tv/pilotage'); }
        if (mb_strlen($titre) < 2) { $_SESSION['flash_erreur'] = "Indiquez le titre de l'activité."; redirect('/tv/pilotage'); }
        if ($finD && $finD <= $debut) { $_SESSION['flash_erreur'] = "La fin doit être après le début."; redirect('/tv/pilotage'); }
        $typeElt = ($_POST['type'] ?? '') === 'publicite' ? 'publicite' : 'activite';
        $srcType = null; $srcUrl = null;
        if (trim((string)($_POST['source_url'] ?? '')) !== '') {
            [$t, $url] = tvSourceValide($_POST['source_type'] ?? '', (string)$_POST['source_url']);
            if ($t === null) { $_SESSION['flash_erreur'] = $url; redirect('/tv/pilotage'); }
            $srcType = $t; $srcUrl = $url;
        }
        $pdo->prepare("INSERT INTO tv_programme (debut, fin, titre, description, lieu, saisi_nom, source_type, source_url, type) VALUES (?,?,?,?,?,?,?,?,?)")
            ->execute([$debut->format('Y-m-d H:i:s'), $finD ? $finD->format('Y-m-d H:i:s') : null, mb_substr($titre, 0, 255), $description, $lieu, $nom, $srcType, $srcUrl, $typeElt]);
        $_SESSION['flash_succes'] = "Activité ajoutée au programme.";
        redirect('/tv/pilotage');
    }

    if ($action === 'programme_statut') {
        $id = (int)($_POST['id'] ?? 0);
        $statut = $_POST['statut'] ?? '';
        if (!in_array($statut, ['prevu', 'en_cours', 'termine', 'reporte', 'annule'], true)) {
            $_SESSION['flash_erreur'] = "Statut inconnu."; redirect('/tv/pilotage');
        }
        $pdo->prepare("UPDATE tv_programme SET statut = ?, modifie_nom = ?, modifie_at = NOW() WHERE id = ?")
            ->execute([$statut, $nom, $id]);
        $_SESSION['flash_succes'] = "Programme mis à jour.";
        redirect('/tv/pilotage');
    }

    if ($action === 'archive') {
        $titre = trim((string)($_POST['titre'] ?? ''));
        $date = trim((string)($_POST['date_activite'] ?? ''));
        [$t, $url] = tvSourceValide($_POST['source_type'] ?? 'youtube', (string)($_POST['source_url'] ?? ''));
        if (mb_strlen($titre) < 2) { $_SESSION['flash_erreur'] = "Indiquez le titre du replay."; redirect('/tv/pilotage'); }
        if ($t === null) { $_SESSION['flash_erreur'] = $url; redirect('/tv/pilotage'); }
        $pdo->prepare("INSERT INTO tv_archives (titre, date_activite, source_type, source_url, saisi_nom) VALUES (?,?,?,?,?)")
            ->execute([mb_substr($titre, 0, 255), $date !== '' ? $date : null, $t, $url, $nom]);
        $_SESSION['flash_succes'] = "Replay ajouté.";
        redirect('/tv/pilotage');
    }

    if ($action === 'supprimer_archive') {
        // Seul le super administrateur peut retirer une archive.
        if (!estSuperAdmin()) {
            $_SESSION['flash_erreur'] = "Seul le super administrateur peut supprimer un replay.";
            redirect('/tv/pilotage');
        }
        $pdo->prepare("DELETE FROM tv_archives WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
        $_SESSION['flash_succes'] = "Replay retiré.";
        redirect('/tv/pilotage');
    }
}

// ---------- Lecture ----------
$etat = $pdo->query("SELECT * FROM tv_etat WHERE id = 1")->fetch();
$programme = $pdo->query("SELECT * FROM tv_programme WHERE DATE(debut) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) ORDER BY debut LIMIT 100")->fetchAll();
$playlist = $pdo->query("SELECT * FROM tv_playlist ORDER BY ordre, id")->fetchAll();
$archives = $pdo->query("SELECT * FROM tv_archives ORDER BY COALESCE(date_activite, created_at) DESC, id DESC LIMIT 100")->fetchAll();
$libellesProgramme = ['prevu' => 'Prévu', 'en_cours' => 'En cours', 'termine' => 'Terminé', 'reporte' => 'Reporté', 'annule' => 'Annulé'];

$titrePage = "JOSPIA TV — Pilotage";
require_once __DIR__ . '/../includes/header.php';
?>

<section class="section">
<div class="container">

    <div class="tv-pilote-entete">
        <div>
            <p class="eyebrow">Mobilisation, information et communication</p>
            <h1>Pilotage de JOSPIA TV</h1>
            <p class="tv-sous">Ce que vous mettez ici apparaît en direct sur la page <a href="<?= BASE_URL ?>/tv/index" target="_blank" rel="noopener">JOSPIA TV</a>.</p>
        </div>
        <div class="tv-badge <?= $etat['statut'] === 'direct' ? 'live' : '' ?>"><span class="tv-point"></span><?= e(TV_STATUTS[$etat['statut']] ?? 'Hors antenne') ?></div>
    </div>

    <!-- 1. Antenne -->
    <div class="carte tv-pilote-carte">
        <h2>1. Antenne</h2>
        <p class="tv-note">Collez le lien de la diffusion faite sur YouTube Live ou Facebook Live (ou un flux .m3u8). Dernière mise à jour : <?= $etat['maj_at'] ? e(date('d/m/Y H:i', strtotime($etat['maj_at']))) . ' par ' . e($etat['maj_nom']) : 'jamais' ?>.</p>
        <form method="post" class="tv-form">
            <input type="hidden" name="action" value="antenne">
            <div class="tv-boutons-statut">
                <?php foreach (TV_STATUTS as $cle => $lib): if ($cle === 'pause') continue; ?>
                    <label class="tv-choix <?= $etat['statut'] === $cle ? 'actif' : '' ?>">
                        <input type="radio" name="statut" value="<?= e($cle) ?>" <?= $etat['statut'] === $cle ? 'checked' : '' ?>> <?= e($lib) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="tv-grille-form">
                <label>Plateforme
                    <select name="source_type">
                        <?php $typeActuel = $etat['source_type'] ?? 'youtube'; ?>
                        <option value="youtube" <?= $typeActuel === 'youtube' ? 'selected' : '' ?>>YouTube Live</option>
                        <option value="facebook" <?= $typeActuel === 'facebook' ? 'selected' : '' ?>>Facebook Live</option>
                        <option value="hls" <?= $typeActuel === 'hls' ? 'selected' : '' ?>>Flux HLS (.m3u8)</option>
                        <option value="mp4" <?= $typeActuel === 'mp4' ? 'selected' : '' ?>>Vidéo du site (boucle)</option>
                    </select>
                </label>
                <label>Lien de la diffusion
                    <input type="text" name="source_url" maxlength="500" placeholder="https://www.youtube.com/live/... ou /assets/tv/fichier.mp4" value="">
                </label>
                <label>Titre affiché
                    <input type="text" name="titre" maxlength="255" value="<?= e($etat['titre']) ?>" placeholder="Ex. Ouverture du séminaire">
                </label>
                <label>Arrêter automatiquement à (optionnel)
                    <input type="datetime-local" name="arret_prevu" value="<?= !empty($etat['arret_prevu']) ? e(date('Y-m-d\TH:i', strtotime($etat['arret_prevu']))) : '' ?>">
                </label>
                <label>Bandeau défilant (optionnel)
                    <input type="text" name="bandeau" maxlength="255" value="<?= e($etat['bandeau']) ?>" placeholder="Ex. Pause déjeuner jusqu'à 14 h">
                </label>
            </div>
            <p class="tv-note">Le lien enregistré est conservé : laissez le champ vide pour passer en pause, changer le titre ou revenir en direct sur la même diffusion. Collez un lien seulement pour une nouvelle diffusion.</p>
            <button class="btn btn-primaire" type="submit">Mettre à l'antenne</button>
        </form>
        <form method="post" class="tv-form" style="margin-top:10px;">
            <input type="hidden" name="action" value="arreter">
            <button class="btn btn-outline" type="submit" onclick="return confirm('Arrêter la diffusion maintenant ?');">Arrêter la diffusion maintenant</button>
        </form>
    </div>

    <!-- 2. Programme -->
    <div class="carte tv-pilote-carte">
        <h2>2. Programme</h2>
        <form method="post" class="tv-form tv-grille-form">
            <input type="hidden" name="action" value="programme">
            <label>Début<input type="datetime-local" name="debut" required></label>
            <label>Fin (optionnel)<input type="datetime-local" name="fin"></label>
            <label>Type
                <select name="type">
                    <option value="activite">Activité</option>
                    <option value="publicite">Publicité (entre deux activités)</option>
                </select>
            </label>
            <label>Activité ou publicité<input type="text" name="titre" maxlength="255" required placeholder="Ex. Enseignement du matin"></label>
            <label>Lieu<input type="text" name="lieu" maxlength="150" placeholder="Ex. Grande salle"></label>
            <label class="tv-pleine">Description (optionnel)<textarea name="description" rows="2" maxlength="2000"></textarea></label>
            <label>Plateforme de cette activité (pour « Suivre le programme »)
                <select name="source_type">
                    <option value="youtube">YouTube Live</option>
                    <option value="facebook">Facebook Live</option>
                    <option value="hls">Flux HLS (.m3u8)</option>
                    <option value="mp4">Vidéo du site (fichier)</option>
                </select>
            </label>
            <label>Lien de l'activité (optionnel)<input type="text" name="source_url" maxlength="500" placeholder="Laisser vide si pas de diffusion"></label>
            <div><button class="btn btn-primaire" type="submit">Ajouter au programme</button></div>
        </form>

        <div class="tv-table-wrap">
        <table class="tv-table">
            <thead><tr><th>Début</th><th>Activité</th><th>Lieu</th><th>Statut</th></tr></thead>
            <tbody>
            <?php if (!$programme): ?><tr><td colspan="4">Aucune activité programmée.</td></tr><?php endif; ?>
            <?php foreach ($programme as $p): ?>
                <tr>
                    <td><?= e(date('d/m H:i', strtotime($p['debut']))) ?><?= $p['fin'] ? ' → ' . e(date('H:i', strtotime($p['fin']))) : '' ?></td>
                    <td><strong><?= e($p['titre']) ?></strong> <?= ($p['type'] ?? '') === 'publicite' ? '<small>(publicité)</small>' : '' ?><?= $p['lieu'] ? '<br><small>' . e($p['lieu']) . '</small>' : '' ?></td>
                    <td><?= e($p['lieu']) ?></td>
                    <td>
                        <form method="post" class="tv-statut-form">
                            <input type="hidden" name="action" value="programme_statut">
                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <select name="statut" onchange="this.form.submit()">
                                <?php foreach ($libellesProgramme as $cle => $lib): ?>
                                    <option value="<?= e($cle) ?>" <?= $p['statut'] === $cle ? 'selected' : '' ?>><?= e($lib) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p class="tv-note">Pour annuler ou reporter une activité, changez son statut. Les lignes ne sont pas supprimées.</p>
    </div>

    <!-- 4. Liste de diffusion -->
    <div class="carte tv-pilote-carte">
        <h2>4. Liste de diffusion (dans l'ordre)</h2>
        <p class="tv-note">Choisissez « Suivre la liste » dans <b>1. Antenne</b>. La chaîne diffuse les éléments <b>dans l'ordre affiché</b>, chacun pendant sa durée, puis revient au premier. Utilisez ↑ et ↓ pour changer l'ordre.</p>
        <form method="post" class="tv-form tv-grille-form">
            <input type="hidden" name="action" value="playlist_ajouter">
            <label>Titre<input type="text" name="titre" maxlength="255" required placeholder="Ex. Témoignage des séminaristes"></label>
            <label>Plateforme
                <select name="source_type">
                    <option value="youtube">YouTube</option>
                    <option value="facebook">Facebook</option>
                    <option value="hls">Flux HLS (.m3u8)</option>
                    <option value="mp4">Vidéo du site (fichier)</option>
                </select>
            </label>
            <label>Lien<input type="text" name="source_url" maxlength="500" required placeholder="https://www.youtube.com/watch?v=..."></label>
            <label>Durée (minutes)<input type="number" name="duree_min" min="1" max="600" value="5" required></label>
            <div><button class="btn btn-primaire" type="submit">Ajouter à la liste</button></div>
        </form>

        <div class="tv-table-wrap">
        <table class="tv-table">
            <thead><tr><th>N°</th><th>Titre</th><th>Durée</th><th>Statut</th><th></th></tr></thead>
            <tbody>
            <?php if (!$playlist): ?><tr><td colspan="5">La liste est vide.</td></tr><?php endif; ?>
            <?php $rang = 0; foreach ($playlist as $pl): $rang++; ?>
                <tr>
                    <td><?= $rang ?></td>
                    <td><?= e($pl['titre']) ?></td>
                    <td><?= (int)$pl['duree_min'] ?> min</td>
                    <td><?= $pl['actif'] ? '<span class="oui">Dans la liste</span>' : '<span class="non">Retiré</span>' ?></td>
                    <td>
                        <form method="post" style="display:inline">
                            <input type="hidden" name="action" value="playlist_deplacer">
                            <input type="hidden" name="id" value="<?= (int)$pl['id'] ?>">
                            <button class="btn btn-sm btn-outline" name="sens" value="haut" type="submit">↑</button>
                            <button class="btn btn-sm btn-outline" name="sens" value="bas" type="submit">↓</button>
                        </form>
                        <form method="post" style="display:inline">
                            <input type="hidden" name="action" value="playlist_activer">
                            <input type="hidden" name="id" value="<?= (int)$pl['id'] ?>">
                            <button class="btn btn-sm btn-outline" type="submit"><?= $pl['actif'] ? 'Retirer' : 'Remettre' ?></button>
                        </form>
                        <?php if (estSuperAdmin()): ?>
                        <form method="post" style="display:inline" onsubmit="return confirm('Supprimer définitivement cet élément ?');">
                            <input type="hidden" name="action" value="playlist_supprimer">
                            <input type="hidden" name="id" value="<?= (int)$pl['id'] ?>">
                            <button class="btn btn-sm btn-outline" type="submit">Supprimer</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

    <!-- 3. Replays -->
    <div class="carte tv-pilote-carte">
        <h2>3. Replays</h2>
        <form method="post" class="tv-form tv-grille-form">
            <input type="hidden" name="action" value="archive">
            <label>Titre du replay<input type="text" name="titre" maxlength="255" required placeholder="Ex. Louange du soir — 12 déc."></label>
            <label>Date de l'activité<input type="date" name="date_activite"></label>
            <label>Plateforme
                <select name="source_type">
                    <option value="youtube">YouTube</option>
                    <option value="facebook">Facebook</option>
                </select>
            </label>
            <label>Lien du replay<input type="url" name="source_url" maxlength="500" required placeholder="https://..."></label>
            <div><button class="btn btn-primaire" type="submit">Ajouter le replay</button></div>
        </form>

        <div class="tv-table-wrap">
        <table class="tv-table">
            <thead><tr><th>Date</th><th>Titre</th><th>Lien</th><?php if (estSuperAdmin()): ?><th></th><?php endif; ?></tr></thead>
            <tbody>
            <?php if (!$archives): ?><tr><td colspan="4">Aucun replay pour l'instant.</td></tr><?php endif; ?>
            <?php foreach ($archives as $a): ?>
                <tr>
                    <td><?= $a['date_activite'] ? e(date('d/m/Y', strtotime($a['date_activite']))) : '' ?></td>
                    <td><?= e($a['titre']) ?></td>
                    <td><a href="<?= e($a['source_url']) ?>" target="_blank" rel="noopener">Voir</a></td>
                    <?php if (estSuperAdmin()): ?>
                    <td>
                        <form method="post" onsubmit="return confirm('Retirer ce replay ?');">
                            <input type="hidden" name="action" value="supprimer_archive">
                            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                            <button class="btn btn-sm btn-outline" type="submit">Retirer</button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

</div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
