<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['admin', 'superadmin']);
$titrePage = "Administration";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
$cartes = [
    ['Membres commission', 'Liste, badges et diplômes des membres de commission.', '/admin/commissions'],
    ['Formateurs', 'Base des formateurs inscrits (nom, prénoms, contact) pour leurs badges et diplômes, avec le lien du formulaire à partager.', '/admin/formateurs'],
    ['Vérifier un séminariste (ticket)', 'À l\'entrée du camp : saisir le numéro du ticket, voir le séminariste avec sa photo, le marquer présent et prévenir son parent ou tuteur.', '/admin/verifier_ticket'],
    ['Séminaristes', 'Liste, fiches, badges et diplômes des séminaristes.', '/admin/seminaristes'],
    ['Parents et tuteurs', 'Base des parents et tuteurs des séminaristes, avec leurs enfants et leur arrivée sur le camp (export Excel).', '/admin/parents'],
    ['Badges', 'Badges par niveau (séminaristes) et par commission, en PDF.', '/admin/badges'],
    ['Diplômes', 'Diplômes par niveau et par commission, en PDF.', '/admin/diplomes'],
    ['Identifiants', 'Retrouver un identifiant ou réinitialiser un mot de passe.', '/admin/identifiants'],
    ['Dortoirs', 'Occupation et capacité des dortoirs.', '/admin/dortoirs'],
    ['Listes dortoir/niveau', 'Listes nominatives par dortoir et par niveau (export Excel).', '/admin/listes'],
    ['Écran de scène : slam L\'Immature Sage', 'Écran animé plein écran à projeter pendant la prestation du slameur.', '/slam_immature_sage'],
    ['Écran de bienvenue (lancement)', 'Écran animé plein écran à projeter à l\'arrivée des invités : bienvenue, thème, QR de présence en direct.', '/bienvenue_lancement'],
    ['Présentation du site (lancement)', 'Diaporama interactif pour présenter le site à l\'assemblée : démonstrations en direct, QR de présence, test d\'entrée.', '/admin/presentation_site', ['Lien public (sans connexion)', '/presentation_site']],
    ['Présentation', 'Bataille de Kirina : travaux effectués, non effectués et difficultés de la commission (diaporama).', '/admin/presentation_administration', ['Modifier le contenu', '/admin/presentation_administration_edition']],
    ['Activités et compte à rebours', 'Planning des activités du camp et compte à rebours en direct (géré par la commission MIC).', '/admin/activites'],
    ['Fonctionnement du site (back-end)', 'Kirina 2 : accès par rôle, architecture, modules des commissions, JOSPIA TV et règles de sécurité (diaporama).', '/admin/presentation_backend'],
];
?>
<section class="section">
    <div class="container">
        <div class="section-titre"><span class="eyebrow">Administration</span><h2>Administration</h2></div>
        <div class="grid grid-3">
            <?php foreach ($cartes as $c): [$titre, $desc, $lien] = $c; $second = $c[3] ?? null; ?>
                <div class="carte"><h3><?= $titre ?></h3><p><?= e($desc) ?></p><a href="<?= BASE_URL . $lien ?>" class="btn btn-primaire btn-sm">Ouvrir</a><?php if ($second): ?> <a href="<?= BASE_URL . $second[1] ?>" class="btn btn-outline btn-sm"><?= e($second[0]) ?></a><?php endif; ?></div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
