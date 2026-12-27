<?php
$pageAdmin = basename($_SERVER['PHP_SELF']);
// Pages regroupées sous le bouton « Commission scientifique »
$pagesScientifique = ['commission_scientifique.php', 'notes.php', 'bulletins_impression.php', 'classement.php', 'bulletin.php', 'test_entree.php', 'test_entree_saisie.php', 'test_sortie.php', 'conduite.php', 'matieres.php', 'questions.php', 'config_quiz.php', 'programme.php', 'seuils_niveaux.php', 'halaqat.php'];
$dansScientifique = in_array($pageAdmin, $pagesScientifique, true) || ($pageAdmin === 'listes.php' && !estAdmin());
// Pages regroupées sous le bouton « Administration »
$pagesAdministration = ['administration.php', 'formateurs.php', 'commissions.php', 'edit_membre.php', 'seminaristes.php', 'edit_seminariste.php', 'seminariste_detail.php', 'verifier_ticket.php', 'parents.php', 'identifiants.php', 'dortoirs.php', 'listes.php', 'badges_commission.php', 'badges.php', 'diplomes.php', 'apercu_documents.php', 'badges_seminaristes.php', 'download_badge.php', 'download_badge_seminariste.php', 'download_diplome.php', 'download_diplome_membre.php', 'sorties_roles.php', 'presentation_administration_edition.php'];
$dansFinance = strpos($_SERVER['PHP_SELF'], '/finance/') !== false || $pageAdmin === 'tickets.php';
$dansAdministration = in_array($pageAdmin, $pagesAdministration, true) || $dansScientifique || $dansFinance;
// Barre complète seulement sur le tableau de bord ; ailleurs un simple bouton « Retour ».
$roleMg = (utilisateurCourant()['role'] ?? '') === 'mg';
$accueilNav = $roleMg ? 'comite_manageriale.php' : (estAdmin() ? 'dashboard.php' : 'commission_scientifique.php');
$surAccueil = ($pageAdmin === $accueilNav);
if (in_array($pageAdmin, ['sorties_mg.php', 'rapports.php', 'rapport_pdf.php', 'responsables_inscriptions.php', 'presence_lancement.php'], true) && estComiteManagerial()) { $urlRetour = BASE_URL . '/admin/comite_manageriale'; }
elseif ($pageAdmin === 'sorties_roles.php') { $urlRetour = BASE_URL . '/espace/sorties_mg'; }
elseif (strpos($_SERVER['PHP_SELF'], '/protocole/') !== false) { $urlRetour = BASE_URL . '/admin/dashboard'; }
elseif ($pageAdmin === 'sorties.php') { $urlRetour = BASE_URL . '/securite/visiteurs'; }
elseif ($dansScientifique && $pageAdmin !== 'commission_scientifique.php') { $urlRetour = BASE_URL . '/admin/commission_scientifique'; }
elseif ($dansAdministration && !$dansScientifique && !$dansFinance && $pageAdmin !== 'administration.php') { $urlRetour = BASE_URL . '/admin/administration'; }
else { $urlRetour = BASE_URL . (estAdmin() ? '/admin/dashboard' : '/admin/commission_scientifique'); }
?>
<div class="container" style="margin-top:18px;">
    <?php if (!$surAccueil): ?>
        <p class="no-print" style="margin:0 0 4px;"><a href="<?= e($urlRetour) ?>" class="btn btn-outline btn-sm">&larr; Retour</a></p>
    <?php elseif ($roleMg): ?>
    <div class="carte" style="padding:12px 18px;display:flex;gap:8px;flex-wrap:wrap;">
        <a href="<?= BASE_URL ?>/admin/comite_manageriale" class="btn btn-sm btn-primaire">Comité managérial</a>
    </div>
    <?php elseif (!estAdmin() && (utilisateurCourant()['role'] ?? '') === 'restauration'): ?>
    <div class="carte" style="padding:12px 18px;display:flex;gap:8px;flex-wrap:wrap;">
        <a href="<?= BASE_URL ?>/restauration" class="btn btn-sm <?= $pageAdmin === 'restauration.php' ? 'btn-primaire' : 'btn-outline' ?>">Commission restauration</a>
    </div>
    <?php elseif (!estAdmin()): ?>
    <div class="carte" style="padding:12px 18px;display:flex;gap:8px;flex-wrap:wrap;">
        <a href="<?= BASE_URL ?>/admin/commission_scientifique" class="btn btn-sm btn-primaire">Commission scientifique</a>
        <?php if ((utilisateurCourant()['role'] ?? '') === 'scientifique'): ?>
        <a href="<?= BASE_URL ?>/admin/identifiants" class="btn btn-sm <?= $pageAdmin === 'identifiants.php' ? 'btn-primaire' : 'btn-outline' ?>">Identifiant</a>
        <?php endif; ?>
        <?php if ((utilisateurCourant()['role'] ?? '') === 'communication'): ?>
        <a href="<?= BASE_URL ?>/admin/activites" class="btn btn-sm <?= strpos($_SERVER['PHP_SELF'], '/admin/activites') !== false ? 'btn-primaire' : 'btn-outline' ?>">Activités et compte à rebours</a>
        <?php endif; ?>
    </div>
    <?php elseif (!estSuperAdmin()): ?>
    <div class="carte" style="padding:12px 18px;display:flex;gap:8px;flex-wrap:wrap;">
        <a href="<?= BASE_URL ?>/admin/administration" class="btn btn-sm btn-primaire">Administration</a>
    </div>
    <?php else: ?>
    <div class="carte" style="padding:12px 18px;display:flex;gap:8px;flex-wrap:wrap;">
        <a href="<?= BASE_URL ?>/admin/dashboard" class="btn btn-sm <?= $pageAdmin==='dashboard.php'?'btn-primaire':'btn-outline' ?>">Tableau de bord</a>
        <a href="<?= BASE_URL ?>/admin/administration" class="btn btn-sm <?= $dansAdministration ? 'btn-primaire' : 'btn-or' ?>">Administration</a>
        <a href="<?= BASE_URL ?>/finance/paiements" class="btn btn-sm <?= $dansFinance ? 'btn-primaire' : 'btn-outline' ?>">Commission finance</a>
        <a href="<?= BASE_URL ?>/sante/index" class="btn btn-sm <?= strpos($_SERVER['PHP_SELF'], '/sante/') !== false ? 'btn-primaire' : 'btn-outline' ?>">Commission santé</a>
        <a href="<?= BASE_URL ?>/tv/pilotage" class="btn btn-sm <?= strpos($_SERVER['PHP_SELF'], '/tv/') !== false ? 'btn-primaire' : 'btn-outline' ?>">JOSPIA TV</a>
        <a href="<?= BASE_URL ?>/admin/commission_scientifique" class="btn btn-sm <?= $dansScientifique ? 'btn-primaire' : 'btn-outline' ?>">Commission scientifique</a>
        <a href="<?= BASE_URL ?>/admin/identifiants" class="btn btn-sm <?= $pageAdmin === 'identifiants.php' ? 'btn-primaire' : 'btn-outline' ?>">Identifiant</a>
        <a href="<?= BASE_URL ?>/protocole/officiels" class="btn btn-sm <?= strpos($_SERVER['PHP_SELF'], '/protocole/') !== false ? 'btn-primaire' : 'btn-outline' ?>">Commission protocole</a>
        <a href="<?= BASE_URL ?>/logistique/index" class="btn btn-sm <?= strpos($_SERVER['PHP_SELF'], '/logistique/') !== false ? 'btn-primaire' : 'btn-outline' ?>">Commission logistique</a>
        <a href="<?= BASE_URL ?>/restauration" class="btn btn-sm <?= $pageAdmin === 'restauration.php' ? 'btn-primaire' : 'btn-outline' ?>">Restauration</a>
        <a href="<?= BASE_URL ?>/admin/activites" class="btn btn-sm <?= strpos($_SERVER['PHP_SELF'], '/admin/activites') !== false ? 'btn-primaire' : 'btn-outline' ?>">Activités et compte à rebours</a>
        <?php if (estSecurite()): ?>
        <a href="<?= BASE_URL ?>/securite/visiteurs" class="btn btn-sm <?= strpos($_SERVER['PHP_SELF'], '/securite/') !== false ? 'btn-primaire' : 'btn-outline' ?>">Commission sécurité</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/admin/comite_manageriale" class="btn btn-sm <?= in_array($pageAdmin, ['comite_manageriale.php','rapports.php','sorties_mg.php'], true) ? 'btn-primaire' : 'btn-or' ?>">Comité managérial</a>
        <?php if (estSuperAdmin()): ?>
            <a href="<?= BASE_URL ?>/admin/liens" class="btn btn-sm <?= $pageAdmin==='liens.php'?'btn-primaire':'btn-or' ?>">Liens</a>
            <a href="<?= BASE_URL ?>/admin/critiques" class="btn btn-sm <?= $pageAdmin==='critiques.php'?'btn-primaire':'btn-outline' ?>">Critiques</a>
            <a href="<?= BASE_URL ?>/admin/users" class="btn btn-sm <?= $pageAdmin==='users.php'?'btn-primaire':'btn-outline' ?>">Comptes admin</a>
            <a href="<?= BASE_URL ?>/admin/activite" class="btn btn-sm <?= $pageAdmin==='activite.php'?'btn-primaire':'btn-outline' ?>">Activité journalière</a>
            <a href="<?= BASE_URL ?>/admin/parametres" class="btn btn-sm <?= $pageAdmin==='parametres.php'?'btn-primaire':'btn-outline' ?>">Paramètres du site</a>
            <a href="<?= BASE_URL ?>/admin/detourer_photos" class="btn btn-sm <?= $pageAdmin==='detourer_photos.php'?'btn-primaire':'btn-outline' ?>">Détourer les photos</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
