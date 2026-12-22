<?php
// Commission restauration : tableau de bord (nombre exact sur le camp) et listes.
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/arrivee.php';
require_once __DIR__ . '/includes/protocole.php';
exigerRole(['restauration', 'admin', 'superadmin']);
arriveePreparer($pdo);
visiteursPreparer($pdo);
protocolePreparer($pdo);

$vues = ['tableau' => 'Tableau de bord', 'commissions' => 'Commissions', 'seminaristes' => 'Séminaristes', 'visiteurs' => 'Visiteurs', 'officiels' => 'Officiels'];
$vue = array_key_exists($_GET['vue'] ?? '', $vues) ? $_GET['vue'] : 'tableau';

// ---------- Chiffres exacts ----------
$chiffres = [];
$r = $pdo->query("SELECT COUNT(*) AS total,
        SUM(arrivee_camp IS NOT NULL) AS arrives,
        SUM(arrivee_camp IS NOT NULL AND genre = 'Masculin') AS arrives_h,
        SUM(arrivee_camp IS NOT NULL AND genre = 'Féminin') AS arrives_f
    FROM seminaristes")->fetch();
$chiffres['sem_total'] = (int)$r['total'];
$chiffres['sem_arrives'] = (int)$r['arrives'];
$chiffres['sem_arrives_h'] = (int)$r['arrives_h'];
$chiffres['sem_arrives_f'] = (int)$r['arrives_f'];
$chiffres['membres'] = (int)$pdo->query("SELECT COUNT(*) FROM membres_commission")->fetchColumn();
$chiffres['officiels'] = (int)$pdo->query("SELECT COUNT(*) FROM officiels_protocole")->fetchColumn();
$chiffres['vis_presents'] = (int)$pdo->query("SELECT COUNT(*) FROM visiteurs WHERE heure_sortie IS NULL")->fetchColumn();
$chiffres['vis_total'] = (int)$pdo->query("SELECT COUNT(*) FROM visiteurs")->fetchColumn();
$chiffres['total_camp'] = $chiffres['sem_arrives'] + $chiffres['membres'] + $chiffres['officiels'] + $chiffres['vis_presents'];
$parCommission = $pdo->query("SELECT commission, COUNT(*) AS n FROM membres_commission GROUP BY commission ORDER BY commission")->fetchAll();

// ---------- Listes ----------
$listes = [];
if ($vue === 'commissions') {
    $listes = $pdo->query("SELECT nom_prenoms, commission, contact, matricule FROM membres_commission ORDER BY commission, nom_prenoms")->fetchAll();
} elseif ($vue === 'seminaristes') {
    $listes = $pdo->query("SELECT nom_prenoms, genre, age, contact, matricule, arrivee_camp FROM seminaristes ORDER BY nom_prenoms")->fetchAll();
} elseif ($vue === 'visiteurs') {
    $listes = $pdo->query("SELECT nom_prenoms, contact, motif, heure_arrivee, heure_sortie FROM visiteurs ORDER BY heure_arrivee DESC")->fetchAll();
} elseif ($vue === 'officiels') {
    $listes = $pdo->query("SELECT nom_prenoms, profession, genre, contact FROM officiels_protocole ORDER BY nom_prenoms")->fetchAll();
}

$titrePage = 'Restauration';
require_once __DIR__ . '/includes/header.php';
?>
<section class="section">
<div class="conteneur">
    <h2>Commission restauration</h2>
    <nav class="rest-onglets">
        <?php foreach ($vues as $k => $libelle): ?>
            <a href="<?= BASE_URL ?>/restauration?vue=<?= $k ?>" class="btn btn-sm <?= $vue === $k ? 'btn-primaire' : 'btn-outline' ?>"><?= e($libelle) ?></a>
        <?php endforeach; ?>
    </nav>

<?php if ($vue === 'tableau'): ?>
    <h3>Nombre exact de participants sur le camp</h3>
    <div class="rest-kpi">
        <div class="rest-carte gros"><span>Total sur le camp</span><strong><?= $chiffres['total_camp'] ?></strong></div>
        <div class="rest-carte"><span>Séminaristes arrivés</span><strong><?= $chiffres['sem_arrives'] ?></strong><small><?= $chiffres['sem_arrives_h'] ?> hommes · <?= $chiffres['sem_arrives_f'] ?> femmes</small></div>
        <div class="rest-carte"><span>Membres de commission</span><strong><?= $chiffres['membres'] ?></strong></div>
        <div class="rest-carte"><span>Officiels</span><strong><?= $chiffres['officiels'] ?></strong></div>
        <div class="rest-carte"><span>Visiteurs présents</span><strong><?= $chiffres['vis_presents'] ?></strong><small><?= $chiffres['vis_total'] ?> visiteur(s) au total</small></div>
    </div>
    <p class="rest-note">Total = séminaristes arrivés + membres de commission + officiels + visiteurs actuellement présents (sans heure de sortie). Les séminaristes inscrits mais non encore arrivés ne sont pas comptés ; ils sont à <?= $chiffres['sem_total'] ?> au total.</p>
    <h3>Membres par commission</h3>
    <div class="table-wrap"><table>
        <thead><tr><th>Commission</th><th>Membres</th></tr></thead>
        <tbody>
        <?php foreach ($parCommission as $c): ?>
            <tr><td><?= e($c['commission']) ?></td><td><?= (int)$c['n'] ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$parCommission): ?><tr><td colspan="2">Aucun membre enregistré.</td></tr><?php endif; ?>
        </tbody>
    </table></div>

<?php elseif ($vue === 'commissions'): ?>
    <h3>Membres des commissions (<?= count($listes) ?>)</h3>
    <div class="table-wrap"><table>
        <thead><tr><th>Nom et prénoms</th><th>Commission</th><th>Contact</th><th>Matricule</th></tr></thead>
        <tbody>
        <?php foreach ($listes as $l): ?>
            <tr><td><?= e($l['nom_prenoms']) ?></td><td><?= e($l['commission']) ?></td><td><?= e($l['contact']) ?></td><td><?= e($l['matricule']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$listes): ?><tr><td colspan="4">Aucun membre.</td></tr><?php endif; ?>
        </tbody>
    </table></div>

<?php elseif ($vue === 'seminaristes'): ?>
    <h3>Séminaristes (<?= count($listes) ?>)</h3>
    <div class="table-wrap"><table>
        <thead><tr><th>Nom et prénoms</th><th>Genre</th><th>Âge</th><th>Contact</th><th>Matricule</th><th>Arrivé au camp</th></tr></thead>
        <tbody>
        <?php foreach ($listes as $l): ?>
            <tr><td><?= e($l['nom_prenoms']) ?></td><td><?= e($l['genre']) ?></td><td><?= (int)$l['age'] ?></td><td><?= e($l['contact']) ?></td><td><?= e($l['matricule']) ?></td><td><?= $l['arrivee_camp'] ? 'Oui · ' . date('d/m H:i', strtotime($l['arrivee_camp'])) : 'Non' ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$listes): ?><tr><td colspan="6">Aucun séminariste.</td></tr><?php endif; ?>
        </tbody>
    </table></div>

<?php elseif ($vue === 'visiteurs'): ?>
    <h3>Visiteurs (<?= count($listes) ?>)</h3>
    <div class="table-wrap"><table>
        <thead><tr><th>Nom et prénoms</th><th>Contact</th><th>Motif</th><th>Arrivée</th><th>Sortie</th></tr></thead>
        <tbody>
        <?php foreach ($listes as $l): ?>
            <tr><td><?= e($l['nom_prenoms']) ?></td><td><?= e($l['contact']) ?></td><td><?= e($l['motif']) ?></td><td><?= date('d/m H:i', strtotime($l['heure_arrivee'])) ?></td><td><?= $l['heure_sortie'] ? date('d/m H:i', strtotime($l['heure_sortie'])) : 'Présent' ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$listes): ?><tr><td colspan="5">Aucun visiteur.</td></tr><?php endif; ?>
        </tbody>
    </table></div>

<?php elseif ($vue === 'officiels'): ?>
    <h3>Officiels (<?= count($listes) ?>)</h3>
    <div class="table-wrap"><table>
        <thead><tr><th>Nom et prénoms</th><th>Profession</th><th>Genre</th><th>Contact</th></tr></thead>
        <tbody>
        <?php foreach ($listes as $l): ?>
            <tr><td><?= e($l['nom_prenoms']) ?></td><td><?= e($l['profession']) ?></td><td><?= e($l['genre']) ?></td><td><?= e($l['contact']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$listes): ?><tr><td colspan="4">Aucun officiel.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
<?php endif; ?>
</div>
</section>
<style>
  .rest-onglets { display:flex; gap:8px; flex-wrap:wrap; margin:12px 0 20px; }
  .rest-kpi { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:14px; margin-bottom:12px; }
  .rest-carte { border:2px solid #E0701E; border-radius:14px; padding:16px; text-align:center; background:#fff; }
  .rest-carte span { display:block; color:#666; font-size:14px; }
  .rest-carte strong { display:block; font-size:44px; color:#E0701E; margin:6px 0; }
  .rest-carte small { color:#666; }
  .rest-carte.gros { background:#E0701E; color:#fff; }
  .rest-carte.gros span, .rest-carte.gros strong, .rest-carte.gros small { color:#fff; }
  .rest-note { color:#666; font-size:14px; margin-top:10px; }
</style>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
