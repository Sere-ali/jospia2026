<?php
require_once __DIR__ . '/../includes/init.php';
exigerRole(['finance', 'admin', 'superadmin']);
require_once __DIR__ . '/../includes/finance_compta.php';
if (!peutVoirMontants($pdo)) { refuserMontants(); }
date_default_timezone_set('Africa/Abidjan');
financeComptaPreparer($pdo);

$type = ($_GET['type'] ?? $_POST['type'] ?? '') === 'depense' ? 'depense' : 'recette';
$estRec = $type === 'recette';
$table = $estRec ? 'fin_recettes' : 'fin_depenses';
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$titrePage = ($id ? 'Modifier ' : 'Nouvelle ') . ($estRec ? 'recette' : 'dépense');

// Opération existante (modification)
$existant = null;
if ($id) {
    $st = $pdo->prepare("SELECT * FROM $table WHERE id = ?");
    $st->execute([$id]);
    $existant = $st->fetch() ?: null;
    if (!$existant) {
        $_SESSION['flash_erreur'] = "Opération introuvable.";
        redirect('/finance/tresorerie?vue=' . ($estRec ? 'recettes' : 'depenses'));
    }
    if ($existant['statut'] === 'annule') {
        $_SESSION['flash_erreur'] = "Une opération annulée ne se modifie pas. Rétablissez-la d'abord.";
        redirect('/finance/tresorerie?vue=' . ($estRec ? 'recettes' : 'depenses'));
    }
}

$valeurs = [
    'date_operation' => $existant['date_operation'] ?? date('Y-m-d'),
    'source' => $existant['source'] ?? FIN_SOURCES_RECETTES[0],
    'libelle' => $existant['libelle'] ?? '',
    'commission' => $existant['commission'] ?? (FIN_COMMISSIONS[0]),
    'designation' => $existant['designation'] ?? '',
    'beneficiaire' => $existant['beneficiaire'] ?? '',
    'numero_piece' => $existant['numero_piece'] ?? '',
    'mode' => $existant['mode'] ?? FIN_MODES[0],
    'montant' => $existant['montant'] ?? '',
    'observations' => $existant['observations'] ?? '',
];
$erreurs = [];

// ---------- Enregistrement ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valeurs as $cle => $_) {
        if (isset($_POST[$cle])) $valeurs[$cle] = trim((string)$_POST[$cle]);
    }
    $date = finDate($valeurs['date_operation']);
    $montant = finMontant($valeurs['montant']);
    $mode = in_array($valeurs['mode'], FIN_MODES, true) ? $valeurs['mode'] : null;

    if ($date === null) $erreurs['date_operation'] = "Date invalide (ex. 23/12/2026).";
    if ($montant === null) $erreurs['montant'] = "Montant invalide : saisissez un nombre de FCFA supérieur à 0.";
    if ($mode === null) $erreurs['mode'] = "Choisissez un mode de paiement dans la liste.";

    if ($estRec) {
        if (!in_array($valeurs['source'], FIN_SOURCES_RECETTES, true)) $erreurs['source'] = "Choisissez une source de recette dans la liste.";
        if (mb_strlen($valeurs['libelle']) < 3) $erreurs['libelle'] = "Indiquez le donateur ou le libellé (3 caractères minimum).";
    } else {
        if (!in_array($valeurs['commission'], FIN_COMMISSIONS, true)) $erreurs['commission'] = "Choisissez la commission concernée.";
        if (mb_strlen($valeurs['designation']) < 3) $erreurs['designation'] = "Décrivez la dépense (3 caractères minimum).";
    }

    // Un même numéro de pièce ne doit pas être saisi deux fois (reçu ou facture).
    if ($valeurs['numero_piece'] !== '' && !isset($erreurs['numero_piece'])) {
        $dup = $pdo->prepare("SELECT id FROM $table WHERE numero_piece = ? AND statut = 'valide' AND id <> ? LIMIT 1");
        $dup->execute([$valeurs['numero_piece'], $id]);
        if ($dup->fetch()) $erreurs['numero_piece'] = "Ce numéro de pièce est déjà saisi pour une autre opération valide. Vérifiez qu'il ne s'agit pas d'un doublon.";
    }

    if (!$erreurs) {
        $nom = finCompteNom();
        $avertissement = null;
        if ($estRec) {
            $champs = [$date, $valeurs['source'], $valeurs['libelle'], $valeurs['numero_piece'], $mode, $montant, $valeurs['observations']];
            if ($id) {
                $pdo->prepare("UPDATE fin_recettes SET date_operation=?, source=?, libelle=?, numero_piece=?, mode=?, montant=?, observations=?, modifie_nom=?, modifie_at=NOW() WHERE id=?")
                    ->execute(array_merge($champs, [$nom, $id]));
                finJournal($pdo, 'modification', 'recette', $id, "Recette modifiée : {$valeurs['libelle']} (" . finFormatFcfa($montant) . ")");
                $_SESSION['flash_succes'] = "Recette modifiée.";
            } else {
                $pdo->prepare("INSERT INTO fin_recettes (date_operation, source, libelle, numero_piece, mode, montant, observations, saisi_par, saisi_nom) VALUES (?,?,?,?,?,?,?,?,?)")
                    ->execute(array_merge($champs, [finCompteId(), $nom]));
                $nouvelId = (int)$pdo->lastInsertId();
                finJournal($pdo, 'creation', 'recette', $nouvelId, "Recette : {$valeurs['libelle']} (" . finFormatFcfa($montant) . ")");
                $_SESSION['flash_succes'] = "Recette enregistrée.";
            }
            $retour = 'recettes';
        } else {
            $champs = [$date, $valeurs['commission'], $valeurs['designation'], $valeurs['beneficiaire'], $valeurs['numero_piece'], $mode, $montant, $valeurs['observations']];
            if ($id) {
                $pdo->prepare("UPDATE fin_depenses SET date_operation=?, commission=?, designation=?, beneficiaire=?, numero_piece=?, mode=?, montant=?, observations=?, modifie_nom=?, modifie_at=NOW() WHERE id=?")
                    ->execute(array_merge($champs, [$nom, $id]));
                finJournal($pdo, 'modification', 'depense', $id, "Dépense modifiée : {$valeurs['designation']} (" . finFormatFcfa($montant) . ")");
                $_SESSION['flash_succes'] = "Dépense modifiée.";
            } else {
                $pdo->prepare("INSERT INTO fin_depenses (date_operation, commission, designation, beneficiaire, numero_piece, mode, montant, observations, saisi_par, saisi_nom) VALUES (?,?,?,?,?,?,?,?,?,?)")
                    ->execute(array_merge($champs, [finCompteId(), $nom]));
                $nouvelId = (int)$pdo->lastInsertId();
                finJournal($pdo, 'creation', 'depense', $nouvelId, "Dépense {$valeurs['commission']} : {$valeurs['designation']} (" . finFormatFcfa($montant) . ")");
                $_SESSION['flash_succes'] = "Dépense enregistrée.";
            }
            // Contrôle du budget : la dépense est enregistrée, mais le dépassement est signalé.
            $reste = finResteCommission($pdo, $valeurs['commission']);
            if ($reste < 0) {
                $_SESSION['flash_erreur'] = "Attention : la commission {$valeurs['commission']} dépasse son budget de " . finFormatFcfa(-$reste) . ".";
            }
            $retour = 'depenses';
        }
        redirect('/finance/tresorerie?vue=' . $retour);
    }
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/finance_nav.php';

// Reste disponible par commission, pour l'aide à la saisie des dépenses.
$resteParCommission = [];
if (!$estRec) {
    foreach (FIN_COMMISSIONS as $c) { $resteParCommission[$c] = finResteCommission($pdo, $c); }
}
$champ = function ($nom) use ($erreurs) {
    return isset($erreurs[$nom]) ? ' champ-erreur' : '';
};
?>

<section class="section fin">
<div class="container fin-saisie">

    <div class="fin-entete">
        <div>
            <a class="fin-retour" href="<?= BASE_URL ?>/finance/tresorerie?vue=<?= $estRec ? 'recettes' : 'depenses' ?>">← Retour aux <?= $estRec ? 'recettes' : 'dépenses' ?></a>
            <h2><?= $id ? 'Modifier' : 'Nouvelle' ?> <?= $estRec ? 'recette' : 'dépense' ?></h2>
            <p class="fin-sous">Renseignez chaque opération le jour où elle a lieu. Les champs marqués d'un * sont obligatoires.</p>
        </div>
        <div class="fin-onglets fin-onglets-compact">
            <a href="<?= BASE_URL ?>/finance/saisie?type=recette" class="fin-onglet <?= $estRec ? 'actif' : '' ?>">Recette</a>
            <a href="<?= BASE_URL ?>/finance/saisie?type=depense" class="fin-onglet <?= !$estRec ? 'actif' : '' ?>">Dépense</a>
        </div>
    </div>

    <?php if ($erreurs): ?>
        <div class="alert alert-erreur fin-alerte">Certaines informations sont à corriger (voir les champs en rouge).</div>
    <?php endif; ?>

    <form method="post" class="carte fin-formulaire" novalidate>
        <input type="hidden" name="type" value="<?= $type ?>">
        <input type="hidden" name="id" value="<?= $id ?>">

        <div class="form-row">
            <div class="form-group">
                <label for="date_operation">Date de l'opération <span class="req">*</span></label>
                <input type="date" id="date_operation" name="date_operation" value="<?= e($valeurs['date_operation']) ?>" class="<?= $champ('date_operation') ?>" required>
                <?php if (isset($erreurs['date_operation'])): ?><small class="fin-erreur"><?= e($erreurs['date_operation']) ?></small><?php endif; ?>
            </div>
            <div class="form-group">
                <label for="mode">Mode de paiement <span class="req">*</span></label>
                <select id="mode" name="mode" class="<?= $champ('mode') ?>">
                    <?php foreach (FIN_MODES as $m): ?><option value="<?= e($m) ?>" <?= $valeurs['mode'] === $m ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?>
                </select>
                <?php if (isset($erreurs['mode'])): ?><small class="fin-erreur"><?= e($erreurs['mode']) ?></small><?php endif; ?>
            </div>
        </div>

        <?php if ($estRec): ?>
            <div class="form-row">
                <div class="form-group">
                    <label for="source">Source de la recette <span class="req">*</span></label>
                    <select id="source" name="source" class="<?= $champ('source') ?>">
                        <?php foreach (FIN_SOURCES_RECETTES as $s): ?><option value="<?= e($s) ?>" <?= $valeurs['source'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
                    </select>
                    <?php if (isset($erreurs['source'])): ?><small class="fin-erreur"><?= e($erreurs['source']) ?></small><?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="libelle">Donateur / libellé <span class="req">*</span></label>
                    <input type="text" id="libelle" name="libelle" value="<?= e($valeurs['libelle']) ?>" maxlength="255" placeholder="ex. Frais d'inscription — Konan Yao" class="<?= $champ('libelle') ?>">
                    <?php if (isset($erreurs['libelle'])): ?><small class="fin-erreur"><?= e($erreurs['libelle']) ?></small><?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="form-row">
                <div class="form-group">
                    <label for="commission">Commission <span class="req">*</span></label>
                    <select id="commission" name="commission" class="<?= $champ('commission') ?>">
                        <?php foreach (FIN_COMMISSIONS as $c): ?><option value="<?= e($c) ?>" <?= $valeurs['commission'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
                    </select>
                    <small class="fin-aide" id="fin-reste-aide"></small>
                    <?php if (isset($erreurs['commission'])): ?><small class="fin-erreur"><?= e($erreurs['commission']) ?></small><?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="designation">Désignation de la dépense <span class="req">*</span></label>
                    <input type="text" id="designation" name="designation" value="<?= e($valeurs['designation']) ?>" maxlength="255" placeholder="ex. Achat de nattes" class="<?= $champ('designation') ?>">
                    <?php if (isset($erreurs['designation'])): ?><small class="fin-erreur"><?= e($erreurs['designation']) ?></small><?php endif; ?>
                </div>
            </div>
            <div class="form-group">
                <label for="beneficiaire">Bénéficiaire / fournisseur</label>
                <input type="text" id="beneficiaire" name="beneficiaire" value="<?= e($valeurs['beneficiaire']) ?>" maxlength="150" placeholder="ex. Ets Konaté">
            </div>
        <?php endif; ?>

        <div class="form-row">
            <div class="form-group">
                <label for="numero_piece"><?= $estRec ? 'N° du reçu' : 'N° de la pièce (reçu / facture)' ?></label>
                <input type="text" id="numero_piece" name="numero_piece" value="<?= e($valeurs['numero_piece']) ?>" maxlength="80" placeholder="ex. REC-0012" class="mono<?= $champ('numero_piece') ?>">
                <?php if (isset($erreurs['numero_piece'])): ?><small class="fin-erreur"><?= e($erreurs['numero_piece']) ?></small><?php endif; ?>
            </div>
            <div class="form-group">
                <label for="montant">Montant (FCFA) <span class="req">*</span></label>
                <input type="text" id="montant" name="montant" inputmode="numeric" value="<?= e($valeurs['montant']) ?>" placeholder="ex. 150 000" class="fin-montant<?= $champ('montant') ?>">
                <?php if (isset($erreurs['montant'])): ?><small class="fin-erreur"><?= e($erreurs['montant']) ?></small><?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="observations">Observations</label>
            <input type="text" id="observations" name="observations" value="<?= e($valeurs['observations']) ?>" maxlength="255" placeholder="Précisions utiles pour le rapport (facultatif)">
        </div>

        <div class="fin-actions fin-actions-form">
            <a class="btn btn-outline" href="<?= BASE_URL ?>/finance/tresorerie?vue=<?= $estRec ? 'recettes' : 'depenses' ?>">Annuler la saisie</a>
            <button type="submit" class="btn btn-primaire"><?= $id ? 'Enregistrer les modifications' : 'Enregistrer' ?></button>
        </div>
    </form>

    <?php if (!$estRec): ?>
    <script>
    (function () {
        var restes = <?= json_encode($resteParCommission, JSON_UNESCAPED_UNICODE) ?>;
        var sel = document.getElementById('commission');
        var aide = document.getElementById('fin-reste-aide');
        function majAide() {
            var r = restes[sel.value];
            aide.textContent = 'Reste disponible : ' + new Intl.NumberFormat('fr-FR').format(r).replace(/ | /g, ' ') + ' FCFA';
            aide.className = 'fin-aide' + (r < 0 ? ' fin-aide-rouge' : '');
        }
        sel.addEventListener('change', majAide);
        majAide();
    })();
    </script>
    <?php endif; ?>

    <script>
    // Montant : espaces de milliers ajoutés pendant la saisie (la valeur envoyée reste un nombre).
    (function () {
        var m = document.getElementById('montant');
        m.addEventListener('blur', function () {
            var v = m.value.replace(/[\s  ]/g, '').replace(',', '.');
            if (/^\d+(\.\d+)?$/.test(v)) m.value = Math.round(parseFloat(v)).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
        });
    })();
    </script>
</div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
