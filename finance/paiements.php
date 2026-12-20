<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['finance', 'admin', 'superadmin']);

$titrePage = "Gestion des paiements";

// Traitement de la validation / rejet
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['paiement_id'], $_POST['action'])) {
    $paiement_id = (int)$_POST['paiement_id'];
    $action = $_POST['action'];
    $admin_id = $_SESSION['compte_id'];

    if ($action === 'valider') {
        validerPaiement($pdo, $paiement_id, (int)$admin_id);
        $_SESSION['flash_succes'] = "Paiement en espèces enregistré et validé. Le reçu avec QR code est disponible sur l'espace du séminariste.";
    } elseif ($action === 'supprimer') {
        if (estSuperAdmin()) {
            $pdo->prepare("DELETE FROM paiements WHERE id = ?")->execute([$paiement_id]);
            $_SESSION['flash_succes'] = "Paiement supprimé de la liste.";
        } else {
            $_SESSION['flash_succes'] = "Seul le super administrateur peut supprimer un paiement.";
        }
    } elseif ($action === 'rejeter') {
        $motif = trim($_POST['motif_rejet'] ?? '');
        $stmt = $pdo->prepare("UPDATE paiements SET statut = 'rejeté', motif_rejet = ?, admin_validateur_id = ? WHERE id = ?");
        $stmt->execute([$motif, $admin_id, $paiement_id]);
        $_SESSION['flash_succes'] = "Paiement rejeté.";
    }
    
    redirect('/finance/paiements');
}

// Récupérer la liste des paiements avec infos du séminariste
ticketsInscriptionPreparer($pdo);
$query = "SELECT p.*, s.nom_prenoms, s.matricule, s.ticket_code, s.contact, s.anyama, s.section, c.nom_affiche as admin_nom
          FROM paiements p
          JOIN seminaristes s ON p.seminariste_id = s.id
          LEFT JOIN comptes c ON p.admin_validateur_id = c.id
          ORDER BY (p.statut = 'en attente') DESC, p.created_at DESC";
$tous = $pdo->query($query)->fetchAll();
// Liste principale : paiements avec ID de transaction (ou déjà traités).
// Sans ID = paiement non effectué / échoué (solde insuffisant...) : jamais validable.
$paiements = [];
$sansId = [];
foreach ($tous as $p) {
    $paiements[] = $p;
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/finance_nav.php';
?>

<section class="section">
    <div class="container">
        <div class="section-titre">
            <h2>Commission Finance - Paiements en espèces</h2>
            <p>Quand un séminariste vous remet ses frais en espèces, cliquez sur « Paiement en espèces reçu » pour valider. La validation génère le reçu avec QR code du séminariste.</p>
            <p><a href="<?= BASE_URL ?>/finance/scanner" class="btn btn-primaire">Scanner un reçu</a></p>
        </div>

        <?php
        // Recherche d'un ticket : qui l'a utilisé pour s'inscrire ?
        $ticketSaisi = trim($_GET['ticket'] ?? '');
        if ($ticketSaisi !== '') {
            ticketsInscriptionPreparer($pdo);
            $ticketCode = ticketNormaliser($ticketSaisi);
            $stT = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE code = ?");
            $stT->execute([$ticketCode]);
            $ticketExiste = (int)$stT->fetchColumn() > 0;
            $ticketSem = null;
            if ($ticketExiste) {
                $stS = $pdo->prepare("SELECT id, matricule, nom_prenoms, genre, age, dortoir, created_at FROM seminaristes WHERE ticket_code = ? LIMIT 1");
                $stS->execute([$ticketCode]);
                $ticketSem = $stS->fetch() ?: null;
            }
        }
        ?>
        <div class="carte" style="margin-bottom:24px;">
            <h3 style="margin-top:0;">Rechercher un ticket</h3>
            <form method="get" action="<?= BASE_URL ?>/finance/paiements" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <input type="text" name="ticket" maxlength="20" value="<?= e($ticketSaisi) ?>" placeholder="ex. NS071" aria-label="Numéro de ticket" style="max-width:220px;">
                <button type="submit" class="btn btn-primaire">Vérifier le ticket</button>
            </form>
            <?php if ($ticketSaisi !== ''): ?>
                <?php if (!$ticketExiste): ?>
                    <p style="margin-top:12px;">Le ticket <strong><?= e($ticketCode) ?></strong> n'existe pas dans la série générée.</p>
                <?php elseif (!$ticketSem): ?>
                    <p style="margin-top:12px;">Le ticket <strong><?= e($ticketCode) ?></strong> est valide mais n'a pas encore été utilisé pour une inscription.</p>
                <?php else: ?>
                    <p style="margin-top:12px;">Le ticket <strong><?= e($ticketCode) ?></strong> a été utilisé par :</p>
                    <table>
                        <thead><tr><th>Séminariste</th><th>Matricule</th><th>Genre</th><th>Âge</th><th>Dortoir</th><th>Inscription</th></tr></thead>
                        <tbody><tr>
                            <td><strong><?= e($ticketSem['nom_prenoms']) ?></strong></td>
                            <td><?= e($ticketSem['matricule'] ?? '') ?></td>
                            <td><?= e($ticketSem['genre']) ?></td>
                            <td><?= (int)$ticketSem['age'] ?></td>
                            <td><?= e($ticketSem['dortoir'] ?? '') ?></td>
                            <td><?= e(date('d/m/Y H:i', strtotime($ticketSem['created_at']))) ?></td>
                        </tr></tbody>
                    </table>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php
        $stats = ['total' => count($paiements), 'valides' => 0, 'payes' => 0, 'en_attente' => 0, 'rejetes' => 0];
        foreach ($paiements as $p) {
            if ($p['statut'] === 'validé') $stats['valides']++;
            elseif ($p['statut'] === 'en attente') { if (!empty($p['paye_declare'])) $stats['payes']++; else $stats['en_attente']++; }
            elseif ($p['statut'] === 'rejeté') $stats['rejetes']++;
        }
        $montantTotal = $stats['valides'] * FRAIS_PARTICIPATION;
        ?>

        <?php if (!empty($_SESSION['flash_erreur'])): ?>
            <div class="alert alert-erreur"><?= e($_SESSION['flash_erreur']) ?></div>
            <?php unset($_SESSION['flash_erreur']); ?>
        <?php endif; ?>
        <?php if (!empty($_SESSION['flash_succes'])): ?>
            <div class="alert alert-succes"><?= e($_SESSION['flash_succes']) ?></div>
            <?php unset($_SESSION['flash_succes']); ?>
        <?php endif; ?>

        <div data-live="paiements">
        <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); margin-bottom: 30px;">
            <?php if ($voirMontantsNav): ?>
            <div class="carte text-center" style="border-left: 4px solid #1cc6f4;">
                <div style="font-size: 2rem; font-weight: bold; color: #1cc6f4;"><?= number_format($montantTotal, 0, ',', ' ') ?> FCFA</div>
                <div style="color: var(--texte-doux); font-size: 0.9rem;">Total Encaissé (Validé)</div>
            </div>
            <?php endif; ?>
            <div class="carte text-center" style="border-left: 4px solid var(--couleur-succes);">
                <div style="font-size: 2rem; font-weight: bold; color: var(--couleur-succes);"><?= $stats['valides'] ?></div>
                <div style="color: var(--texte-doux); font-size: 0.9rem;">Paiements Validés</div>
            </div>
            <div class="carte text-center" style="border-left: 4px solid #1cc6f4;">
                <div style="font-size: 2rem; font-weight: bold; color: #1cc6f4;"><?= $stats['payes'] ?></div>
                <div style="color: var(--texte-doux); font-size: 0.9rem;">Payés (à valider)</div>
            </div>
            <div class="carte text-center" style="border-left: 4px solid #f39c12;">
                <div style="font-size: 2rem; font-weight: bold; color: #f39c12;"><?= $stats['en_attente'] ?></div>
                <div style="color: var(--texte-doux); font-size: 0.9rem;">En attente de paiement</div>
            </div>
            <div class="carte text-center" style="border-left: 4px solid var(--couleur-erreur);">
                <div style="font-size: 2rem; font-weight: bold; color: var(--couleur-erreur);"><?= $stats['rejetes'] ?></div>
                <div style="color: var(--texte-doux); font-size: 0.9rem;">Rejetés</div>
            </div>
        </div>

        <div class="carte" style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Séminariste (Matricule)</th>
                        <th>Contact</th>
                        <th>N° du payeur (contact)</th>
                        <th>Référence</th>
                        <th>Statut</th>
                        <th>Action / Info</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($paiements as $p): ?>
                    <tr>
                        <td style="font-size:0.9rem;"><?= date('d/m/Y H:i', strtotime($p['created_at'])) ?></td>
                        <td>
                            <strong><?= e($p['nom_prenoms']) ?></strong><br>
                            <small class="tag"><?= e($p['matricule']) ?></small><?php if (!empty($p['ticket_code'])): ?> <small class="tag">Ticket <?= e($p['ticket_code']) ?></small><?php endif; ?>
                        </td>
                        <td><?= e($p['contact']) ?></td>
                        <td style="font-family: monospace; font-size: 1.15em;"><strong><?= e($p['numero_wave'] ?: '-') ?></strong></td>
                        <td style="font-family: monospace;"><strong><?= e($p['reference_transaction'] ?: '-') ?></strong></td>
                        <td>
                            <?php if ($p['statut'] === 'en attente'): ?>
                                <span class="tag tag-vert" style="background:#ffc107;color:#000;">En attente de paiement</span>
                            <?php elseif ($p['statut'] === 'validé'): ?>
                                <span class="tag tag-vert">Validé</span>
                            <?php else: ?>
                                <span class="tag tag-rouge" style="background:#dc3545;">Rejeté</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($p['statut'] === 'en attente'): ?>
                                <div style="display: flex; gap: 5px;">
                                    <form method="post" onsubmit="return confirm('Confirmer que les <?= number_format(FRAIS_PARTICIPATION, 0, ",", " ") ?> FCFA ont bien été reçus en espèces ?');">
                                        <input type="hidden" name="paiement_id" value="<?= $p['id'] ?>">
                                        <input type="hidden" name="action" value="valider">
                                        <button type="submit" class="btn btn-primaire btn-sm">Paiement en espèces reçu</button>
                                    </form>

                                    
                                    <form method="post" onsubmit="var m = prompt('Motif du rejet :'); if(m !== null) { this.motif_rejet.value = m; return true; } return false;">
                                        <input type="hidden" name="paiement_id" value="<?= $p['id'] ?>">
                                        <input type="hidden" name="action" value="rejeter">
                                        <input type="hidden" name="motif_rejet" value="">
                                        <button type="submit" class="btn btn-sm" style="background-color: #dc3545; color: white;">Rejeter</button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <small style="color:var(--texte-doux)">
                                    <?= ucfirst($p['statut']) ?> par <?= e($p['admin_nom'] ?? 'Admin') ?><br>
                                    <?= $p['motif_rejet'] ? 'Motif: ' . e($p['motif_rejet']) : '' ?>
                                </small>
                            <?php endif; ?>
                            <?php if (estSuperAdmin()): ?>
                                <form method="post" style="margin-top:6px;" onsubmit="return confirm('Supprimer définitivement ce paiement de <?= e(addslashes($p['nom_prenoms'])) ?> ?<?= $p['statut'] === 'validé' ? ' Son reçu disparaîtra et il devra payer de nouveau pour accéder à son espace.' : '' ?>');">
                                    <input type="hidden" name="paiement_id" value="<?= (int)$p['id'] ?>">
                                    <input type="hidden" name="action" value="supprimer">
                                    <button type="submit" class="btn btn-sm btn-danger">Supprimer</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$paiements): ?>
                    <tr><td colspan="6" class="text-center">Aucun paiement trouvé.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        </div>

    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
