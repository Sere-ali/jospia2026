<?php
if (session_status() === PHP_SESSION_NONE) {
    // Cookie de session : inaccessible au JavaScript, envoyé seulement au même site, HTTPS quand il est disponible
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'secure' => $https, 'samesite' => 'Lax']);
    session_start();
}

function estConnecte() {
    return isset($_SESSION['compte_id']);
}

function utilisateurCourant() {
    static $rafraichi = false;
    // Le rôle et le nom sont relus en base : si un administrateur change le rôle d'un compte,
    // sa page s'adapte immédiatement, sans reconnexion.
    if (!$rafraichi && !empty($_SESSION['compte']['id']) && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $rafraichi = true;
        try {
            $st = $GLOBALS['pdo']->prepare("SELECT role, identifiant, nom_affiche FROM comptes WHERE id = ?");
            $st->execute([(int)$_SESSION['compte']['id']]);
            if ($r = $st->fetch()) {
                foreach (['role', 'identifiant', 'nom_affiche'] as $k) { if (isset($r[$k])) $_SESSION['compte'][$k] = $r[$k]; }
            }
        } catch (Throwable $e) { /* base indisponible : on garde la session */ }
    }
    return $_SESSION['compte'] ?? null;
}

/** Chemin interne sûr (ex. /espace/sortie) pour revenir là après connexion, ou '' sinon. */
function cheminApresConnexion($chemin) {
    $chemin = (string)$chemin;
    if ($chemin === '' || $chemin[0] !== '/' || strpos($chemin, '//') === 0 || strpos($chemin, '\\') !== false || preg_match('/[\x00-\x1F]/', $chemin)) return '';
    return $chemin;
}

function exigerConnexion() {
    if (!estConnecte()) {
        $ou = (string)($_SERVER['REQUEST_URI'] ?? '');
        if (BASE_URL !== '' && strpos($ou, BASE_URL . '/') === 0) $ou = substr($ou, strlen(BASE_URL)); // redirect() rajoute BASE_URL
        $ou = cheminApresConnexion($ou);
        redirect('/login' . ($ou !== '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? '?suite=' . urlencode($ou) : ''));
    }
    
    // Si l'utilisateur est un séminariste, on bloque l'accès aux pages protégées tant que son paiement n'est pas validé
    $u = utilisateurCourant();
    if ($u && $u['role'] === 'seminariste') {
        // Ne pas bloquer s'il est déjà sur la page de paiement ou de logout
        $currentPage = basename($_SERVER['PHP_SELF']);
        if (!in_array($currentPage, ['paiement.php', 'logout.php', 'fiche.php', 'quiz.php'])) { // le test d'entrée reste accessible avant la validation du paiement
            global $pdo;
            if (isset($pdo)) {
                $stmt = $pdo->prepare("SELECT statut FROM paiements WHERE seminariste_id = ? ORDER BY created_at DESC LIMIT 1");
                $stmt->execute([$u['seminariste_id']]);
                $paiement = $stmt->fetch();
                
                if (!$paiement || $paiement['statut'] !== 'validé') {
                    redirect('/paiement');
                }
            }
        }
    }
}

function exigerRole(array $rolesAutorises) {
    exigerConnexion();
    $u = utilisateurCourant();
    if (!in_array($u['role'], $rolesAutorises, true)) {
        http_response_code(403);
        die('<div style="font-family:sans-serif;padding:40px;text-align:center;color:#8a1f1f;">
                <h2>Accès refusé</h2>
                <p>Vous n\'avez pas les droits nécessaires pour accéder à cette page.</p>
                <a href="' . BASE_URL . '/index">Retour à l\'accueil</a>
             </div>');
    }
}

/** Comité managérial : administrateurs et comptes MG / MGA. */
function estComiteManagerial() {
    $u = utilisateurCourant();
    return $u && in_array($u['role'], ['admin', 'superadmin', 'mg'], true);
}

function estAdmin() {
    $u = utilisateurCourant();
    return $u && in_array($u['role'], ['admin', 'superadmin'], true);
}

/** Super administrateur principal = le plus ancien compte Super Administrateur : il gère les autres super administrateurs qu'il a nommés. */
function estSuperAdminPrincipal() {
    static $cache = null;
    if ($cache !== null) return $cache;
    $u = utilisateurCourant();
    if (!$u || $u['role'] !== 'superadmin') return $cache = false;
    global $pdo;
    try { return $cache = ((int)$pdo->query("SELECT MIN(id) FROM comptes WHERE role = 'superadmin'")->fetchColumn() === (int)$u['id']); }
    catch (Throwable $e) { return $cache = false; }
}

function estSuperAdmin() {
    $u = utilisateurCourant();
    return $u && $u['role'] === 'superadmin';
}

/** Accès à la validation des paiements et au scanner de reçus (commission Finance, admins). */
function estFinance() {
    $u = utilisateurCourant();
    return $u && in_array($u['role'], ['finance', 'admin', 'superadmin'], true);
}

/** Commission sécurité : gestion des visiteurs (uniquement les membres de la commission SÉCURITÉ et le super admin). */
function estSecurite() {
    static $cache = null;
    if ($cache !== null) return $cache;
    $u = utilisateurCourant();
    if (!$u) return $cache = false;
    if (in_array($u['role'], ['superadmin', 'securite'], true)) return $cache = true;
    if ($u['role'] === 'membre' && !empty($u['membre_id'])) {
        global $pdo;
        $st = $pdo->prepare("SELECT commission FROM membres_commission WHERE id = ?");
        $st->execute([$u['membre_id']]);
        $c = mb_strtoupper(strtr((string)$st->fetchColumn(), ['É' => 'E', 'È' => 'E', 'é' => 'E', 'è' => 'E']), 'UTF-8');
        return $cache = (trim($c) === 'SECURITE');
    }
    return $cache = false;
}

function exigerSecurite() {
    exigerConnexion();
    if (!estSecurite()) {
        http_response_code(403);
        die('<div style="font-family:sans-serif;padding:40px;text-align:center;color:#8a1f1f;"><h2>Accès refusé</h2><p>Cette page est réservée à la commission Sécurité.</p><a href="' . BASE_URL . '/index">Retour à l\'accueil</a></div>');
    }
}

/** Commission protocole : enregistrement des officiels (rôle « protocole », super admin, membres de la commission PROTOCOLE). */
function estProtocole() {
    static $cache = null;
    if ($cache !== null) return $cache;
    $u = utilisateurCourant();
    if (!$u) return $cache = false;
    if (in_array($u['role'], ['superadmin', 'protocole'], true)) return $cache = true;
    if ($u['role'] === 'membre' && !empty($u['membre_id'])) {
        global $pdo;
        $st = $pdo->prepare("SELECT commission FROM membres_commission WHERE id = ?");
        $st->execute([$u['membre_id']]);
        return $cache = (trim(mb_strtoupper((string)$st->fetchColumn(), 'UTF-8')) === 'PROTOCOLE');
    }
    return $cache = false;
}

function exigerProtocole() {
    exigerConnexion();
    if (!estProtocole()) {
        http_response_code(403);
        die('<div style="font-family:sans-serif;padding:40px;text-align:center;color:#8a1f1f;"><h2>Accès refusé</h2><p>Cette page est réservée à la commission Protocole.</p><a href="' . BASE_URL . '/index">Retour à l\'accueil</a></div>');
    }
}

/** Commission logistique : matériel, salles et bancs (rôle « logistique », administrateurs, membres de la commission LOGISTIQUE). */
function estLogistique() {
    static $cache = null;
    if ($cache !== null) return $cache;
    $u = utilisateurCourant();
    if (!$u) return $cache = false;
    if (in_array($u['role'], ['superadmin', 'admin', 'logistique'], true)) return $cache = true;
    if ($u['role'] === 'membre' && !empty($u['membre_id'])) {
        global $pdo;
        $st = $pdo->prepare("SELECT commission FROM membres_commission WHERE id = ?");
        $st->execute([$u['membre_id']]);
        return $cache = (trim(mb_strtoupper((string)$st->fetchColumn(), 'UTF-8')) === 'LOGISTIQUE');
    }
    return $cache = false;
}

function exigerLogistique() {
    exigerConnexion();
    if (!estLogistique()) {
        http_response_code(403);
        die('<div style="font-family:sans-serif;padding:40px;text-align:center;color:#8a1f1f;"><h2>Accès refusé</h2><p>Cette page est réservée à la commission Logistique.</p><a href="' . BASE_URL . '/index">Retour à l’accueil</a></div>');
    }
}

/** Commission scientifique : notes, bulletins, matières, questions et quiz (rôle « scientifique », super admin). */
function estScientifique() {
    $u = utilisateurCourant();
    return $u && in_array($u['role'], ['scientifique', 'superadmin'], true);
}

/* ==========================================================================
 * Sécurité : en-têtes HTTP, jeton anti-CSRF, limitation des tentatives
 * ========================================================================== */

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN', true);
    header('Referrer-Policy: strict-origin-when-cross-origin', true);
    header('X-Content-Type-Options: nosniff', true);
    header("Content-Security-Policy: frame-ancestors 'self'", true);
}

/** Jeton anti-CSRF lié à la session (créé une seule fois par session). */
function csrfJeton() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Pour les actions déclenchées par un lien (GET) : le jeton CSRF doit figurer dans l'adresse. */
function csrfGetValide() {
    $recu = $_GET['_csrf'] ?? '';
    return is_string($recu) && $recu !== '' && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $recu);
}

/** Refuse toute requête POST dont le jeton ne correspond pas à la session. */
function csrfVerifier() {
    if (PHP_SAPI === 'cli' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }
    $recu = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($recu) || $recu === '' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $recu)) {
        http_response_code(403);
        die('<div style="font-family:sans-serif;padding:40px;text-align:center;color:#8a1f1f;"><h2>Formulaire expiré</h2><p>Votre session a expiré ou la page a été rechargée. Rafraîchissez la page et réessayez.</p><a href="javascript:history.back()">Retour</a></div>');
    }
}

// Ajoute automatiquement le jeton à chaque formulaire POST des pages HTML
if (PHP_SAPI !== 'cli') {
    $jetonPage = htmlspecialchars(csrfJeton(), ENT_QUOTES, 'UTF-8');
    ob_start(function ($tampon) use ($jetonPage) {
        if (stripos($tampon, '<form') === false) {
            return $tampon;
        }
        return preg_replace(
            '/(<form\b[^>]*\bmethod\s*=\s*["\']?post["\']?[^>]*>)/i',
            '$1<input type="hidden" name="_csrf" value="' . $jetonPage . '">',
            $tampon
        );
    });
    csrfVerifier();
}

/* ---- Limitation des tentatives (connexion, suivi de paiement) ---- */

function tentativesPreparer($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS tentatives_connexion (cle VARCHAR(190) PRIMARY KEY, echecs INT NOT NULL DEFAULT 0, bloque_jusqua DATETIME NULL) ENGINE=InnoDB");
}

/** Vrai si la clé est bloquée en ce moment. */
function tentativeBloquee($pdo, $cle) {
    $st = $pdo->prepare("SELECT bloque_jusqua FROM tentatives_connexion WHERE cle = ?");
    $st->execute([$cle]);
    $jusqua = $st->fetchColumn();
    return $jusqua && strtotime($jusqua) > time();
}

/** Enregistre un échec ; au bout de $max échecs, bloque la clé $minutes minutes. */
function tentativeEchec($pdo, $cle, $max = 5, $minutes = 15) {
    $pdo->prepare("INSERT INTO tentatives_connexion (cle, echecs) VALUES (?, 1) ON DUPLICATE KEY UPDATE echecs = echecs + 1")->execute([$cle]);
    $st = $pdo->prepare("SELECT echecs FROM tentatives_connexion WHERE cle = ?");
    $st->execute([$cle]);
    if ((int)$st->fetchColumn() >= $max) {
        $jusqua = date('Y-m-d H:i:s', time() + $minutes * 60);
        $pdo->prepare("UPDATE tentatives_connexion SET echecs = 0, bloque_jusqua = ? WHERE cle = ?")->execute([$jusqua, $cle]);
    }
}

/** Efface les échecs après une réussite. */
function tentativesEffacer($pdo, $cle) {
    $pdo->prepare("DELETE FROM tentatives_connexion WHERE cle = ?")->execute([$cle]);
}
