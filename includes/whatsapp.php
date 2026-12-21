<?php
/**
 * Envoi de messages WhatsApp via Infobip.
 *
 * Configuration (variables d'environnement, jamais dans le code), communes avec les SMS d'arrivée :
 *   INFOBIP_API_KEY    clé API Infobip (secrète)
 *   INFOBIP_BASE_URL   adresse propre au compte, ex. xxxxx.api.infobip.com
 *   INFOBIP_WA_SENDER  numéro WhatsApp expéditeur enregistré chez Infobip, au format international (ex. 2250700000000)
 *
 * Tant que ces variables ne sont pas définies, rien n'est envoyé.
 * Hors fenêtre de 24 h après un message du séminariste, WhatsApp n'accepte
 * que des modèles de message approuvés : ce helper gère le texte libre.
 */

function whatsappConfigure(): array
{
    $base   = preg_replace('#^https?://#i', '', rtrim(trim((string)getenv('INFOBIP_BASE_URL')), '/'));
    $cle    = trim((string)getenv('INFOBIP_API_KEY'));
    $sender = preg_replace('/\D+/', '', (string)getenv('INFOBIP_WA_SENDER'));
    return [
        'base'   => $base,
        'cle'    => $cle,
        'sender' => $sender,
        'pret'   => $base !== '' && $cle !== '' && $sender !== '',
    ];
}

/**
 * Transforme un numéro saisi (ex. 0701020304 ou +225 07 01 02 03 04) au format international sans « + ».
 * Retourne '' si le numéro n'est pas exploitable.
 */
function whatsappNumeroInternational(string $saisi, string $indicatif = '225'): string
{
    $chiffres = preg_replace('/\D+/', '', $saisi);
    if ($chiffres === '') {
        return '';
    }
    // 00 225… → 225…
    if (strncmp($chiffres, '00', 2) === 0) {
        $chiffres = substr($chiffres, 2);
    }
    // 0701020304 → 225 0701020304 (numéros locaux à 10 chiffres commençant par 0)
    if (strlen($chiffres) === 10 && $chiffres[0] === '0') {
        $chiffres = $indicatif . $chiffres;
    }
    // Sans indicatif, un numéro local à 8 chiffres
    if (strlen($chiffres) === 8) {
        $chiffres = $indicatif . $chiffres;
    }
    if (strlen($chiffres) < 10 || strlen($chiffres) > 15) {
        return '';
    }
    return $chiffres;
}

/**
 * Envoie un message texte WhatsApp.
 * Retourne ['ok' => bool, 'message' => string, 'code' => int].
 */
function whatsappEnvoyerTexte(string $numeroSaisi, string $texte): array
{
    $cfg = whatsappConfigure();
    if (!$cfg['pret']) {
        return ['ok' => false, 'message' => 'WhatsApp n\'est pas configuré (variables Infobip manquantes).', 'code' => 0];
    }
    $numero = whatsappNumeroInternational($numeroSaisi);
    if ($numero === '') {
        return ['ok' => false, 'message' => 'Numéro invalide : ' . $numeroSaisi, 'code' => 0];
    }
    $texte = trim($texte);
    if ($texte === '' || mb_strlen($texte) > 4096) {
        return ['ok' => false, 'message' => 'Texte vide ou trop long (4096 caractères maximum).', 'code' => 0];
    }

    $corps = json_encode([
        'from'    => $cfg['sender'],
        'to'      => $numero,
        'content' => ['text' => $texte],
    ], JSON_UNESCAPED_UNICODE);

    if (!preg_match('/^[a-z0-9.-]+$/i', $cfg['base'])) {
        return ['ok' => false, 'message' => 'Adresse Infobip invalide (INFOBIP_BASE_URL).', 'code' => 0];
    }
    $ch = curl_init('https://' . $cfg['base'] . '/whatsapp/1/message/text');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $corps,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'Authorization: App ' . $cfg['cle'],
            'Content-Type: application/json',
            'Accept: application/json',
        ],
    ]);
    $reponse = curl_exec($ch);
    $code    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erreur  = curl_error($ch);
    curl_close($ch);

    if ($reponse === false) {
        return ['ok' => false, 'message' => 'Connexion à Infobip impossible : ' . $erreur, 'code' => 0];
    }
    if ($code >= 200 && $code < 300) {
        return ['ok' => true, 'message' => 'Message envoyé.', 'code' => $code];
    }
    $donnees = json_decode((string)$reponse, true);
    $detail  = $donnees['requestError']['serviceException']['text'] ?? ('Réponse HTTP ' . $code);
    return ['ok' => false, 'message' => 'Infobip a refusé l\'envoi : ' . $detail, 'code' => $code];
}
