<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['finance', 'admin', 'superadmin']);
require_once __DIR__ . '/../includes/finance_compta.php';
if (!peutVoirMontants($pdo)) { refuserMontants(); }
date_default_timezone_set('Africa/Abidjan');
financeComptaPreparer($pdo);
financeDonsPreparer($pdo);

$titrePage = "Trésorerie du séminaire";
$vuesValides = ['accueil', 'recettes', 'depenses', 'budgets', 'dons', 'journal'];
$vue = in_array($_GET['vue'] ?? '', $vuesValides, true) ? $_GET['vue'] : 'accueil';

// ---------- Actions (annuler / rétablir / budgets) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ---------- Dons en nature ----------
    if (str_starts_with($action, 'don_')) {
        $auteurDon = utilisateurCourant();
        $auteurDon = $auteurDon['nom_affiche'] ?: ($auteurDon['identifiant'] ?? '');
        if ($action === 'don_ajouter') {
            $dateDon = trim($_POST['date_don'] ?? '');
            $designation = trim($_POST['designation'] ?? '');
            $nombre = trim($_POST['nombre'] ?? '');
            $donateur = trim($_POST['donateur'] ?? '');
            $kg = str_replace(',', '.', trim($_POST['quantite_kg'] ?? '0'));
            $dateOk = (bool)DateTime::createFromFormat('Y-m-d', $dateDon);
            if (!$dateOk) $erreur = "Date du don invalide.";
            elseif ($designation === '' || mb_strlen($designation) > 190) $erreur = "Indiquez la désignation (riz, huile, savon…).";
            elseif ($donateur === '' || mb_strlen($donateur) > 190) $erreur = "Indiquez le donateur.";
            elseif (!ctype_digit($nombre)) $erreur = "Le nombre doit être un entier positif.";
            elseif (!is_numeric($kg) || (float)$kg < 0) $erreur = "La quantité en kg doit être un nombre positif.";
            else {
                $pdo->prepare("INSERT INTO fin_dons_nature (date_don, designation, nombre, donateur, quantite_kg, saisi_par) VALUES (?,?,?,?,?,?)")
                    ->execute([$dateDon, $designation, (int)$nombre, $donateur, round((float)$kg, 2), $auteurDon]);
                $_SESSION['flash_succes'] = "Don en nature enregistré.";
                redirect('/finance/tresorerie?vue=dons');
            }
            $_SESSION['flash_erreur'] = $erreur;
            redirect('/finance/tresorerie?vue=dons');
        }
        if ($action === 'don_supprimer') {
            if (!estSuperAdmin()) {
                $_SESSION['flash_erreur'] = "Seul le super administrateur peut supprimer un don.";
            } else {
                $pdo->prepare("DELETE FROM fin_dons_nature WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
                $_SESSION['flash_succes'] = "Don supprimé.";
            }
            redirect('/finance/tresorerie?vue=dons');
        }
    }

    $typeOp = ($_POST['type'] ?? '') === 'depense' ? 'depense' : 'recette';
    $table = $typeOp === 'depense' ? 'fin_depenses' : 'fin_recettes';
    $id = (int)($_POST['id'] ?? 0);

    if (($action === 'annuler' || $action === 'retablir') && !estSuperAdmin()) {
        $_SESSION['flash_erreur'] = "Seul le super administrateur peut annuler ou rétablir une opération.";
        redirect('/finance/tresorerie?vue=' . ($typeOp === 'depense' ? 'depenses' : 'recettes'));
    }
    if ($action === 'annuler' || $action === 'retablir') {
        $op = $pdo->prepare("SELECT * FROM $table WHERE id = ?");
        $op->execute([$id]);
        $ligne = $op->fetch();
        if (!$ligne) {
            $_SESSION['flash_erreur'] = "Opération introuvable.";
        } elseif ($action === 'annuler') {
            $motif = trim((string)($_POST['motif'] ?? ''));
            if (mb_strlen($motif) < 3) {
                $_SESSION['flash_erreur'] = "Indiquez un motif d'annulation (3 caractères minimum). L'opération reste visible dans le journal.";
            } else {
                $pdo->prepare("UPDATE $table SET statut='annule', motif_annulation=?, annule_nom=?, annule_at=NOW() WHERE id=?")
                    ->execute([mb_substr($motif, 0, 255), finCompteNom(), $id]);
                $libelleOp = $typeOp === 'depense' ? $ligne['designation'] : $ligne['libelle'];
                finJournal($pdo, 'annulation', $typeOp, $id, 'Annulée : ' . $libelleOp . ' (' . finFormatFcfa($ligne['montant']) . ') — motif : ' . $motif);
                $_SESSION['flash_succes'] = "Opération annulée. Elle reste visible (barrée) et compte dans le journal.";
            }
        } else {
            $pdo->prepare("UPDATE $table SET statut='valide', motif_annulation=NULL, modifie_nom=?, modifie_at=NOW() WHERE id=?")
                ->execute([finCompteNom(), $id]);
            finJournal($pdo, 'retablissement', $typeOp, $id, 'Rétablie');
            $_SESSION['flash_succes'] = "Opération rétablie.";
        }
        redirect('/finance/tresorerie?vue=' . ($typeOp === 'depense' ? 'depenses' : 'recettes'));
    }

    if ($action === 'budgets') {
        $budgets = $_POST['budget'] ?? [];
        $responsables = $_POST['responsable'] ?? [];
        $maj = $pdo->prepare("UPDATE fin_budgets SET budget = ?, responsable = ?, modifie_nom = ?, modifie_at = NOW() WHERE commission = ?");
        $modifies = 0;
        foreach (FIN_COMMISSIONS as $c) {
            if (!array_key_exists($c, (array)$budgets)) continue;
            $montant = trim((string)$budgets[$c]) === '' ? 0 : finMontant($budgets[$c]);
            if ($montant === null) { $_SESSION['flash_erreur'] = "Budget invalide pour la commission $c."; redirect('/finance/tresorerie?vue=budgets'); }
            $resp = mb_substr(trim((string)($responsables[$c] ?? '')), 0, 150);
            $maj->execute([$montant, $resp, finCompteNom(), $c]);
            $modifies++;
        }
        finJournal($pdo, 'budgets', 'budget', null, "Budgets mis à jour ($modifies commissions)");
        $_SESSION['flash_succes'] = "Budgets enregistrés.";
        redirect('/finance/tresorerie?vue=budgets');
    }
    redirect('/finance/tresorerie?vue=' . $vue);
}

// ---------- Données ----------
$t = finTotaux($pdo);
$recettes = $pdo->query("SELECT * FROM fin_recettes ORDER BY date_operation DESC, id DESC")->fetchAll();
$depenses = $pdo->query("SELECT * FROM fin_depenses ORDER BY date_operation DESC, id DESC")->fetchAll();
$journal = $vue === 'journal' ? $pdo->query("SELECT * FROM fin_journal ORDER BY id DESC LIMIT 400")->fetchAll() : [];
$derniere = $pdo->query("SELECT MAX(d) FROM (SELECT MAX(modifie_at) d FROM fin_depenses UNION ALL SELECT MAX(created_at) FROM fin_recettes UNION ALL SELECT MAX(created_at) FROM fin_depenses) x")->fetchColumn();

// ---------- Export de la vue courante : Excel (CSV) ou PDF (page d'impression) ----------
$export = $_GET['export'] ?? '';
if ($export === 'csv' || $export === 'pdf') {
    $cel = fn($v) => $v === null ? '' : (string)$v;
    $dateFr = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '';
    $statutFr = fn($r) => ($r['statut'] ?? '') === 'annule' ? 'Annulée' : 'Valide';
    $entete = []; $lignes = []; $titreExport = ['accueil' => 'Vue d\'ensemble', 'recettes' => 'Recettes', 'depenses' => 'Dépenses', 'budgets' => 'Budgets par commission', 'dons' => 'Dons en nature', 'journal' => 'Journal de traçabilité'][$vue] ?? 'Trésorerie';
    if ($vue === 'accueil') {
        $entete = ['Indicateur', 'Valeur'];
        $lignes = [
            ['Total des recettes (FCFA)', $t['recettes']], ['Nombre de recettes', $t['nb_recettes']],
            ['Total des dépenses (FCFA)', $t['depenses']], ['Nombre de dépenses', $t['nb_depenses']],
            ['Solde (FCFA)', $t['solde']], ['Total des budgets (FCFA)', $t['budget_total']],
        ];
    } elseif ($vue === 'recettes') {
        $entete = ['N°', 'Date', 'Source', 'Donateur / libellé', 'N° reçu', 'Mode', 'Montant (FCFA)', 'Observations', 'Statut', 'Motif annulation', 'Saisi par', 'Date de saisie', 'Modifiée par', 'Annulée par', 'Date annulation'];
        foreach ($recettes as $r) $lignes[] = [$r['id'], $dateFr($r['date_operation']), $r['source'], $r['libelle'], $r['numero_piece'], $r['mode'], $r['montant'], $r['observations'], $statutFr($r), $cel($r['motif_annulation']), $r['saisi_nom'], $r['created_at'], $cel($r['modifie_nom']), $cel($r['annule_nom']), $cel($r['annule_at'])];
    } elseif ($vue === 'depenses') {
        $entete = ['N°', 'Date', 'Commission', 'Désignation', 'Bénéficiaire / fournisseur', 'N° pièce', 'Mode', 'Montant (FCFA)', 'Observations', 'Statut', 'Motif annulation', 'Saisi par', 'Date de saisie', 'Modifiée par', 'Annulée par', 'Date annulation'];
        foreach ($depenses as $r) $lignes[] = [$r['id'], $dateFr($r['date_operation']), $r['commission'], $r['designation'], $r['beneficiaire'], $r['numero_piece'], $r['mode'], $r['montant'], $r['observations'], $statutFr($r), $cel($r['motif_annulation']), $r['saisi_nom'], $r['created_at'], $cel($r['modifie_nom']), $cel($r['annule_nom']), $cel($r['annule_at'])];
    } elseif ($vue === 'budgets') {
        $entete = ['Commission', 'Budget (FCFA)', 'Dépensé (FCFA)', 'Reste (FCFA)', 'Responsable'];
        $bud = $pdo->query("SELECT * FROM fin_budgets")->fetchAll(PDO::FETCH_UNIQUE);
        foreach (FIN_COMMISSIONS as $c) {
            $d = $t['par_commission'][$c];
            $lignes[] = [$c, $d['budget'], $d['depense'], $d['budget'] - $d['depense'], $bud[$c]['responsable'] ?? ''];
        }
    } elseif ($vue === 'dons') {
        $entete = ['N°', 'Date', 'Désignation', 'Nombre', 'Donateur', 'Quantité (kg)', 'Saisi par'];
        foreach ($pdo->query("SELECT * FROM fin_dons_nature ORDER BY date_don, id")->fetchAll() as $r) $lignes[] = [$r['id'], $dateFr($r['date_don']), $r['designation'], $r['nombre'], $r['donateur'], $r['quantite_kg'], $r['saisi_par']];
    } elseif ($vue === 'journal') {
        $entete = ['Date et heure', 'Compte', 'Action', 'Type', 'N°', 'Détail'];
        foreach ($pdo->query("SELECT * FROM fin_journal ORDER BY id DESC")->fetchAll() as $j) $lignes[] = [$j['quand'], $j['compte_nom'], $j['action'], $j['type_operation'], $cel($j['operation_id']), $j['resume']];
    }
    $nomBase = 'JOSPIA_Tresorerie_' . $vue . '_' . date('Ymd_Hi');

    if ($export === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $nomBase . '.csv"');
        $sortie = fopen('php://output', 'w');
        fwrite($sortie, "\xEF\xBB\xBF");
        fputcsv($sortie, $entete, ';');
        foreach ($lignes as $l) fputcsv($sortie, $l, ';');
        fclose($sortie);
        exit;
    }

    // PDF : page d'impression propre, enregistrable en PDF par le navigateur (Imprimer > Enregistrer au format PDF)
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>' . e($nomBase) . '</title><style>'
        . 'body{font-family:Arial,sans-serif;font-size:11px;margin:18px;color:#111}'
        . 'h1{font-size:16px;margin:0 0 4px}p{margin:0 0 10px;color:#555}'
        . 'table{border-collapse:collapse;width:100%}th,td{border:1px solid #999;padding:4px 5px;text-align:left;vertical-align:top}'
        . 'th{background:#1E6B3A;color:#fff}tr:nth-child(even) td{background:#f6f6f6}'
        . '@page{size:A4 landscape;margin:12mm}</style></head><body onload="window.print()">'
        . '<h1>JOSPIA 2026 · Trésorerie : ' . e($titreExport) . '</h1><p>Édité le ' . date('d/m/Y à H:i') . '</p><table><thead><tr>';
    foreach ($entete as $h) echo '<th>' . e($h) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($lignes as $l) { echo '<tr>'; foreach ($l as $v) echo '<td>' . e((string)$v) . '</td>'; echo '</tr>'; }
    echo '</tbody></table></body></html>';
    exit;
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/finance_nav.php';

$vuesLibelles = [
    'accueil' => 'Vue d\'ensemble', 'recettes' => 'Recettes', 'depenses' => 'Dépenses',
    'budgets' => 'Budgets par commission', 'dons' => 'Dons en nature', 'journal' => 'Journal de traçabilité',
];
$pourcent = fn($part, $tout) => $tout > 0 ? min(100, round($part / $tout * 100)) : 0;
?>

<section class="section fin">
<div class="container">

    <div class="fin-entete">
        <div>
            <span class="eyebrow">Commission Finance</span>
            <h2>Trésorerie du séminaire</h2>
            <p class="fin-sous">Saisie quotidienne des recettes et des dépenses, du début à la fin du séminaire. Chaque opération garde son auteur et son historique.</p>
        </div>
        <div class="fin-actions">
            <a class="btn btn-primaire" href="<?= BASE_URL ?>/finance/saisie?type=recette">+ Nouvelle recette</a>
            <a class="btn btn-or" href="<?= BASE_URL ?>/finance/saisie?type=depense">+ Nouvelle dépense</a>
            <a class="btn btn-outline" href="<?= BASE_URL ?>/finance/rapport">Rapport financier</a>
        </div>
    </div>

    <?php if (!empty($_SESSION['flash_succes'])): ?>
        <div class="alert alert-succes fin-alerte"><?= e($_SESSION['flash_succes']) ?></div>
        <?php unset($_SESSION['flash_succes']); ?>
    <?php endif; ?>
    <?php if (!empty($_SESSION['flash_erreur'])): ?>
        <div class="alert alert-erreur fin-alerte"><?= e($_SESSION['flash_erreur']) ?></div>
        <?php unset($_SESSION['flash_erreur']); ?>
    <?php endif; ?>

    <nav class="fin-onglets" aria-label="Sections de la trésorerie">
        <?php foreach ($vuesLibelles as $cle => $libelle): ?>
            <a href="<?= BASE_URL ?>/finance/tresorerie?vue=<?= $cle ?>" class="fin-onglet <?= $vue === $cle ? 'actif' : '' ?>"><?= e($libelle) ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="fin-export no-print" style="display:flex;gap:8px;justify-content:flex-end;margin:10px 0;">
        <a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>/finance/tresorerie?vue=<?= $vue ?>&export=pdf" target="_blank">Télécharger en PDF</a>
        <a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>/finance/tresorerie?vue=<?= $vue ?>&export=csv">Télécharger en Excel</a>
    </div>

    <?php if ($vue === 'accueil'): ?>
        <div class="fin-kpi-grille">
            <div class="fin-kpi vert">
                <span class="fin-kpi-label">Total des recettes</span>
                <span class="fin-kpi-valeur"><?= finFormatFcfa($t['recettes']) ?></span>
                <span class="fin-kpi-sous"><?= (int)$t['nb_recettes'] ?> encaissement(s)</span>
            </div>
            <div class="fin-kpi or">
                <span class="fin-kpi-label">Total des dépenses</span>
                <span class="fin-kpi-valeur"><?= finFormatFcfa($t['depenses']) ?></span>
                <span class="fin-kpi-sous"><?= (int)$t['nb_depenses'] ?> décaissement(s)</span>
            </div>
            <div class="fin-kpi <?= $t['solde'] >= 0 ? 'vert' : 'rouge' ?>">
                <span class="fin-kpi-label">Solde (recettes − dépenses)</span>
                <span class="fin-kpi-valeur"><?= finFormatFcfa($t['solde']) ?></span>
                <span class="fin-kpi-sous"><?= $t['solde'] >= 0 ? 'Excédent' : 'Déficit' ?></span>
            </div>
            <div class="fin-kpi gris">
                <span class="fin-kpi-label">Budget consommé</span>
                <span class="fin-kpi-valeur"><?= $t['taux_budget'] === null ? 'n/d' : round($t['taux_budget'] * 100) . ' %' ?></span>
                <span class="fin-kpi-sous">sur <?= finFormatFcfa($t['budget_total']) ?> de budgets</span>
            </div>
        </div>

        <div class="fin-deux">
            <div class="carte">
                <h3 class="fin-titre-carte">Dépenses par commission</h3>
                <?php foreach (FIN_COMMISSIONS as $c): $d = $t['par_commission'][$c]; $p = $pourcent($d['depense'], $d['budget']); ?>
                    <div class="fin-barre-ligne">
                        <div class="fin-barre-tete">
                            <a href="<?= BASE_URL ?>/finance/tresorerie?vue=depenses&commission=<?= urlencode($c) ?>"><strong><?= e($c) ?></strong></a>
                            <span><?= finFormatFcfa($d['depense']) ?> / <?= finFormatFcfa($d['budget']) ?></span>
                        </div>
                        <div class="fin-barre"><span class="<?= $d['budget'] > 0 && $d['depense'] > $d['budget'] ? 'depasse' : '' ?>" style="width: <?= $p ?>%"></span></div>
                    </div>
                <?php endforeach; ?>
                <p class="fin-note">Une commission sans budget renseigné apparaît à 0 % : renseignez-le dans l'onglet « Budgets ».</p>
            </div>

            <div class="carte">
                <h3 class="fin-titre-carte">Recettes par source</h3>
                <?php foreach (FIN_SOURCES_RECETTES as $s): $m = $t['par_source'][$s] ?? 0; $p = $pourcent($m, $t['recettes']); ?>
                    <div class="fin-barre-ligne">
                        <div class="fin-barre-tete"><span><?= e($s) ?></span><span><?= finFormatFcfa($m) ?></span></div>
                        <div class="fin-barre"><span style="width: <?= $p ?>%"></span></div>
                    </div>
                <?php endforeach; ?>
                <h3 class="fin-titre-carte" style="margin-top:22px;">Trésorerie par mode de paiement</h3>
                <table class="fin-table-simple" data-no-export>
                    <thead><tr><th>Mode</th><th class="droite">Encaissé</th><th class="droite">Décaissé</th><th class="droite">Solde</th></tr></thead>
                    <tbody>
                    <?php foreach (FIN_MODES as $m): $en = $t['par_mode_rec'][$m] ?? 0; $dec = $t['par_mode_dep'][$m] ?? 0; ?>
                        <tr><td><?= e($m) ?></td><td class="droite"><?= finFormatFcfa($en) ?></td><td class="droite"><?= finFormatFcfa($dec) ?></td><td class="droite"><strong><?= finFormatFcfa($en - $dec) ?></strong></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="carte" style="margin-top:22px;">
            <div class="fin-barre-outils">
                <h3 class="fin-titre-carte" style="margin:0;">Dernières opérations</h3>
                <span class="fin-note" style="margin:0;"><?= $derniere ? 'Dernière saisie : ' . date('d/m/Y H:i', strtotime($derniere)) : 'Aucune saisie pour le moment' ?></span>
            </div>
            <?php
            $recentes = array_merge(
                array_map(fn($r) => $r + ['_type' => 'recette'], array_slice($recettes, 0, 8)),
                array_map(fn($r) => $r + ['_type' => 'depense'], array_slice($depenses, 0, 8))
            );
            usort($recentes, fn($a, $b) => strcmp($b['date_operation'] . $b['id'], $a['date_operation'] . $a['id']));
            $recentes = array_slice($recentes, 0, 10);
            ?>
            <div class="fin-table-wrap">
            <table data-no-export>
                <thead><tr><th>Date</th><th>Type</th><th>Libellé</th><th>Mode</th><th class="droite">Montant</th><th>Saisi par</th></tr></thead>
                <tbody>
                <?php foreach ($recentes as $r): $estRec = $r['_type'] === 'recette'; ?>
                    <tr class="<?= $r['statut'] === 'annule' ? 'annulee' : '' ?>">
                        <td><?= date('d/m/Y', strtotime($r['date_operation'])) ?></td>
                        <td><span class="fin-pastille <?= $estRec ? 'vert' : 'or' ?>"><?= $estRec ? 'Recette' : 'Dépense' ?></span></td>
                        <td><?= e($estRec ? $r['libelle'] : $r['designation']) ?><?= $estRec ? '' : '<br><small class="fin-note">' . e($r['commission']) . '</small>' ?></td>
                        <td><?= e($r['mode']) ?></td>
                        <td class="droite"><strong><?= finFormatFcfa($r['montant']) ?></strong></td>
                        <td><?= e($r['saisi_nom']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$recentes): ?><tr><td colspan="6" class="text-center">Aucune opération saisie. Commencez par « Nouvelle recette » ou « Nouvelle dépense ».</td></tr><?php endif; ?>
                </tbody>
            </table>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($vue === 'recettes' || $vue === 'depenses'): $estRec = $vue === 'recettes'; $liste = $estRec ? $recettes : $depenses; $type = $estRec ? 'recette' : 'depense';
        $filtreCommission = $estRec ? '' : trim((string)($_GET['commission'] ?? '')); ?>
        <div class="carte">
            <div class="fin-barre-outils">
                <div class="fin-recherche">
                    <input type="search" id="fin-recherche" placeholder="Rechercher (libellé, pièce, bénéficiaire, montant…)" autocomplete="off">
                    <select id="fin-statut" aria-label="Statut">
                        <option value="">Tous les statuts</option>
                        <option value="valide">Valides</option>
                        <option value="annule">Annulées</option>
                    </select>
                    <?php if (!$estRec): ?>
                    <select id="fin-commission" aria-label="Commission">
                        <option value="">Toutes les commissions</option>
                        <?php foreach (FIN_COMMISSIONS as $c): ?><option value="<?= e($c) ?>" <?= $filtreCommission === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
                    </select>
                    <?php endif; ?>
                </div>
                <a class="btn btn-primaire btn-sm" href="<?= BASE_URL ?>/finance/saisie?type=<?= $type ?>">+ <?= $estRec ? 'Nouvelle recette' : 'Nouvelle dépense' ?></a>
            </div>
            <p class="fin-note"><span id="fin-compteur"><?= count($liste) ?></span> opération(s) affichée(s). Une opération erronée se <strong>annule</strong> (elle reste visible) ; elle ne se supprime pas.</p>

            <div class="fin-table-wrap">
            <table id="fin-liste" data-no-export>
                <thead>
                <tr>
                    <th>N°</th><th>Date</th>
                    <?php if ($estRec): ?><th>Source</th><th>Libellé / donateur</th><?php else: ?><th>Commission</th><th>Désignation</th><th>Bénéficiaire</th><?php endif; ?>
                    <th>N° pièce</th><th>Mode</th><th class="droite">Montant</th><th>Saisi par</th><th>Statut</th><th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($liste as $r): $valide = $r['statut'] !== 'annule';
                    $recherche = mb_strtolower(implode(' ', [$r['date_operation'], $r['libelle'] ?? $r['designation'], $r['numero_piece'], $r['mode'], $r['montant'], $r['saisi_nom'], $r['source'] ?? $r['commission'], $r['beneficiaire'] ?? '', $r['observations']]), 'UTF-8'); ?>
                    <tr class="<?= $valide ? '' : 'annulee' ?>"
                        data-statut="<?= $valide ? 'valide' : 'annule' ?>"
                        data-commission="<?= e($r['commission'] ?? '') ?>"
                        data-recherche="<?= e($recherche) ?>">
                        <td><?= (int)$r['id'] ?></td>
                        <td><?= date('d/m/Y', strtotime($r['date_operation'])) ?></td>
                        <?php if ($estRec): ?>
                            <td><?= e($r['source']) ?></td>
                            <td><?= e($r['libelle']) ?><?php if ($r['observations']): ?><br><small class="fin-note"><?= e($r['observations']) ?></small><?php endif; ?></td>
                        <?php else: ?>
                            <td><span class="fin-pastille or"><?= e($r['commission']) ?></span></td>
                            <td><?= e($r['designation']) ?><?php if ($r['observations']): ?><br><small class="fin-note"><?= e($r['observations']) ?></small><?php endif; ?></td>
                            <td><?= e($r['beneficiaire']) ?></td>
                        <?php endif; ?>
                        <td class="mono"><?= e($r['numero_piece'] ?: '—') ?></td>
                        <td><?= e($r['mode']) ?></td>
                        <td class="droite"><strong><?= finFormatFcfa($r['montant']) ?></strong></td>
                        <td><?= e($r['saisi_nom']) ?><br><small class="fin-note"><?= date('d/m/Y H:i', strtotime($r['created_at'])) ?></small><?php if ($r['modifie_nom']): ?><br><small class="fin-note">Modifiée par <?= e($r['modifie_nom']) ?></small><?php endif; ?></td>
                        <td>
                            <?php if ($valide): ?><span class="fin-pastille vert">Valide</span>
                            <?php else: ?><span class="fin-pastille rouge">Annulée</span><br><small class="fin-note"><?= e($r['motif_annulation']) ?><br>par <?= e($r['annule_nom']) ?></small><?php endif; ?>
                        </td>
                        <td class="fin-actions-ligne">
                            <?php if ($valide): ?>
                                <a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>/finance/saisie?type=<?= $type ?>&id=<?= (int)$r['id'] ?>">Modifier</a>
                                <?php if (estSuperAdmin()): ?>
                                <form method="post" onsubmit="var m = prompt('Motif de l\'annulation (obligatoire) :'); if (m === null || m.trim().length < 3) return false; this.motif.value = m.trim(); return confirm('Annuler cette opération ? Elle restera visible et tracée.');">
                                    <input type="hidden" name="action" value="annuler">
                                    <input type="hidden" name="type" value="<?= $type ?>">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <input type="hidden" name="motif" value="">
                                    <button type="submit" class="btn btn-danger btn-sm">Annuler</button>
                                </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php if (estSuperAdmin()): ?>
                                <form method="post" onsubmit="return confirm('Rétablir cette opération ?');">
                                    <input type="hidden" name="action" value="retablir">
                                    <input type="hidden" name="type" value="<?= $type ?>">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="btn btn-outline btn-sm">Rétablir</button>
                                </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$liste): ?>
                    <tr><td colspan="13" class="text-center">Aucune <?= $estRec ? 'recette' : 'dépense' ?> saisie pour le moment.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($vue === 'budgets'):
        $budgetsCourants = $pdo->query("SELECT * FROM fin_budgets")->fetchAll(PDO::FETCH_UNIQUE); ?>
        <div class="carte">
            <h3 class="fin-titre-carte">Budget alloué à chaque commission</h3>
            <p class="fin-note">Renseignez le budget (FCFA) et le responsable de chaque commission. Le reste disponible se met à jour automatiquement à partir des dépenses valides.</p>
            <form method="post">
                <input type="hidden" name="action" value="budgets">
                <div class="fin-table-wrap">
                <table data-no-export>
                    <thead><tr><th>Commission</th><th>Budget alloué (FCFA)</th><th>Responsable</th><th class="droite">Dépensé</th><th class="droite">Reste disponible</th><th style="min-width:160px;">% consommé</th></tr></thead>
                    <tbody>
                    <?php foreach (FIN_COMMISSIONS as $c): $d = $t['par_commission'][$c]; $p = $pourcent($d['depense'], $d['budget']); $b = $budgetsCourants[$c] ?? ['budget' => 0, 'responsable' => '']; ?>
                        <tr>
                            <td><strong><?= e($c) ?></strong></td>
                            <td><input type="number" class="fin-champ-budget" name="budget[<?= e($c) ?>]" min="0" step="1" value="<?= (int)$b['budget'] ?>" aria-label="Budget <?= e($c) ?>"></td>
                            <td><input type="text" name="responsable[<?= e($c) ?>]" value="<?= e($b['responsable']) ?>" maxlength="150" placeholder="Nom du responsable" aria-label="Responsable <?= e($c) ?>"></td>
                            <td class="droite"><?= finFormatFcfa($d['depense']) ?></td>
                            <td class="droite"><?= finFormatFcfa($d['budget'] - $d['depense']) ?></td>
                            <td><div class="fin-barre"><span class="<?= $d['budget'] > 0 && $d['depense'] > $d['budget'] ? 'depasse' : '' ?>" style="width: <?= $p ?>%"></span></div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <div class="fin-actions" style="margin-top:18px;justify-content:flex-end;">
                    <button type="submit" class="btn btn-primaire">Enregistrer les budgets</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <?php if ($vue === 'dons'):
        $dons = $pdo->query("SELECT * FROM fin_dons_nature ORDER BY date_don DESC, id DESC")->fetchAll();
        $totalNombre = array_sum(array_map(fn($d) => (int)$d['nombre'], $dons));
        $totalKg = array_sum(array_map(fn($d) => (float)$d['quantite_kg'], $dons));
    ?>
        <details class="carte panneau-formulaire" style="margin-bottom:24px;">
            <summary class="btn btn-primaire">+ Nouveau don en nature</summary>
            <form method="post" action="<?= BASE_URL ?>/finance/tresorerie?vue=dons" style="margin-top:16px;">
                <input type="hidden" name="action" value="don_ajouter">
                <div class="fin-grille-form">
                    <label>Date du don<input type="date" name="date_don" required value="<?= date('Y-m-d') ?>"></label>
                    <label>Désignation<input type="text" name="designation" required maxlength="190" placeholder="ex. riz (sacs de 25 kg)"></label>
                    <label>Nombre de pièces<input type="number" name="nombre" required min="0" step="1" value="0"></label>
                    <label>Quantité (kg)<input type="text" name="quantite_kg" inputmode="decimal" value="0" placeholder="ex. 100"></label>
                    <label>Donateur<input type="text" name="donateur" required maxlength="190" placeholder="Nom du donateur"></label>
                </div>
                <button class="btn btn-primaire" style="margin-top:12px;">Enregistrer le don</button>
            </form>
        </details>

        <div class="carte">
            <h3 class="fin-titre-carte">Suivi des dons en nature</h3>
            <p class="fin-note">Les dons en nature ne sont pas des montants d'argent : ils sont suivis en nombre de pièces et en kilogrammes, sans effet sur le solde.</p>
            <div class="fin-kpi-grille">
                <div class="fin-kpi vert"><span class="fin-kpi-label">Total des pièces</span><span class="fin-kpi-valeur"><?= (int)$totalNombre ?></span><span class="fin-kpi-sous"><?= count($dons) ?> don(s)</span></div>
                <div class="fin-kpi or"><span class="fin-kpi-label">Total en kilogrammes</span><span class="fin-kpi-valeur"><?= e(rtrim(rtrim(number_format($totalKg, 2, ',', ' '), '0'), ',')) ?> kg</span><span class="fin-kpi-sous">tous dons confondus</span></div>
            </div>
            <div class="fin-table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Désignation</th><th>Nombre</th><th>Donateur</th><th>Quantité (kg)</th><th>Saisi par</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($dons as $d): ?>
                    <tr>
                        <td><?= date('d/m/Y', strtotime($d['date_don'])) ?></td>
                        <td><?= e($d['designation']) ?></td>
                        <td><?= (int)$d['nombre'] ?></td>
                        <td><?= e($d['donateur']) ?></td>
                        <td><?= e(number_format((float)$d['quantite_kg'], 2, ',', ' ')) ?></td>
                        <td><?= e($d['saisi_par']) ?></td>
                        <td>
                            <?php if (estSuperAdmin()): ?>
                            <form method="post" action="<?= BASE_URL ?>/finance/tresorerie?vue=dons" style="display:inline;" onsubmit="return confirm('Supprimer ce don ?');">
                                <input type="hidden" name="action" value="don_supprimer"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                                <button class="btn btn-sm btn-outline">Supprimer</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$dons): ?><tr><td colspan="7" class="text-center">Aucun don en nature enregistré.</td></tr><?php endif; ?>
                </tbody>
                <?php if ($dons): ?>
                <tfoot><tr><th>TOTAL</th><th></th><th><?= (int)$totalNombre ?></th><th></th><th><?= e(number_format($totalKg, 2, ',', ' ')) ?></th><th></th><th></th></tr></tfoot>
                <?php endif; ?>
            </table>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($vue === 'journal'): ?>
        <div class="carte">
            <h3 class="fin-titre-carte">Journal de traçabilité</h3>
            <p class="fin-note">Toutes les saisies, modifications, annulations et changements de budget, avec la date, l'heure et le compte. Les 400 dernières actions sont affichées.</p>
            <div class="fin-table-wrap">
            <table data-no-export>
                <thead><tr><th>Date et heure</th><th>Compte</th><th>Action</th><th>Type</th><th>N°</th><th>Détail</th></tr></thead>
                <tbody>
                <?php foreach ($journal as $j): ?>
                    <tr>
                        <td><?= date('d/m/Y H:i:s', strtotime($j['quand'])) ?></td>
                        <td><?= e($j['compte_nom']) ?></td>
                        <td><span class="fin-pastille <?= $j['action'] === 'annulation' ? 'rouge' : ($j['action'] === 'creation' ? 'vert' : 'or') ?>"><?= e(ucfirst($j['action'])) ?></span></td>
                        <td><?= e($j['type_operation'] === 'depense' ? 'Dépense' : ($j['type_operation'] === 'recette' ? 'Recette' : ($j['type_operation'] === 'budget' ? 'Budget' : '—'))) ?></td>
                        <td><?= $j['operation_id'] ? (int)$j['operation_id'] : '—' ?></td>
                        <td><?= e($j['resume']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$journal): ?><tr><td colspan="6" class="text-center">Le journal est vide.</td></tr><?php endif; ?>
                </tbody>
            </table>
            </div>
        </div>
    <?php endif; ?>

</div>
</section>

<script>
(function () {
    var recherche = document.getElementById('fin-recherche');
    var statut = document.getElementById('fin-statut');
    var commission = document.getElementById('fin-commission');
    var lignes = document.querySelectorAll('#fin-liste tbody tr[data-recherche]');
    var compteur = document.getElementById('fin-compteur');
    if (!lignes.length) return;

    function filtrer() {
        var q = recherche ? recherche.value.trim().toLowerCase() : '';
        var st = statut ? statut.value : '';
        var com = commission ? commission.value : '';
        var n = 0;
        lignes.forEach(function (tr) {
            var ok = (!q || tr.dataset.recherche.indexOf(q) !== -1)
                  && (!st || tr.dataset.statut === st)
                  && (!com || tr.dataset.commission === com);
            tr.style.display = ok ? '' : 'none';
            if (ok) n++;
        });
        if (compteur) compteur.textContent = n;
    }
    [recherche, statut, commission].forEach(function (el) {
        if (el) el.addEventListener(el.tagName === 'SELECT' ? 'change' : 'input', filtrer);
    });
    filtrer();
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
