<?php
// Critiques : l'auteur est identifié par son compte connecté (séminariste ou membre de commission).
// Le nom n'est pas choisi : il est pris automatiquement dans la base. Sans connexion, on passe par la page de connexion.
require_once __DIR__ . '/includes/init.php';
exigerConnexion();
critiquesPreparer($pdo);
$u = utilisateurCourant();
if (in_array($u['role'], ['seminariste', 'membre'], true)) {
    redirect('/espace/critiquer');
}
$titrePage = "Critiques";
require_once __DIR__ . '/includes/header.php';
?>
<section class="section">
    <div class="container" style="max-width:640px;">
        <div class="alert alert-erreur">Les critiques sont réservées aux séminaristes et aux membres de commission, connectés à leur espace.</div>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
