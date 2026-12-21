<?php
/**
 * Arrivée des séminariste sur le camp : vérification par numéro de ticket, pointage « présent »
 * et message au parent / tuteur.
 *
 * Envoi automatique des SMS : Infobip (infobip.com) ou API SMS d'Orange Côte d'Ivoire (developer.orange.com).
 * Rien n'est envoyé tant que les variables d'environnement d'un des deux services ne sont pas définies sur Render.
 * Infobip (utilisé en priorité s'il est configuré) :
 *   INFOBIP_API_KEY, INFOBIP_BASE_URL (adresse propre au compte, ex. xxxxx.api.infobip.com)
 *   INFOBIP_SENDER (facultatif, nom d'expéditeur enregistré, ex. JOSPIA)
 * Orange :
 *   ORANGE_SMS_CLIENT_ID, ORANGE_SMS_CLIENT_SECRET  (identifiants de l'application Orange Developer)
 *   ORANGE_SMS_SENDER   (facultatif, numéro expéditeur fourni par Orange, par défaut +2250000)
 *   ORANGE_SMS_SENDER_NAME (facultatif, nom d'expéditeur validé par Orange, ex. JOSPIA)
 * Sans ces variables, la page propose d'envoyer le message en un geste par WhatsApp ou SMS depuis le téléphone.
 */

/** Colonnes d'arrivée sur les séminaristes + journal des messages envoyés aux parents (créés au premier usage). */
function arriveePreparer(PDO $pdo) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    $st = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'seminaristes' AND column_name = 'arrivee_camp'");
    if (!(int)$st->fetchColumn()) {
        $pdo->exec("ALTER TABLE seminaristes ADD COLUMN arrivee_camp DATETIME NULL, ADD COLUMN arrivee_par VARCHAR(150) NULL");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS messages_parents (
        id INT AUTO_INCREMENT PRIMARY KEY, seminariste_id INT NOT NULL, contact VARCHAR(30) NOT NULL, message TEXT NOT NULL,
        canal VARCHAR(20) NOT NULL, statut VARCHAR(20) NOT NULL, erreur VARCHAR(255) NOT NULL DEFAULT '', auteur VARCHAR(150) NOT NULL DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_msg_sem (seminariste_id)) ENGINE=InnoDB");
}

/** Modèle du message (modifiable dans « Paramètres du site »). */
const MESSAGE_ARRIVEE_DEFAUT = "Assalamou alaykoum {parent}. {seminariste} est bien arrivé(e) sur le camp de {evenement} le {date} à {heure}. Qu'Allah facilite son séminaire. La commission Administration.";

/** Texte du message d'arrivée pour un séminariste (champs : {parent}, {seminariste}, {evenement}, {date}, {heure}, {dortoir}). */
function messageArriveeTexte(array $s) {
    $modele = trim((string)parametre('message_arrivee', ''));
    if ($modele === '') $modele = MESSAGE_ARRIVEE_DEFAUT;
    $t = $s['arrivee_camp'] ? strtotime($s['arrivee_camp']) : time();
    return strtr($modele, [
        '{parent}' => trim((string)$s['parent_nom']),
        '{seminariste}' => trim((string)$s['nom_prenoms']),
        '{evenement}' => EVENT_NAME,
        '{date}' => date('d/m/Y', $t),
        '{heure}' => date('H\hi', $t),
        '{dortoir}' => trim((string)($s['dortoir'] ?? '')),
    ]);
}

/** Numéro au format international ivoirien : 0700000000 -> 2250700000000 (chiffres seuls). */
function numeroInternationalCI($tel) {
    $n = numeroLocal($tel);
    return preg_match('/^[0-9]{10}$/', $n) ? '225' . $n : '';
}

function infobipConfigure() {
    return trim((string)getenv('INFOBIP_API_KEY')) !== '' && trim((string)getenv('INFOBIP_BASE_URL')) !== '';
}
function orangeConfigure() {
    return trim((string)getenv('ORANGE_SMS_CLIENT_ID')) !== '' && trim((string)getenv('ORANGE_SMS_CLIENT_SECRET')) !== '';
}

/** L'envoi automatique est-il configuré sur le serveur ? Retourne le nom du service, ou '' s'il n'y en a aucun. */
function smsServiceConfigure() {
    return infobipConfigure() ? 'Infobip' : (orangeConfigure() ? 'Orange' : '');
}
function smsAutoConfigure() {
    return smsServiceConfigure() !== '';
}

/** Envoie le SMS par le service configuré (Infobip en priorité). Retourne null si envoyé, sinon le message d'erreur. */
function envoyerSmsParent($contact, $texte) {
    if (infobipConfigure()) return envoyerSmsInfobip($contact, $texte);
    if (orangeConfigure()) return envoyerSmsOrange($contact, $texte);
    return "Envoi automatique non configuré";
}

/** Envoie un SMS par l'API Infobip. Retourne null si envoyé, sinon le message d'erreur. */
function envoyerSmsInfobip($contact, $texte) {
    $dest = numeroInternationalCI($contact);
    if ($dest === '') return "Numéro du parent invalide";
    $base = preg_replace('#^https?://#i', '', rtrim(trim((string)getenv('INFOBIP_BASE_URL')), '/'));
    if (!preg_match('/^[a-z0-9.-]+$/i', $base)) return "Adresse Infobip invalide (INFOBIP_BASE_URL)";
    $msg = ['destinations' => [['to' => $dest]], 'text' => $texte];
    $exp = trim((string)getenv('INFOBIP_SENDER'));
    if ($exp !== '') $msg['from'] = $exp;
    [$code, $rep] = arriveeHttpPost('https://' . $base . '/sms/2/text/advanced',
        ['Authorization: App ' . trim((string)getenv('INFOBIP_API_KEY')), 'Content-Type: application/json', 'Accept: application/json'],
        json_encode(['messages' => [$msg]], JSON_UNESCAPED_UNICODE));
    $j = json_decode($rep, true);
    if ($code === 200) {
        $groupe = $j['messages'][0]['status']['groupName'] ?? '';
        if (in_array($groupe, ['PENDING', 'DELIVERED'], true)) return null;
        return mb_substr("Infobip a refusé l'envoi : " . ($j['messages'][0]['status']['description'] ?? $groupe), 0, 250);
    }
    if ($code === 0) return "Connexion à Infobip impossible";
    $detail = $j['requestError']['serviceException']['text'] ?? '';
    return mb_substr("Infobip a refusé l'envoi (code $code)" . ($detail ? " : $detail" : ''), 0, 250);
}

/** Appel HTTPS simple (POST). Retourne [code HTTP, corps] ou [0, message d'erreur]. */
function arriveeHttpPost($url, array $entetes, $corps) {
    if (!function_exists('curl_init')) return [0, "Extension curl absente"];
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corps, CURLOPT_HTTPHEADER => $entetes,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6]);
    $rep = curl_exec($ch);
    if ($rep === false) { $err = curl_error($ch); curl_close($ch); return [0, $err]; }
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, (string)$rep];
}

/** Jeton d'accès Orange (gardé en cache sur le serveur jusqu'à son expiration). */
function orangeJeton($forcer = false) {
    $cache = sys_get_temp_dir() . '/jospia_orange_jeton.json';
    if (!$forcer && is_file($cache)) {
        $c = json_decode((string)@file_get_contents($cache), true);
        if (is_array($c) && ($c['expire'] ?? 0) > time() + 60 && !empty($c['jeton'])) return [$c['jeton'], null];
    }
    $auth = base64_encode(trim((string)getenv('ORANGE_SMS_CLIENT_ID')) . ':' . trim((string)getenv('ORANGE_SMS_CLIENT_SECRET')));
    [$code, $corps] = arriveeHttpPost('https://api.orange.com/oauth/v3/token',
        ['Authorization: Basic ' . $auth, 'Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'], 'grant_type=client_credentials');
    $j = json_decode($corps, true);
    if ($code !== 200 || empty($j['access_token'])) return [null, "Connexion à Orange refusée (code $code)"];
    @file_put_contents($cache, json_encode(['jeton' => $j['access_token'], 'expire' => time() + (int)($j['expires_in'] ?? 3000)]));
    return [$j['access_token'], null];
}

/** Envoie un SMS par l'API Orange. Retourne null si envoyé, sinon le message d'erreur. */
function envoyerSmsOrange($contact, $texte) {
    if (!orangeConfigure()) return "Envoi automatique non configuré";
    $dest = numeroInternationalCI($contact);
    if ($dest === '') return "Numéro du parent invalide";
    $exp = preg_replace('/[^0-9]/', '', (string)(getenv('ORANGE_SMS_SENDER') ?: '2250000'));
    $msg = ['address' => 'tel:+' . $dest, 'senderAddress' => 'tel:+' . $exp, 'outboundSMSTextMessage' => ['message' => $texte]];
    $nom = trim((string)getenv('ORANGE_SMS_SENDER_NAME'));
    if ($nom !== '') $msg['senderName'] = $nom;
    $corps = json_encode(['outboundSMSMessageRequest' => $msg], JSON_UNESCAPED_UNICODE);
    $url = 'https://api.orange.com/smsmessaging/v1/outbound/' . rawurlencode('tel:+' . $exp) . '/requests';
    for ($essai = 0; $essai < 2; $essai++) {
        [$jeton, $err] = orangeJeton($essai > 0);
        if (!$jeton) return $err;
        [$code, $rep] = arriveeHttpPost($url, ['Authorization: Bearer ' . $jeton, 'Content-Type: application/json', 'Accept: application/json'], $corps);
        if ($code === 201 || $code === 200) return null;
        if ($code !== 401) {
            $j = json_decode($rep, true);
            $detail = $j['requestError']['serviceException']['text'] ?? ($j['requestError']['policyException']['text'] ?? ($j['message'] ?? ''));
            return mb_substr("Orange a refusé l'envoi (code $code)" . ($detail ? " : $detail" : ''), 0, 250);
        }
    }
    return "Orange a refusé l'envoi (jeton expiré)";
}

/** Enregistre un message dans le journal des messages aux parents. */
function messageParentJournaliser(PDO $pdo, $seminaristeId, $contact, $texte, $canal, $statut, $erreur = '') {
    $u = utilisateurCourant();
    $pdo->prepare("INSERT INTO messages_parents (seminariste_id, contact, message, canal, statut, erreur, auteur) VALUES (?,?,?,?,?,?,?)")
        ->execute([(int)$seminaristeId, (string)$contact, (string)$texte, $canal, $statut, mb_substr((string)$erreur, 0, 255), (string)($u['nom_affiche'] ?: ($u['identifiant'] ?? ''))]);
}

/** Liens pour envoyer le message à la main depuis le téléphone (WhatsApp, SMS). */
function liensMessageParent($contact, $texte) {
    $int = numeroInternationalCI($contact);
    if ($int === '') return [];
    return ['whatsapp' => 'https://wa.me/' . $int . '?text=' . rawurlencode($texte),
            'sms' => 'sms:+' . $int . '?body=' . rawurlencode($texte)];
}
