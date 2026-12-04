<?php
/**
 * MadaTrust Travel — réception des demandes de devis.
 *
 * Reçoit le formulaire (POST), le vérifie, envoie la demande par email
 * puis renvoie le visiteur vers la page de remerciement de sa langue.
 * Aucune donnée n'est stockée sur le serveur.
 */

// ---- Réglages -------------------------------------------------------------
const DEST_EMAIL  = 'contact@madatrusttravel.com';   // qui reçoit les demandes (webmail Hostinger)
const FROM_EMAIL  = 'contact@madatrusttravel.com';   // expéditeur : boîte du site (Hostinger)
const LANGS       = ['fr', 'en', 'it', 'es', 'de', 'ja'];
const MIN_SECONDS = 4;      // un humain met plus de 4 s à remplir le formulaire
const MAX_PER_HOUR = 5;     // demandes maximum par adresse IP et par heure
// ----------------------------------------------------------------------------

function back(string $lang, string $page, string $query = ''): void {
    header('Location: /' . $lang . '/' . $page . '/' . ($query ? '?' . $query : ''), true, 303);
    exit;
}

function field(string $name, int $max = 500): string {
    $v = isset($_POST[$name]) ? (string) $_POST[$name] : '';
    $v = trim(str_replace(["\r", "\0"], '', $v));
    return mb_substr($v, 0, $max);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /', true, 303);
    exit;
}

$lang = field('lang', 2);
if (!in_array($lang, LANGS, true)) {
    $lang = 'fr';
}

// 1. Pièges à robots : champ caché rempli, ou formulaire envoyé trop vite.
if (field('website') !== '') {
    back($lang, 'merci');              // on fait comme si tout allait bien
}
// « t » = secondes passées sur la page, calculées par le navigateur à l'envoi.
$elapsed = (int) field('t', 10);
if ($elapsed < MIN_SECONDS) {
    back($lang, 'devis', 'erreur=1');
}

// 2. Limite par adresse IP.
$ip   = $_SERVER['REMOTE_ADDR'] ?? 'inconnue';
$file = sys_get_temp_dir() . '/mtt_devis_' . md5($ip);
$hits = [];
if (is_file($file)) {
    $hits = array_filter(
        array_map('intval', explode(',', (string) file_get_contents($file))),
        fn ($ts) => $ts > time() - 3600
    );
}
if (count($hits) >= MAX_PER_HOUR) {
    back($lang, 'devis', 'erreur=2');
}

// 3. Champs.
$data = [
    'Nom'          => field('nom', 120),
    'Email'        => field('email', 160),
    'Téléphone / WhatsApp' => field('telephone', 40),
    'Pays'         => field('pays', 80),
    'Dates'        => field('dates', 120),
    'Durée'        => field('duree', 60),
    'Voyageurs'    => field('voyageurs', 10),
    'Budget / pers.' => field('budget', 60),
    'Destination(s)' => field('destination', 200),
    'Envies'       => field('envies', 3000),
    'Page d\'origine' => field('page', 200),
    'Langue'       => strtoupper($lang),
];

$email = filter_var($data['Email'], FILTER_VALIDATE_EMAIL);
if (!$email || field('consentement') !== 'oui') {
    back($lang, 'devis', 'erreur=1');
}

// 4. Email.
$subject = 'Demande de devis — ' . ($data['Destination(s)'] ?: 'Madagascar') . ' — ' . ($data['Nom'] ?: $email);
$lines = ["Nouvelle demande de devis reçue sur madatrusttravel.com", ""];
foreach ($data as $label => $value) {
    if ($value !== '') {
        $lines[] = $label . ' : ' . $value;
    }
}
$lines[] = '';
$lines[] = 'Reçue le ' . date('d/m/Y à H:i') . ' (heure du serveur).';
$lines[] = 'Répondez directement à cet email pour écrire au voyageur.';
$body = implode("\n", $lines);

$headers = [
    'From: MadaTrust Travel <' . FROM_EMAIL . '>',
    'Reply-To: ' . $email,
    'Bcc: madadesk@gmail.com',
    'Content-Type: text/plain; charset=UTF-8',
    'X-Mailer: MadaTrust Travel',
];
$sent = mail(
    DEST_EMAIL,
    '=?UTF-8?B?' . base64_encode($subject) . '?=',
    $body,
    implode("\r\n", $headers),
    '-f' . FROM_EMAIL
);

if (!$sent) {
    back($lang, 'devis', 'erreur=3');
}

$hits[] = time();
@file_put_contents($file, implode(',', $hits), LOCK_EX);

back($lang, 'merci');
