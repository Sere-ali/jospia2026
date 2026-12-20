<?php
/**
 * JOSPIA 2026 - Connexion à la base de données
 *
 * - Sur WampServer/XAMPP/InfinityFree : modifiez simplement les 4 valeurs
 *   ci-dessous par défaut (getenv() renverra false, donc la valeur de
 *   repli après "?:" sera utilisée).
 * - Sur Render (Docker) : ne modifiez rien ici, définissez plutôt les
 *   variables d'environnement DB_HOST / DB_NAME / DB_USER / DB_PASS
 *   dans le tableau de bord Render (onglet "Environment"). C'est plus
 *   sûr : vos identifiants ne sont jamais écrits dans le code.
 */
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'jospia2026');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_PORT', getenv('DB_PORT') ?: '3306'); // Aiven/Clever Cloud utilisent souvent un port non-standard
define('DB_SSL_CA', getenv('DB_SSL_CA') ?: ''); // chemin vers le certificat CA fourni par l'hébergeur (si connexion chiffrée exigée)

// Nom / thème de l'événement (facile à changer chaque année)
define('EVENT_NAME', 'JOSPIA 2026');
// Lieu du séminaire
define('EVENT_LIEU', 'Collège Privé Technique Professionnel La Perruche, Anyama');
define('EVENT_FULL', "Journées Spirituelles Islamiques d'Anyama 2026");

// Dates de l'édition, affichées sur le badge des séminaristes
define('EVENT_JOUR_DEBUT', '22');
define('EVENT_JOUR_FIN', '28');
define('EVENT_MOIS_ANNEE', 'DÉCEMBRE 2026');

/**
 * BASE_URL - détecté automatiquement, quel que soit le nom/emplacement du
 * dossier du site (racine du serveur, /jospia2026/, /monsite/, etc.).
 * C'est ce qui évite les liens et le CSS cassés sur WampServer/XAMPP
 * quand le site n'est pas à la racine de "www"/"htdocs".
 */
$racineProjet = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$racineServeur = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'])) : false;
$baseDetectee = '';
if ($racineProjet && $racineServeur && strpos($racineProjet, $racineServeur) === 0) {
    $baseDetectee = substr($racineProjet, strlen($racineServeur));
}
define('BASE_URL', rtrim($baseDetectee, '/'));

try {
    $optionsPdo = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_PERSISTENT => true,   // réutilise les connexions MySQL entre les requêtes (charge élevée)
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if (DB_SSL_CA !== '' && file_exists(DB_SSL_CA)) {
        $optionsPdo[PDO::MYSQL_ATTR_SSL_CA] = DB_SSL_CA;
        // Certains hébergeurs (ex. Aiven) utilisent un certificat dont le nom
        // d'hôte ne correspond pas toujours exactement : on garde la
        // vérification stricte activée par défaut pour la sécurité, mais
        // elle peut être désactivée via DB_SSL_VERIFY=0 si besoin en dépannage.
        if (getenv('DB_SSL_VERIFY') === '0') {
            $optionsPdo[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        }
    }
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        $optionsPdo
    );
} catch (PDOException $e) {
    die("Erreur de connexion à la base de données. Vérifiez config/db et que MySQL est démarré. (" . $e->getMessage() . ")");
}

// Paramètres modifiables par le super administrateur (page « Paramètres du site »), stockés en base.
// Valeurs par défaut = anciennes constantes.
$JOS_PARAMS = [];
try {
    foreach ($pdo->query("SELECT cle, valeur FROM parametres")->fetchAll() as $__p) { $JOS_PARAMS[$__p['cle']] = $__p['valeur']; }
} catch (Throwable $e) { /* table absente au tout premier démarrage : valeurs par défaut */ }

// Commission PROTOCOLE : ajoutée une seule fois à la liste des commissions si elle manque (renommable ensuite dans « Noms des commissions »).
try {
    if (!isset($JOS_PARAMS['commission_protocole_v1'])) {
        $__l = trim((string)($JOS_PARAMS['liste_commissions'] ?? ''));
        $__i = $pdo->prepare("INSERT INTO parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)");
        if ($__l !== '') {
            $__tab = array_values(array_filter(array_map('trim', preg_split('/\R/u', $__l)), 'strlen'));
            $__existe = false;
            foreach ($__tab as $__c) { if (mb_strtoupper($__c, 'UTF-8') === 'PROTOCOLE') { $__existe = true; } }
            if (!$__existe) { $__tab[] = 'PROTOCOLE'; $__i->execute(['liste_commissions', implode("\n", $__tab)]); $JOS_PARAMS['liste_commissions'] = implode("\n", $__tab); }
        }
        $__i->execute(['commission_protocole_v1', '1']);
    }
} catch (Throwable $e) { /* table absente au premier démarrage */ }
// Frais de participation : passés à 5000 FCFA (une seule fois ; modifiables ensuite dans « Paramètres du site »).
try {
    if (!isset($JOS_PARAMS['frais_5000_v1'])) {
        $__i = $pdo->prepare("INSERT INTO parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)");
        $__i->execute(['frais_participation', '5000']); $__i->execute(['frais_5000_v1', '1']);
        $JOS_PARAMS['frais_participation'] = '5000';
    }
} catch (Throwable $e) { /* table absente au premier démarrage */ }
// Test d'entrée : 20 questions en 15 minutes (une seule fois ; modifiable ensuite dans « Paramètres du site »).
try {
    if (!isset($JOS_PARAMS['test_15min_v1'])) {
        $__i = $pdo->prepare("INSERT INTO parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)");
        $__i->execute(['duree_test_minutes', '15']); $__i->execute(['test_15min_v1', '1']);
        $JOS_PARAMS['duree_test_minutes'] = '15';
    }
} catch (Throwable $e) { /* table absente au premier démarrage */ }
// Pépinière : seuil porté à 10 ans inclus (une seule fois ; modifiable ensuite dans « Paramètres du site »).
// Les séminaristes de 10 ans ou moins déjà placés dans un dortoir passent en Pépinière et libèrent leur place.
try {
    if (!isset($JOS_PARAMS['pepiniere_10_v1'])) {
        $__s = $pdo->query("SELECT id, dortoir, test_complete, niveau_affecte FROM seminaristes WHERE age <= 10 AND (dortoir IS NULL OR dortoir <> 'Pépinière')");
        foreach ($__s->fetchAll() as $__r) {
            if ($__r['dortoir']) { $pdo->prepare("UPDATE dortoirs SET occupation = GREATEST(occupation - 1, 0) WHERE nom = ?")->execute([$__r['dortoir']]); }
            $__niveau = $__r['test_complete'] ? $__r['niveau_affecte'] : 'Pépinière';
            $pdo->prepare("UPDATE seminaristes SET dortoir = 'Pépinière', niveau_affecte = ? WHERE id = ?")->execute([$__niveau, $__r['id']]);
        }
        $__i = $pdo->prepare("INSERT INTO parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)");
        $__i->execute(['age_pepiniere', '10']); $__i->execute(['pepiniere_10_v1', '1']);
        $JOS_PARAMS['age_pepiniere'] = '10';
    }
} catch (Throwable $e) { /* table absente au premier démarrage */ }
// Nom complet de la commission Logistique : « Logistique, Transport et Hébergement » (une seule fois).
// Met à jour la ligne LOGISTIQUE enregistrée dans « Paramètres du site », si elle existe.
try {
    if (!isset($JOS_PARAMS['logistique_hebergement_v1'])) {
        $__n = $pdo->query("SELECT valeur FROM parametres WHERE cle = 'noms_commissions'")->fetchColumn();
        if ($__n !== false && $__n !== null) {
            $__maj = preg_replace('/^(\s*LOGISTIQUE\s*=).*$/mu', '$1 Logistique, Transport et Hébergement', (string)$__n);
            if ($__maj !== $__n) {
                $pdo->prepare("UPDATE parametres SET valeur = ? WHERE cle = 'noms_commissions'")->execute([$__maj]);
            }
        }
        $pdo->prepare("INSERT INTO parametres (cle, valeur) VALUES ('logistique_hebergement_v1', '1') ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)")->execute();
    }
} catch (Throwable $e) { /* table absente au premier démarrage */ }
// Frais de participation au séminaire (FCFA)
define('FRAIS_PARTICIPATION', max(0, (int)($JOS_PARAMS['frais_participation'] ?? 5000)));
// Seuil d'âge (inclus) jusqu'auquel le DORTOIR attribué devient automatiquement "Pépinière" : 10 ans inclus
define('AGE_PEPINIERE_SEUIL', (int)($JOS_PARAMS['age_pepiniere'] ?? 10));
// Durée du test d'entrée (minutes)
define('DUREE_TEST_MINUTES', max(1, (int)($JOS_PARAMS['duree_test_minutes'] ?? 15)));

// Auto-migration : vérifiée une seule fois par démarrage du serveur (drapeau en mémoire/disque),
// et non à chaque requête, pour ne pas ralentir le site.
$drapeauMigration = sys_get_temp_dir() . '/jospia_migration_ok';
if (!is_file($drapeauMigration)) {
    try {
        $nbTables = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('paiements','config_quiz')")->fetchColumn();
        $aCodeRecu = $nbTables === 2 ? (int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND ((table_name = 'paiements' AND column_name = 'code_recu') OR (table_name = 'comptes' AND column_name = 'mdp_initial') OR (table_name = 'paiements' AND column_name = 'numero_wave'))")->fetchColumn() : 0;
        $enumOk = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'comptes' AND column_name = 'role' AND column_type LIKE '%scientifique%'")->fetchColumn();
        $aSession = $nbTables === 2 ? (int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'paiements' AND column_name = 'wave_session_id'")->fetchColumn() : 0;
        if ($nbTables < 2 || $aCodeRecu < 3 || !$enumOk || !$aSession) {
            $pdo->exec(file_get_contents(__DIR__ . '/../sql/migration_features.sql'));
        }
        @file_put_contents($drapeauMigration, '1');
    } catch (Throwable $e) {
        error_log('Auto-migration JOSPIA échouée : ' . $e->getMessage());
    }
}
