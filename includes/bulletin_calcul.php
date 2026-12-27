<?php
require_once __DIR__ . '/test_sortie.php';
/**
 * Calcul du bulletin, partagé par l'affichage web, l'impression et le PDF. Conforme à la maquette officielle :
 * trois lignes seulement, avec leur coefficient :
 *   - Test d'entrée  : note du test d'entrée (sur 20), automatique          — coef 1 (Paramètres)
 *   - Test de sortie : note du test de sortie (sur 20), automatique         — coef 2 (Matières)
 *   - Conduite       : note attribuée par la commission scientifique (sur 20) — coef 1 (Matières)
 * Moyenne générale = Σ(note × coef) ÷ Σ(coef) ; Rang = place parmi les séminaristes ayant une moyenne.
 */

function bulletinPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    try {
        if (!$pdo->query("SHOW COLUMNS FROM seminaristes LIKE 'conduite'")->fetch()) {
            $pdo->exec("ALTER TABLE seminaristes ADD COLUMN conduite DECIMAL(5,2) NULL DEFAULT NULL");
        }
        if (!$pdo->query("SHOW COLUMNS FROM matieres LIKE 'coef'")->fetch()) {
            $pdo->exec("ALTER TABLE matieres ADD COLUMN coef DECIMAL(5,2) NOT NULL DEFAULT 1");
        }
        if (!$pdo->query("SHOW COLUMNS FROM matieres LIKE 'au_bulletin'")->fetch()) {
            $pdo->exec("ALTER TABLE matieres ADD COLUMN au_bulletin TINYINT NOT NULL DEFAULT 1");
        }
        // Test de sortie et Conduite existent comme matières (coefficients réglables) : elles ne sont plus saisies comme notes
        foreach ([['Test de sortie', 2, 1], ['Conduite', 1, 2]] as [$nom, $coef, $ordre]) {
            $existe = $pdo->prepare("SELECT id FROM matieres WHERE nom = ?");
            $existe->execute([$nom]);
            if (!$existe->fetchColumn()) {
                $pdo->prepare("INSERT INTO matieres (nom, note_max, coef, ordre, au_bulletin) VALUES (?, 20, ?, ?, 0)")->execute([$nom, $coef, $ordre]);
            }
        }
        // Les autres matières ne figurent plus sur le bulletin officiel
        $pdo->exec("UPDATE matieres SET au_bulletin = 0 WHERE nom NOT IN ('Test de sortie', 'Conduite')");
    } catch (Throwable $e) { error_log('Migration bulletin : ' . $e->getMessage()); }
}

function bulletinCoef($valeur, $defaut = 1.0) {
    $c = (float)str_replace(',', '.', (string)$valeur);
    return $c > 0 ? $c : $defaut;
}

/** Coefficient d'une ligne du bulletin, réglé dans Matières (ou valeur par défaut). */
function bulletinCoefLigne(PDO $pdo, $nom, $defaut) {
    static $cache = [];
    if (!array_key_exists($nom, $cache)) {
        $st = $pdo->prepare("SELECT coef FROM matieres WHERE nom = ? LIMIT 1");
        $st->execute([$nom]);
        $cache[$nom] = $st->fetchColumn();
    }
    return bulletinCoef($cache[$nom] !== false ? $cache[$nom] : $defaut, $defaut);
}

/** Note du test de sortie (sur 20) d'un séminariste : seulement si le test a été remis. */
function bulletinNoteSortie(PDO $pdo, $seminaristeId) {
    $st = $pdo->prepare("SELECT note FROM tentatives_sortie WHERE seminariste_id = ? AND soumis_at IS NOT NULL");
    $st->execute([(int)$seminaristeId]);
    $n = $st->fetchColumn();
    return ($n === false || $n === null) ? null : testSortieNoteAjustee((float)$n);
}

/** Lignes du bulletin d'un séminariste (trois lignes de la maquette). $s = ligne de la table seminaristes. */
function bulletinLignes(PDO $pdo, array $s) {
    bulletinPreparer($pdo);
    $st = $pdo->prepare("SELECT note_test, conduite FROM seminaristes WHERE id = ?");
    $st->execute([(int)$s['id']]);
    $donnees = $st->fetch() ?: [];
    $noteEntree = isset($donnees['note_test']) && $donnees['note_test'] !== null ? (float)$donnees['note_test'] : null;
    $noteConduite = isset($donnees['conduite']) && $donnees['conduite'] !== null ? (float)$donnees['conduite'] : null;
    $noteSortie = bulletinNoteSortie($pdo, $s['id']);

    $lignes = [
        ['nom' => "Test d'entrée", 'note' => $noteEntree, 'max' => 20.0, 'coef' => bulletinCoef(parametre('coef_test_entree', '1'))],
        ['nom' => 'Test de sortie', 'note' => $noteSortie, 'max' => 20.0, 'coef' => bulletinCoefLigne($pdo, 'Test de sortie', 2)],
        ['nom' => 'Conduite', 'note' => $noteConduite, 'max' => 20.0, 'coef' => bulletinCoefLigne($pdo, 'Conduite', 1)],
    ];
    foreach ($lignes as &$l) {
        $l['sur20'] = ($l['note'] !== null && $l['max'] > 0) ? $l['note'] / $l['max'] * 20 : null;
        $l['produit'] = $l['sur20'] !== null ? $l['sur20'] * $l['coef'] : null;
    }
    unset($l);
    return $lignes;
}

/** Moyenne générale (sur 20) d'un bulletin, ou null si aucune note. */
function bulletinMoyenne(array $lignes) {
    // Division toujours par le total des coefficients des 3 lignes ; une note manquante compte pour 0.
    $somme = 0.0; $coefTotal = 0.0; $auMoinsUne = false;
    foreach ($lignes as $l) {
        $coefTotal += $l['coef'];
        if ($l['produit'] !== null) { $somme += $l['produit']; $auMoinsUne = true; }
    }
    return ($auMoinsUne && $coefTotal > 0) ? round($somme / $coefTotal, 2) : null;
}

/** Moyennes de tous les séminaristes, par id (calcul en lot, mis en cache pour la page). */
function bulletinMoyennesTous(PDO $pdo) {
    static $cache = null;
    if ($cache !== null) return $cache;
    bulletinPreparer($pdo);
    $cache = [];
    $coefE = bulletinCoef(parametre('coef_test_entree', '1'));
    $coefS = bulletinCoefLigne($pdo, 'Test de sortie', 2);
    $coefC = bulletinCoefLigne($pdo, 'Conduite', 1);
    $sorties = [];
    foreach ($pdo->query("SELECT seminariste_id, note FROM tentatives_sortie WHERE soumis_at IS NOT NULL AND note IS NOT NULL")->fetchAll() as $t) {
        $sorties[(int)$t['seminariste_id']] = testSortieNoteAjustee((float)$t['note']);
    }
    $coefTotal = $coefE + $coefS + $coefC; // toujours le total des 3 lignes, note manquante = 0
    foreach ($pdo->query("SELECT id, note_test, conduite FROM seminaristes")->fetchAll() as $s) {
        $id = (int)$s['id'];
        $somme = 0.0; $auMoinsUne = false;
        if ($s['note_test'] !== null) { $somme += (float)$s['note_test'] * $coefE; $auMoinsUne = true; }
        if (isset($sorties[$id])) { $somme += $sorties[$id] * $coefS; $auMoinsUne = true; }
        if ($s['conduite'] !== null) { $somme += (float)$s['conduite'] * $coefC; $auMoinsUne = true; }
        $cache[$id] = ($auMoinsUne && $coefTotal > 0) ? round($somme / $coefTotal, 2) : null;
    }
    return $cache;
}

/** Rang (1 = meilleur) et nombre de séminaristes classés, parmi ceux du même niveau et du même genre. */
function bulletinRang(PDO $pdo, $seminaristeId, $moyenne) {
    if ($moyenne === null) return [null, null];
    $st = $pdo->prepare("SELECT niveau_affecte, genre FROM seminaristes WHERE id = ?");
    $st->execute([(int)$seminaristeId]);
    $moi = $st->fetch();
    if (!$moi || empty($moi['niveau_affecte'])) return [null, null];
    $moyennes = bulletinMoyennesTous($pdo);
    $groupe = [];
    foreach ($pdo->query("SELECT id, niveau_affecte, genre FROM seminaristes")->fetchAll() as $p) {
        if ($p['niveau_affecte'] !== $moi['niveau_affecte'] || (string)$p['genre'] !== (string)$moi['genre']) continue;
        if (isset($moyennes[(int)$p['id']]) && $moyennes[(int)$p['id']] !== null) $groupe[] = $moyennes[(int)$p['id']];
    }
    $rang = 1 + count(array_filter($groupe, fn($m) => $m > $moyenne));
    return [$rang, count($groupe)];
}

/**
 * Ordre de mérite des bulletins : niveau (ordre des niveaux), puis genre (frères, puis sœurs),
 * puis moyenne générale décroissante (sans moyenne à la fin), puis nom.
 */
function bulletinTrierMerite(PDO $pdo, array $lignes) {
    $moyennes = bulletinMoyennesTous($pdo);
    $ordreNiveaux = array_flip(listeNiveaux());
    usort($lignes, function ($a, $b) use ($moyennes, $ordreNiveaux) {
        $na = $ordreNiveaux[$a['niveau_affecte'] ?? ''] ?? 99;
        $nb = $ordreNiveaux[$b['niveau_affecte'] ?? ''] ?? 99;
        if ($na !== $nb) return $na <=> $nb;
        $ga = stripos((string)$a['genre'], 'f') === 0 ? 1 : 0;
        $gb = stripos((string)$b['genre'], 'f') === 0 ? 1 : 0;
        if ($ga !== $gb) return $ga <=> $gb;
        $ma = $moyennes[(int)$a['id']] ?? null;
        $mb = $moyennes[(int)$b['id']] ?? null;
        if ($ma === null && $mb !== null) return 1;
        if ($mb === null && $ma !== null) return -1;
        if ($ma !== null && $ma !== $mb) return $mb <=> $ma;
        return strcmp((string)$a['nom_prenoms'], (string)$b['nom_prenoms']);
    });
    return $lignes;
}
