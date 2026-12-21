<?php
/*  Comptabilité du séminaire : recettes, dépenses, budgets par commission et journal de traçabilité.
 *  Saisie quotidienne par la commission Finance, du début à la fin du séminaire.
 *  Rien n'est jamais effacé : une opération erronée est annulée (motif obligatoire), et l'annulation reste visible. */

const FIN_SOURCES_RECETTES = [
    "Frais d'inscription / participation",
    'Dons et libéralités',
    'Parrainage / sponsoring',
    'Subventions',
    'Ventes (livres, restauration, etc.)',
    'Contributions des membres',
    'Autres recettes',
];

const FIN_MODES = ['Espèces', 'Mobile Money', 'Chèque', 'Virement bancaire', 'Autre'];

/** Commissions dont le budget est suivi (dans l'ordre du tableau de bord). */
const FIN_COMMISSIONS = [
    'Finances', 'Administration', 'Scientifique', 'Restauration', 'Protocole', 'MIC',
    'Logistique', 'Sécurité', 'Santé', 'Hygiène', 'Pépinière', 'MG', 'MGA',
];

/** Crée les tables si elles n'existent pas encore (idempotent). */
function financeComptaPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    try {
        if (!$pdo->query("SHOW COLUMNS FROM comptes LIKE 'responsable_finance'")->fetch()) {
            $pdo->exec("ALTER TABLE comptes ADD COLUMN responsable_finance TINYINT NOT NULL DEFAULT 0");
        }
    } catch (Throwable $e) { error_log('Migration comptes.responsable_finance : ' . $e->getMessage()); }
    $pdo->exec("CREATE TABLE IF NOT EXISTS fin_recettes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        date_operation DATE NOT NULL,
        source VARCHAR(80) NOT NULL,
        libelle VARCHAR(255) NOT NULL,
        numero_piece VARCHAR(80) NOT NULL DEFAULT '',
        mode VARCHAR(30) NOT NULL,
        montant BIGINT NOT NULL,
        observations VARCHAR(255) NOT NULL DEFAULT '',
        statut VARCHAR(12) NOT NULL DEFAULT 'valide',
        motif_annulation VARCHAR(255) NULL,
        saisi_par INT NULL, saisi_nom VARCHAR(150) NOT NULL DEFAULT '', created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        modifie_nom VARCHAR(150) NULL, modifie_at DATETIME NULL,
        annule_nom VARCHAR(150) NULL, annule_at DATETIME NULL,
        INDEX idx_fin_rec_date (date_operation), INDEX idx_fin_rec_statut (statut)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS fin_depenses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        date_operation DATE NOT NULL,
        commission VARCHAR(40) NOT NULL,
        designation VARCHAR(255) NOT NULL,
        beneficiaire VARCHAR(150) NOT NULL DEFAULT '',
        numero_piece VARCHAR(80) NOT NULL DEFAULT '',
        mode VARCHAR(30) NOT NULL,
        montant BIGINT NOT NULL,
        observations VARCHAR(255) NOT NULL DEFAULT '',
        statut VARCHAR(12) NOT NULL DEFAULT 'valide',
        motif_annulation VARCHAR(255) NULL,
        saisi_par INT NULL, saisi_nom VARCHAR(150) NOT NULL DEFAULT '', created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        modifie_nom VARCHAR(150) NULL, modifie_at DATETIME NULL,
        annule_nom VARCHAR(150) NULL, annule_at DATETIME NULL,
        INDEX idx_fin_dep_date (date_operation), INDEX idx_fin_dep_com (commission), INDEX idx_fin_dep_statut (statut)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS fin_budgets (
        commission VARCHAR(40) PRIMARY KEY,
        budget BIGINT NOT NULL DEFAULT 0,
        responsable VARCHAR(150) NOT NULL DEFAULT '',
        modifie_nom VARCHAR(150) NULL, modifie_at DATETIME NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS fin_journal (
        id INT AUTO_INCREMENT PRIMARY KEY,
        quand DATETIME DEFAULT CURRENT_TIMESTAMP,
        compte_nom VARCHAR(150) NOT NULL DEFAULT '',
        action VARCHAR(30) NOT NULL,
        type_operation VARCHAR(20) NOT NULL DEFAULT '',
        operation_id INT NULL,
        resume VARCHAR(255) NOT NULL DEFAULT '',
        INDEX idx_fin_journal_quand (quand)) ENGINE=InnoDB");
    // Chaque commission a une ligne de budget (à 0 tant qu'elle n'est pas renseignée).
    $ins = $pdo->prepare("INSERT IGNORE INTO fin_budgets (commission, budget) VALUES (?, 0)");
    foreach (FIN_COMMISSIONS as $c) { $ins->execute([$c]); }
}

/** Nom affiché du compte connecté, pour la traçabilité. */
function finCompteNom() {
    $u = function_exists('utilisateurCourant') ? utilisateurCourant() : null;
    $nom = $u['nom_affiche'] ?? $_SESSION['compte']['nom_affiche'] ?? '';
    return $nom !== '' ? $nom : ($u['identifiant'] ?? $_SESSION['compte']['identifiant'] ?? 'Compte inconnu');
}

function finCompteId() {
    $id = $_SESSION['compte_id'] ?? $_SESSION['compte']['id'] ?? null;
    return $id !== null ? (int)$id : null;
}

/** Ajoute une ligne au journal de traçabilité. */
function finJournal(PDO $pdo, $action, $type, $id, $resume) {
    $st = $pdo->prepare("INSERT INTO fin_journal (compte_nom, action, type_operation, operation_id, resume) VALUES (?, ?, ?, ?, ?)");
    $st->execute([finCompteNom(), $action, $type, $id ? (int)$id : null, mb_substr($resume, 0, 255)]);
}

/** Transforme un montant saisi (« 150 000 », « 150000 », « 150.000 ») en entier de FCFA, ou null si invalide. */
function finMontant($saisie) {
    $s = str_replace([' ', "\u{00A0}", "\u{202F}", '.'], '', trim((string)$saisie));
    $s = str_replace(',', '.', $s);
    if ($s === '' || !preg_match('/^\d+(\.\d+)?$/', $s)) return null;
    $v = (int)round((float)$s);
    return ($v > 0 && $v < 1000000000000) ? $v : null;
}

/** Accepte une date au format AAAA-MM-JJ ou JJ/MM/AAAA ; renvoie AAAA-MM-JJ ou null. */
function finDate($saisie) {
    $s = trim((string)$saisie);
    if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $s, $m)) { $s = "$m[3]-$m[2]-$m[1]"; }
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return ($d && $d->format('Y-m-d') === $s) ? $s : null;
}

function finFormatFcfa($montant) {
    return number_format((int)$montant, 0, ',', ' ') . ' FCFA';
}

/** Totaux des opérations valides (les annulées ne comptent pas). */
function finTotaux(PDO $pdo) {
    financeComptaPreparer($pdo);
    $t = [
        'recettes' => 0, 'depenses' => 0, 'nb_recettes' => 0, 'nb_depenses' => 0,
        'par_source' => [], 'par_mode_rec' => [], 'par_mode_dep' => [], 'par_commission' => [],
        'budget_total' => 0,
    ];
    foreach ($pdo->query("SELECT source, mode, COUNT(*) n, COALESCE(SUM(montant),0) s FROM fin_recettes WHERE statut='valide' GROUP BY source, mode") as $r) {
        $t['recettes'] += (int)$r['s']; $t['nb_recettes'] += (int)$r['n'];
        $t['par_source'][$r['source']] = ($t['par_source'][$r['source']] ?? 0) + (int)$r['s'];
        $t['par_mode_rec'][$r['mode']] = ($t['par_mode_rec'][$r['mode']] ?? 0) + (int)$r['s'];
    }
    foreach ($pdo->query("SELECT commission, mode, COUNT(*) n, COALESCE(SUM(montant),0) s FROM fin_depenses WHERE statut='valide' GROUP BY commission, mode") as $r) {
        $t['depenses'] += (int)$r['s']; $t['nb_depenses'] += (int)$r['n'];
        $t['par_commission'][$r['commission']]['depense'] = ($t['par_commission'][$r['commission']]['depense'] ?? 0) + (int)$r['s'];
        $t['par_commission'][$r['commission']]['nb'] = ($t['par_commission'][$r['commission']]['nb'] ?? 0) + (int)$r['n'];
        $t['par_mode_dep'][$r['mode']] = ($t['par_mode_dep'][$r['mode']] ?? 0) + (int)$r['s'];
    }
    foreach ($pdo->query("SELECT commission, budget, responsable FROM fin_budgets") as $r) {
        $c = $r['commission'];
        $t['par_commission'][$c]['budget'] = (int)$r['budget'];
        $t['par_commission'][$c]['responsable'] = $r['responsable'];
        $t['budget_total'] += (int)$r['budget'];
    }
    foreach (FIN_COMMISSIONS as $c) {
        $t['par_commission'][$c]['budget'] = $t['par_commission'][$c]['budget'] ?? 0;
        $t['par_commission'][$c]['depense'] = $t['par_commission'][$c]['depense'] ?? 0;
        $t['par_commission'][$c]['nb'] = $t['par_commission'][$c]['nb'] ?? 0;
        $t['par_commission'][$c]['responsable'] = $t['par_commission'][$c]['responsable'] ?? '';
    }
    $t['solde'] = $t['recettes'] - $t['depenses'];
    $t['taux_budget'] = $t['budget_total'] > 0 ? $t['depenses'] / $t['budget_total'] : null;
    return $t;
}

/** Reste disponible d'une commission : budget − dépenses valides. */
function finResteCommission(PDO $pdo, $commission) {
    financeComptaPreparer($pdo);
    $st = $pdo->prepare("SELECT COALESCE((SELECT budget FROM fin_budgets WHERE commission = ?),0) - COALESCE((SELECT SUM(montant) FROM fin_depenses WHERE commission = ? AND statut='valide'),0)");
    $st->execute([$commission, $commission]);
    return (int)$st->fetchColumn();
}

/** Le responsable de la commission Finances (membre marqué responsable), vu depuis son compte. */
function estResponsableFinance(PDO $pdo) {
    $compte = finCompteId();
    if (!$compte) return false;
    try {
        // 1) Désigné par le super administrateur sur la fiche du compte.
        $st = $pdo->prepare("SELECT responsable_finance FROM comptes WHERE id = ?");
        $st->execute([$compte]);
        if ((int)$st->fetchColumn() === 1) return true;
        // 2) Ou compte lié à une fiche de membre, responsable de la commission Finances.
        $st = $pdo->prepare("SELECT COUNT(*) FROM comptes c JOIN membres_commission m ON m.id = c.membre_id
                             WHERE c.id = ? AND m.responsable = 1 AND m.commission LIKE '%FINANCE%'");
        $st->execute([$compte]);
        return $st->fetchColumn() > 0;
    } catch (Throwable $e) { return false; }
}

/** Les montants de participation et la trésorerie sont visibles du super administrateur,
 *  du compte de rôle « Commission Finance » et du responsable de la commission Finances. */
function peutVoirMontants(PDO $pdo) {
    $u = function_exists('utilisateurCourant') ? utilisateurCourant() : null;
    $role = $u['role'] ?? $_SESSION['compte']['role'] ?? '';
    return estSuperAdmin() || $role === 'finance' || estResponsableFinance($pdo);
}

/** Page d'accès refusé pour les montants. */
function refuserMontants() {
    http_response_code(403);
    die('<div style="font-family:sans-serif;padding:40px;text-align:center;color:#8a1f1f;"><h2>Accès réservé</h2><p>Les montants de la trésorerie sont réservés au responsable de la commission Finances et au super administrateur.</p><a href="' . BASE_URL . '/index">Retour à l\'accueil</a></div>');
}

/** Dons en nature (riz, huile, etc.) : suivi séparé des montants, avec quantités en kg et nombre de pièces. */
function financeDonsPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    $pdo->exec("CREATE TABLE IF NOT EXISTS fin_dons_nature (
        id INT AUTO_INCREMENT PRIMARY KEY,
        date_don DATE NOT NULL,
        designation VARCHAR(190) NOT NULL,
        nombre INT NOT NULL DEFAULT 0,
        donateur VARCHAR(190) NOT NULL,
        quantite_kg DECIMAL(10,2) NOT NULL DEFAULT 0,
        saisi_par VARCHAR(150) NOT NULL DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
