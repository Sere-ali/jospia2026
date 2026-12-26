<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/test_sortie.php';
testSortiePreparer($pdo);
// Accès : compte séminariste connecté, ou accès par QR code validé (matricule + nom)
$u = utilisateurCourant();
$semId = null;
if (!empty($u) && ($u['role'] ?? '') === 'seminariste' && !empty($u['seminariste_id'])) {
    $semId = (int)$u['seminariste_id'];
} elseif (!empty($_SESSION['sortie_sem'])) {
    $semId = (int)$_SESSION['sortie_sem'];
}
if (!$semId) { redirect('/test_sortie_acces'); }

$st = $pdo->prepare("SELECT id, nom_prenoms, niveau_affecte, dortoir FROM seminaristes WHERE id = ?");
$st->execute([$semId]);
$sem = $st->fetch();
if (!$sem) { die("Fiche introuvable."); }

$ouvert = testSortieOuvert($pdo);
$niveau = testSortieNiveauDuSeminariste($sem['niveau_affecte'] ?? '');
$tentative = testSortieTentative($pdo, $sem['id']);

// Temps dépassé sans soumission : le test est clos avec les réponses déjà enregistrées.
if ($tentative && !$tentative['soumis_at'] && testSortieExpiree($tentative)) {
    testSortieFinaliser($pdo, $tentative);
    $tentative = testSortieTentative($pdo, $sem['id']);
}

$peutComposer = $ouvert && $niveau !== null && $sem['dortoir'] !== 'Pépinière';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $ajax = !empty($_POST['ajax']);

    if ($action === 'commencer' && $peutComposer && !$tentative) {
        $ins = $pdo->prepare("INSERT IGNORE INTO tentatives_sortie (seminariste_id, niveau, debut) VALUES (?, ?, NOW())");
        $ins->execute([$sem['id'], $niveau]);
        journaliser($pdo, 'Test de sortie commencé', $sem['nom_prenoms'] . ' - ' . $niveau);
        redirect('/test_sortie');
    }

    if (in_array($action, ['repondre', 'soumettre'], true) && $tentative && !$tentative['soumis_at']) {
        if (testSortieExpiree($tentative)) {
            testSortieFinaliser($pdo, $tentative);
            if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'expire' => true]); exit; }
            redirect('/test_sortie?remis=1');
        }
        $questionsNiveau = testSortieQuestions($pdo, $tentative['niveau']);
        $ids = array_map(fn($q) => (int)$q['id'], $questionsNiveau);
        $enregistrer = $pdo->prepare("INSERT INTO reponses_sortie (tentative_id, question_id, reponse) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE reponse = VALUES(reponse)");

        if ($action === 'repondre') {
            $qid = (int)($_POST['question_id'] ?? 0);
            $rep = $_POST['reponse'] ?? '';
            if (in_array($qid, $ids, true) && in_array($rep, ['A', 'B', 'C', 'D'], true)) {
                $enregistrer->execute([$tentative['id'], $qid, $rep]);
            }
            if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => true]); exit; }
            redirect('/test_sortie');
        }

        // soumettre : enregistre les dernières réponses du formulaire, puis verrouille le test
        foreach ($ids as $qid) {
            $rep = $_POST['q' . $qid] ?? '';
            if (in_array($rep, ['A', 'B', 'C', 'D'], true)) $enregistrer->execute([$tentative['id'], $qid, $rep]);
        }
        testSortieFinaliser($pdo, $tentative);
        journaliser($pdo, 'Test de sortie remis', $sem['nom_prenoms'] . ' - ' . $niveau);
        redirect('/test_sortie?remis=1');
    }
}

$titrePage = "Test de sortie";
require_once __DIR__ . '/includes/header.php';
?>
<section class="section">
    <div class="container form-wrap" style="max-width:820px;">
        <div class="section-titre">
            <span class="eyebrow">Test de sortie · Noté sur 20</span>
            <h2>Test de sortie<?= $niveau ? ' · ' . e($niveau) : '' ?></h2>
            <p style="color:var(--texte-doux);"><?= e($sem['nom_prenoms']) ?></p>
        </div>

        <?php if (isset($_GET['remis'])): ?>
            <div class="alert alert-succes">Votre test de sortie a bien été remis. Merci.</div>
        <?php endif; ?>

        <?php if (!$ouvert): ?>
            <div class="carte"><p>Le test de sortie n'est pas encore ouvert. Revenez sur cette page au moment indiqué par la commission scientifique.</p></div>

        <?php elseif ($niveau === null): ?>
            <div class="carte"><p>Votre niveau n'est pas encore attribué. Adressez-vous à la commission scientifique.</p></div>

        <?php elseif ($sem['dortoir'] === 'Pépinière'): ?>
            <div class="carte"><p>Le test de sortie concerne les séminaristes classés par niveau.</p></div>

        <?php elseif ($tentative && $tentative['soumis_at']): ?>
            <div class="carte"><p>Vous avez déjà remis votre test de sortie le <strong><?= e(dateHeureAffiche($tentative['soumis_at'])) ?></strong>. Une seule tentative est autorisée.</p></div>

        <?php elseif (!$tentative): ?>
            <div class="carte">
                <p><strong>30 questions · <?= DUREE_TEST_SORTIE_MINUTES ?> minutes · une seule tentative.</strong></p>
                <ul style="margin:10px 0 18px 20px;line-height:1.7;">
                    <li>Le chrono démarre dès que vous cliquez sur « Commencer ».</li>
                    <li>Vos réponses sont enregistrées au fur et à mesure.</li>
                    <li>À la fin du temps, le test est soumis automatiquement.</li>
                    <li>Votre note n'est pas affichée ici : elle est transmise à l'administration.</li>
                </ul>
                <form method="post" onsubmit="return confirm('Commencer le test maintenant ? Le chrono ne pourra pas être arrêté.');">
                    <input type="hidden" name="_csrf" value="<?= e(csrfJeton()) ?>">
                    <input type="hidden" name="action" value="commencer">
                    <button type="submit" class="btn btn-or btn-block">Commencer le test</button>
                </form>
            </div>

        <?php else:
            $questions = testSortieQuestions($pdo, $tentative['niveau']);
            $saisies = [];
            $st = $pdo->prepare("SELECT question_id, reponse FROM reponses_sortie WHERE tentative_id = ?");
            $st->execute([$tentative['id']]);
            foreach ($st->fetchAll() as $r) { $saisies[(int)$r['question_id']] = $r['reponse']; }
            $restant = max(0, strtotime($tentative['debut']) + DUREE_TEST_SORTIE_MINUTES * 60 - time());
            $themePrecedent = null;
        ?>
            <div id="sortie-timer" class="timer-box" data-seconds="<?= $restant ?>">Temps restant : <?= floor($restant / 60) ?>:<?= str_pad($restant % 60, 2, '0', STR_PAD_LEFT) ?></div>

            <form method="post" id="sortie-form">
                <input type="hidden" name="_csrf" value="<?= e(csrfJeton()) ?>">
                <input type="hidden" name="action" value="soumettre" id="sortie-action">
                <?php foreach ($questions as $q):
                    if ($q['theme'] !== $themePrecedent): $themePrecedent = $q['theme']; ?>
                        <h3 style="margin:26px 0 8px;color:var(--vert-fonce,#0F4D26);"><?= e($q['theme']) ?></h3>
                    <?php endif; ?>
                    <div class="carte question-card">
                        <span class="categorie"><?= e(number_format((float)$q['pts'], 2, ',', '')) ?> pt<?= (float)$q['pts'] > 1 ? 's' : '' ?></span>
                        <h3>Q<?= (int)$q['ordre'] ?>. <?= e($q['enonce']) ?></h3>
                        <?php foreach (['A', 'B', 'C', 'D'] as $lettre): ?>
                            <label class="option-item"><input type="radio" name="q<?= (int)$q['id'] ?>" value="<?= $lettre ?>" data-qid="<?= (int)$q['id'] ?>" <?= ($saisies[(int)$q['id']] ?? null) === $lettre ? 'checked' : '' ?>> <?= e($lettre) ?>) <?= e($q['option_' . strtolower($lettre)]) ?></label>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
                <button type="submit" class="btn btn-primaire btn-block" id="sortie-envoi">Soumettre mon test</button>
            </form>

            <script>
            (function () {
                var form = document.getElementById('sortie-form');
                var action = document.getElementById('sortie-action');
                var timer = document.getElementById('sortie-timer');
                var fin = Date.now() + parseInt(timer.dataset.seconds, 10) * 1000;
                var soumis = false;
                function majTimer() {
                    var s = Math.max(0, Math.round((fin - Date.now()) / 1000));
                    timer.textContent = 'Temps restant : ' + Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
                    if (s <= 0 && !soumis) { soumis = true; action.value = 'soumettre'; form.submit(); }
                }
                setInterval(majTimer, 1000); majTimer();
                form.addEventListener('submit', function (ev) {
                    if (soumis) return;
                    var total = form.querySelectorAll('.question-card').length;
                    var repondues = form.querySelectorAll('input[type=radio]:checked').length;
                    if (repondues < total && !confirm('Il vous reste ' + (total - repondues) + ' question(s) sans réponse. Soumettre quand même ?')) { ev.preventDefault(); return; }
                    soumis = true;
                });
                // Enregistrement au fil de l'eau : chaque réponse est sauvegardée immédiatement
                form.addEventListener('change', function (ev) {
                    if (!ev.target.matches('input[type=radio]')) return;
                    var data = new URLSearchParams();
                    data.append('_csrf', form.querySelector('input[name=_csrf]').value);
                    data.append('action', 'repondre');
                    data.append('ajax', '1');
                    data.append('question_id', ev.target.dataset.qid);
                    data.append('reponse', ev.target.value);
                    fetch(window.location.pathname, { method: 'POST', body: data, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (j) { if (j && j.expire) { soumis = true; location.reload(); } })
                        .catch(function () {});
                });
            })();
            </script>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
