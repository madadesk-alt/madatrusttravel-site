<?php
/**
 * MadaTrust Travel — réception des demandes pro et collaboration.
 *
 * Reçoit le formulaire (POST), le vérifie, envoie la demande par email
 * puis renvoie le visiteur vers la page de remerciement de sa langue.
 * Aucune donnée n'est stockée sur le serveur.
 */

require_once __DIR__ . '/mailer.php';

// ---- Réglages -------------------------------------------------------------
const DEST_EMAIL  = 'contact@madatrusttravel.com';   // qui reçoit les demandes (webmail Hostinger)
const FROM_EMAIL  = 'contact@madatrusttravel.com';   // expéditeur : boîte du site (Hostinger)
const LANGS       = ['fr', 'en', 'it', 'es', 'de', 'ja', 'zh', 'ru', 'ar'];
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
    back($lang, 'merci-pro');              // on fait comme si tout allait bien
}
// « t » = secondes passées sur la page, calculées par le navigateur à l'envoi.
$elapsed = (int) field('t', 10);
if ($elapsed < MIN_SECONDS) {
    back($lang, 'pro', 'erreur=1');
}

// 2. Limite par adresse IP.
$ip   = $_SERVER['REMOTE_ADDR'] ?? 'inconnue';
$file = sys_get_temp_dir() . '/mtt_pro_' . md5($ip);
$hits = [];
if (is_file($file)) {
    $hits = array_filter(
        array_map('intval', explode(',', (string) file_get_contents($file))),
        fn ($ts) => $ts > time() - 3600
    );
}
if (count($hits) >= MAX_PER_HOUR) {
    back($lang, 'pro', 'erreur=2');
}

// 3. Champs.
$sujets = isset($_POST['sujets']) && is_array($_POST['sujets'])
    ? implode(', ', array_map(fn ($v) => mb_substr(trim((string) $v), 0, 80), array_slice($_POST['sujets'], 0, 12)))
    : '';
$data = [
    'Nom'          => field('nom', 120),
    'Organisation' => field('organisation', 160),
    'Email'        => field('email', 160),
    'Téléphone / WhatsApp' => field('telephone', 40),
    'Pays / ville' => field('pays', 120),
    'Site web'     => field('site', 200),
    'Demande(s)'   => $sujets,
    'Message'      => field('message', 5000),
    'Page d\'origine' => field('page', 200),
    'Langue'       => strtoupper($lang),
];

$email = filter_var($data['Email'], FILTER_VALIDATE_EMAIL);
if (!$email || field('consentement') !== 'oui' || $data['Message'] === '') {
    back($lang, 'pro', 'erreur=1');
}

// 4. Email.
$subject = 'Demande pro — ' . ($sujets ?: 'Collaboration') . ' — ' . ($data['Organisation'] ?: ($data['Nom'] ?: $email));
$lines = ["Nouvelle demande pro ou collaboration reçue sur madatrusttravel.com", ""];
foreach ($data as $label => $value) {
    if ($value !== '') {
        $lines[] = $label . ' : ' . $value;
    }
}
$lines[] = '';
$lines[] = 'Reçue le ' . date('d/m/Y à H:i') . ' (heure du serveur).';
$lines[] = 'Répondez directement à cet email pour répondre à cette personne.';
$body = implode("\n", $lines);

$sent = mt_send_mail([DEST_EMAIL], ['madadesk@gmail.com'], FROM_EMAIL, 'MadaTrust Travel', $email, $subject, $body);

if (!$sent) {
    back($lang, 'pro', 'erreur=3');
}

$hits[] = time();
@file_put_contents($file, implode(',', $hits), LOCK_EX);

back($lang, 'merci-pro');
