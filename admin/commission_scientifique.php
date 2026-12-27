<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['scientifique', 'admin', 'superadmin']);
$titrePage = "Commission scientifique";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
?>
<section class="section">
    <div class="container">
        <div class="section-titre">
            <span class="eyebrow">Commission scientifique</span>
            <h2>Notes, bulletins et test d'entrée</h2>
        </div>
        <?php if (!empty($_SESSION['flash_succes'])): ?><div class="alert alert-succes"><?= e($_SESSION['flash_succes']) ?></div><?php unset($_SESSION['flash_succes']); endif; ?>
        <?php if (estScientifique()) echo blocTestEntree($pdo); ?>
        <div class="grid grid-2">
            <?php if (estScientifique() || estSuperAdmin()): ?>
            <div class="carte"><h3>Programme journalier</h3><p>Ajouter le fichier du programme et le publier pour tout le monde.</p><a href="<?= BASE_URL ?>/admin/programme" class="btn btn-primaire btn-sm">Ouvrir</a></div>
            <div class="carte"><h3>Niveaux selon les notes</h3><p>Modifier le nom de chaque niveau et son intervalle de notes.</p><a href="<?= BASE_URL ?>/admin/seuils_niveaux" class="btn btn-primaire btn-sm">Ouvrir</a></div>
            <?php endif; ?>
            <div class="carte"><h3>Archives</h3><p>Fichiers Word et PDF de la commission : à ouvrir directement dans Word ou à télécharger.</p><a href="<?= BASE_URL ?>/admin/ressources_scientifique" class="btn btn-primaire btn-sm">Ouvrir</a></div>
            <div class="carte"><h3>Halaqât at-Ta'lîm : niveau de Coran</h3><p>Affecter à chaque séminariste son niveau de Coran : At-Ta’sîs, At-Tamkîn, Al-Itqân ou Al-Ihsân.</p><a href="<?= BASE_URL ?>/admin/halaqat" class="btn btn-primaire btn-sm">Ouvrir</a></div>
            <div class="carte"><h3>Saisie des notes</h3><p>Saisir les notes des séminaristes par matière.</p><a href="<?= BASE_URL ?>/admin/notes" class="btn btn-primaire btn-sm">Ouvrir</a></div>
            <div class="carte"><h3>Bulletins</h3><p>Télécharger les bulletins en PDF (2 par feuille).</p><a href="<?= BASE_URL ?>/admin/bulletins_impression" class="btn btn-primaire btn-sm">Ouvrir</a> <a href="<?= BASE_URL ?>/admin/classement" class="btn btn-outline btn-sm">Classement par niveau</a></div>
<div class="carte"><h3>Saisie du test d'entrée</h3><p>Saisir à la main la note du test d'entrée (sur 20) de chaque séminariste. Elle est reprise sur le bulletin.</p><a href="<?= BASE_URL ?>/admin/test_entree_saisie" class="btn btn-primaire btn-sm">Saisir les notes</a></div>
            <div class="carte"><h3>Conduite</h3><p>Attribuer la note de conduite de chaque séminariste (sur 20). Elle figure automatiquement sur le bulletin.</p><a href="<?= BASE_URL ?>/admin/conduite" class="btn btn-primaire btn-sm">Attribuer la conduite</a></div>
                        <div class="carte"><h3>Test de sortie</h3><p>Ouvrir ou fermer le test de sortie en ligne (30 questions par niveau, 8 minutes) et suivre les notes.</p><a href="<?= BASE_URL ?>/admin/test_sortie" class="btn btn-primaire btn-sm">Ouvrir</a></div>
            <div class="carte"><h3>Test d'entrée</h3><p>Verrouiller / déverrouiller le test, suivre les résultats (durée et notation sur 20).</p><a href="<?= BASE_URL ?>/admin/test_entree" class="btn btn-primaire btn-sm">Ouvrir</a></div>
            <div class="carte"><h3>Identifiants</h3><p>Retrouver un identifiant ou réinitialiser un mot de passe.</p><a href="<?= BASE_URL ?>/admin/identifiants" class="btn btn-primaire btn-sm">Ouvrir</a></div>
            <div class="carte"><h3>Listes par dortoir et par niveau</h3><p>Consulter et exporter en Excel les listes des séminaristes.</p><a href="<?= BASE_URL ?>/admin/listes" class="btn btn-primaire btn-sm">Ouvrir</a></div>
            <?php if (estScientifique()): ?>
            <div class="carte"><h3>Matières et résultats</h3><p>Gérer les matières et publier les résultats.</p><a href="<?= BASE_URL ?>/admin/matieres" class="btn btn-primaire btn-sm">Ouvrir</a></div>
            <div class="carte"><h3>Questions du test</h3><p>Ajouter ou modifier les questions du test d'entrée.</p><a href="<?= BASE_URL ?>/admin/questions" class="btn btn-primaire btn-sm">Ouvrir</a></div>
            <div class="carte"><h3>Config Quiz (6 banques)</h3><p>Régler le tirage des questions par banque.</p><a href="<?= BASE_URL ?>/admin/config_quiz" class="btn btn-primaire btn-sm">Ouvrir</a></div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
