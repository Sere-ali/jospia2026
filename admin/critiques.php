<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['superadmin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer_critique'])) {
    $pdo->prepare("DELETE FROM critiques WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
    $_SESSION['flash_succes'] = "Critique supprimée.";
    redirect('/admin/critiques');
}

$filtreCommission = $_GET['commission'] ?? '';
$principal = estSuperAdminPrincipal();
critiquesPreparer($pdo);
// Seul le super administrateur principal reçoit le nom de l'auteur ; les autres ne le reçoivent jamais.
$sql = $principal
    ? "SELECT c.*, COALESCE(s.nom_prenoms, m.nom_prenoms) AS auteur, IF(c.membre_id IS NULL, 'Séminariste', 'Membre de commission') AS statut_auteur FROM critiques c LEFT JOIN seminaristes s ON s.id = c.seminariste_id LEFT JOIN membres_commission m ON m.id = c.membre_id WHERE 1=1"
    : "SELECT c.id, c.commission, c.contenu, c.created_at FROM critiques c WHERE 1=1";
$params = [];
if ($filtreCommission !== '') {
    $sql .= " AND c.commission = ?";
    $params[] = $filtreCommission;
}
$sql .= " ORDER BY c.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$critiques = $stmt->fetchAll();

$titrePage = "Critiques des séminaristes";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/admin_nav.php';
?>
<section class="section">
    <div class="container">
        <div class="section-titre" style="text-align:left;">
            <h2>Critiques envoyées par les séminaristes (<?= count($critiques) ?>)</h2>
            <p style="color:var(--texte-doux);">Vue d'ensemble pour le comité d'organisation. Le nom de l'auteur n'est visible que par le super administrateur principal. « Non enregistré » signifie que la critique n'a pas gardé de lien vers un séminariste.</p>
        </div>

        <form method="get" class="carte" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;margin-bottom:20px;">
            <div class="form-group" style="min-width:220px;margin:0;">
                <label>Filtrer par commission</label>
                <select name="commission" onchange="this.form.submit()">
                    <option value="">Toutes les commissions</option>
                    <?php foreach (listeCommissions() as $c): ?>
                        <option value="<?= e($c) ?>" <?= $filtreCommission === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Commission</th><?php if ($principal): ?><th>Auteur</th><?php endif; ?><th>Message</th></tr></thead>
                <tbody>
                <?php foreach ($critiques as $c): ?>
                    <tr>
                        <td style="white-space:nowrap;"><?= date('d/m/Y à H:i', strtotime($c['created_at'])) ?></td>
                        <td><span class="pill pill-vert"><?= e($c['commission']) ?></span></td>
                        <?php if ($principal): ?><td><?= !empty($c['auteur']) ? e($c['auteur']) . '<br><small style="color:var(--texte-doux);">' . e($c['statut_auteur'] ?? '') . '</small>' : '<em style="color:var(--texte-doux);" title="Envoyée sans connexion ou avant l\'enregistrement de l\'auteur">Non enregistré</em>' ?></td><?php endif; ?>
                        <td><?= nl2br(e($c['contenu'])) ?>
                            <form method="post" action="/admin/critiques" onsubmit="return confirm('Supprimer cette critique ?');" style="margin-top:8px;">
                                <input type="hidden" name="supprimer_critique" value="1">
                                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                <button class="btn btn-sm btn-outline" style="color:#a12a1f;border-color:#a12a1f;">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$critiques): ?><tr><td colspan="<?= $principal ? 4 : 3 ?>">Aucune critique pour le moment.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
