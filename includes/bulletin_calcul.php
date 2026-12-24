<?php
/**
 * Calcul du bulletin, partagé par l'affichage web et le PDF.
 * - Lignes : Test d'entrée (note /20, coefficient réglable dans Paramètres) puis les matières
 *   (note sur leur barème, coefficient réglable dans Matières).
 * - Moyenne générale = Σ(note ramenée sur 20 × coefficient) ÷ Σ(coefficients des matières notées).
 * - Rang = place parmi tous les séminaristes ayant une moyenne, du meilleur au moins bon.
 */

function bulletinPreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    try {
        if (!$pdo->query("SHOW COLUMNS FROM matieres LIKE 'coef'")->fetch()) {
            $pdo->exec("ALTER TABLE matieres ADD COLUMN coef DECIMAL(5,2) NOT NULL DEFAULT 1");
        }
        if (!$pdo->query("SHOW COLUMNS FROM matieres LIKE 'au_bulletin'")->fetch()) {
            $pdo->exec("ALTER TABLE matieres ADD COLUMN au_bulletin TINYINT NOT NULL DEFAULT 1");
            // Matières de la maquette : ajoutées une seule fois, si elles n'existent pas encore
            foreach ([['Test de sortie', 2, 1], ['Conduite', 1, 2]] as [$nom, $coef, $ordre]) {
                $existe = $pdo->prepare("SELECT COUNT(*) FROM matieres WHERE nom = ?");
                $existe->execute([$nom]);
                if (!$existe->fetchColumn()) {
                    $pdo->prepare("INSERT INTO matieres (nom, note_max, coef, ordre, au_bulletin) VALUES (?, 20, ?, ?, 1)")->execute([$nom, $coef, $ordre]);
                }
            }
        }
    } catch (Throwable $e) { error_log('Migration bulletin : ' . $e->getMessage()); }
}

function bulletinCoef($valeur, $defaut = 1.0) {
    $c = (float)str_replace(',', '.', (string)$valeur);
    return $c > 0 ? $c : $defaut;
}

/** Lignes du bulletin d'un séminariste. $s = ligne de la table seminaristes (avec note_test). */
function bulletinLignes(PDO $pdo, array $s) {
    bulletinPreparer($pdo);
    $lignes = [[
        'nom' => "Test d'entrée",
        'note' => $s['note_test'] !== null ? (float)$s['note_test'] : null,
        'max' => 20.0,
        'coef' => bulletinCoef(parametre('coef_test_entree', '1')),
    ]];
    $st = $pdo->prepare("SELECT m.nom, m.note_max, m.coef, n.note FROM matieres m LEFT JOIN notes n ON n.matiere_id = m.id AND n.seminariste_id = ? WHERE m.au_bulletin = 1 ORDER BY m.ordre, m.nom");
    $st->execute([(int)$s['id']]);
    foreach ($st->fetchAll() as $l) {
        $lignes[] = [
            'nom' => $l['nom'],
            'note' => $l['note'] !== null ? (float)$l['note'] : null,
            'max' => (float)$l['note_max'],
            'coef' => bulletinCoef($l['coef']),
        ];
    }
    foreach ($lignes as &$l) {
        $l['sur20'] = ($l['note'] !== null && $l['max'] > 0) ? $l['note'] / $l['max'] * 20 : null;
        $l['produit'] = $l['sur20'] !== null ? $l['sur20'] * $l['coef'] : null;
    }
    unset($l);
    return $lignes;
}

/** Moyenne générale (sur 20) d'un bulletin, ou null si aucune note. */
function bulletinMoyenne(array $lignes) {
    $somme = 0.0; $coefs = 0.0;
    foreach ($lignes as $l) {
        if ($l['produit'] !== null) { $somme += $l['produit']; $coefs += $l['coef']; }
    }
    return $coefs > 0 ? round($somme / $coefs, 2) : null;
}

/** Moyennes de tous les séminaristes, par id (une seule requête, mise en cache pour la page). */
function bulletinMoyennesTous(PDO $pdo) {
    static $cache = null;
    if ($cache !== null) return $cache;
    bulletinPreparer($pdo);
    $cache = [];
    $matieres = $pdo->query("SELECT id, note_max, coef FROM matieres WHERE au_bulletin = 1")->fetchAll();
    $notes = [];
    foreach ($pdo->query("SELECT seminariste_id, matiere_id, note FROM notes WHERE note IS NOT NULL")->fetchAll() as $n) {
        $notes[$n['seminariste_id']][$n['matiere_id']] = (float)$n['note'];
    }
    $coefMat = []; foreach ($matieres as $m) { $coefMat[$m['id']] = $m; }
    $coefE = bulletinCoef(parametre('coef_test_entree', '1'));
    foreach ($pdo->query("SELECT id, note_test FROM seminaristes")->fetchAll() as $s) {
        $somme = 0.0; $coefs = 0.0;
        if ($s['note_test'] !== null) { $somme += (float)$s['note_test'] * $coefE; $coefs += $coefE; }
        foreach ($coefMat as $mid => $m) {
            if (isset($notes[$s['id']][$mid]) && (float)$m['note_max'] > 0) {
                $somme += $notes[$s['id']][$mid] / (float)$m['note_max'] * 20 * bulletinCoef($m['coef']);
                $coefs += bulletinCoef($m['coef']);
            }
        }
        $cache[(int)$s['id']] = $coefs > 0 ? round($somme / $coefs, 2) : null;
    }
    return $cache;
}

/** Rang (1 = meilleur) et nombre de séminaristes classés. */
function bulletinRang(PDO $pdo, $seminaristeId, $moyenne) {
    if ($moyenne === null) return [null, null];
    $toutes = array_filter(bulletinMoyennesTous($pdo), fn($m) => $m !== null);
    $rang = 1 + count(array_filter($toutes, fn($m) => $m > $moyenne));
    return [$rang, count($toutes)];
}
