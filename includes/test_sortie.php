<?php
/**
 * Test de sortie en ligne : 30 questions par niveau (Iqra, Ilm, Basira, Hikma), noté sur 20.
 * Une seule tentative par séminariste, 8 minutes, réponses enregistrées au fil de l'eau.
 * Les séminaristes ne voient pas leur note : seuls l'administration et la commission scientifique la consultent.
 */

const DUREE_TEST_SORTIE_MINUTES = 8;
const TOLERANCE_TEST_SORTIE_SECONDES = 30;

/** Bonus ajouté à la note du test de sortie de tous les séminaristes (plafonné à 20). */
const BONUS_TEST_SORTIE = 4;

/** Note du test de sortie telle qu'affichée et utilisée dans le bulletin (note remise + bonus, max 20). */
function testSortieNoteAjustee($note) {
    if ($note === null || $note === '') return null;
    return round(min(20, (float)$note + BONUS_TEST_SORTIE), 2);
}

/** Ramène le niveau d'un séminariste (IQRA, ILM, BASĪRA, HIKMA, avec ou sans accents) à l'un des quatre niveaux du test de sortie. */
function testSortieNiveauDuSeminariste($libelle) {
    $n = strtr(mb_strtoupper(trim((string)$libelle), 'UTF-8'), ['Ī' => 'I', 'Î' => 'I', 'Â' => 'A', 'Ā' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ô' => 'O']);
    $correspondances = ['IQRA' => 'IQRA', 'ILM' => 'ILM', 'BASIRA' => 'BASĪRA', 'HIKMA' => 'HIKMA'];
    return $correspondances[$n] ?? null;
}

/** Crée les tables du test de sortie et charge la banque des 120 questions (une seule fois). */
function testSortiePreparer(PDO $pdo) {
    static $fait = false;
    if ($fait) return;
    $fait = true;
    $pdo->exec("CREATE TABLE IF NOT EXISTS questions_sortie (
        id INT AUTO_INCREMENT PRIMARY KEY,
        niveau VARCHAR(20) NOT NULL,
        ordre INT NOT NULL,
        theme VARCHAR(150) NOT NULL DEFAULT '',
        enonce TEXT NOT NULL,
        option_a VARCHAR(500) NOT NULL,
        option_b VARCHAR(500) NOT NULL,
        option_c VARCHAR(500) NOT NULL,
        option_d VARCHAR(500) NOT NULL,
        pts DECIMAL(4,2) NOT NULL,
        bonne_reponse CHAR(1) NOT NULL,
        KEY idx_niveau_ordre (niveau, ordre)
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS tentatives_sortie (
        id INT AUTO_INCREMENT PRIMARY KEY,
        seminariste_id INT NOT NULL UNIQUE,
        niveau VARCHAR(20) NOT NULL,
        debut DATETIME NOT NULL,
        soumis_at DATETIME NULL,
        note DECIMAL(5,2) NULL,
        FOREIGN KEY (seminariste_id) REFERENCES seminaristes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS reponses_sortie (
        tentative_id INT NOT NULL,
        question_id INT NOT NULL,
        reponse CHAR(1) NULL,
        PRIMARY KEY (tentative_id, question_id),
        FOREIGN KEY (tentative_id) REFERENCES tentatives_sortie(id) ON DELETE CASCADE,
        FOREIGN KEY (question_id) REFERENCES questions_sortie(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");
    if ((int)$pdo->query("SELECT COUNT(*) FROM questions_sortie")->fetchColumn() === 0) {
        $ins = $pdo->prepare("INSERT INTO questions_sortie (niveau, ordre, theme, enonce, option_a, option_b, option_c, option_d, pts, bonne_reponse) VALUES (?,?,?,?,?,?,?,?,?,?)");
        foreach (require __DIR__ . '/questions_sortie_data.php' as $q) {
            $ins->execute([$q['niveau'], $q['ordre'], $q['theme'], $q['enonce'], $q['a'], $q['b'], $q['c'], $q['d'], $q['pts'], $q['bonne']]);
        }
    }
}

/** Le test de sortie est-il ouvert aux séminaristes ? (réglé par l'administration) */
function testSortieOuvert(PDO $pdo) {
    try {
        $st = $pdo->prepare("SELECT valeur FROM parametres WHERE cle = 'test_sortie_ouvert'");
        $st->execute();
        return $st->fetchColumn() === '1';
    } catch (Throwable $e) { return false; }
}

function testSortieDefinirOuvert(PDO $pdo, bool $ouvert) {
    $pdo->prepare("INSERT INTO parametres (cle, valeur) VALUES ('test_sortie_ouvert', ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)")
        ->execute([$ouvert ? '1' : '0']);
}

function testSortieQuestions(PDO $pdo, $niveau) {
    $st = $pdo->prepare("SELECT * FROM questions_sortie WHERE niveau = ? ORDER BY ordre");
    $st->execute([$niveau]);
    return $st->fetchAll();
}

/** Fin de tentative : calcule la note sur 20 à partir des réponses enregistrées, puis verrouille le test. */
function testSortieFinaliser(PDO $pdo, array $tentative) {
    $st = $pdo->prepare("SELECT q.pts, q.bonne_reponse, r.reponse FROM questions_sortie q
        LEFT JOIN reponses_sortie r ON r.question_id = q.id AND r.tentative_id = ?
        WHERE q.niveau = ?");
    $st->execute([$tentative['id'], $tentative['niveau']]);
    $note = 0.0;
    foreach ($st->fetchAll() as $r) {
        if ($r['reponse'] !== null && $r['reponse'] === $r['bonne_reponse']) $note += (float)$r['pts'];
    }
    $note = round(min(20, $note), 2);
    $pdo->prepare("UPDATE tentatives_sortie SET soumis_at = NOW(), note = ? WHERE id = ? AND soumis_at IS NULL")
        ->execute([$note, $tentative['id']]);
    return $note;
}

function testSortieTentative(PDO $pdo, $seminaristeId) {
    $st = $pdo->prepare("SELECT * FROM tentatives_sortie WHERE seminariste_id = ?");
    $st->execute([$seminaristeId]);
    return $st->fetch() ?: null;
}

/** Le temps de la tentative est-il écoulé (durée + tolérance) ? */
function testSortieExpiree(array $tentative) {
    return time() > strtotime($tentative['debut']) + DUREE_TEST_SORTIE_MINUTES * 60 + TOLERANCE_TEST_SORTIE_SECONDES;
}
