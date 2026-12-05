<?php
/**
 * MadaTrust Travel — envoi des emails par SMTP authentifié (Hostinger).
 *
 * Le mot de passe n'est jamais dans le code ni sur GitHub. Il est lu dans un
 * fichier placé HORS du dossier public, un niveau au-dessus de public_html :
 *
 *   madatrust-smtp.php
 *   <?php return ['user' => 'contact@madatrusttravel.com', 'pass' => '...'];
 *
 * Sans ce fichier (ou si le serveur SMTP ne répond pas), on repasse par mail().
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'mailer.php') {
    http_response_code(404);
    exit;
}

const SMTP_HOST = 'ssl://smtp.hostinger.com';
const SMTP_PORT = 465;

function mt_smtp_config(): ?array {
    $root = rtrim($_SERVER['DOCUMENT_ROOT'] ?? __DIR__, '/');
    foreach ([dirname($root) . '/madatrust-smtp.php', dirname($root, 2) . '/madatrust-smtp.php'] as $f) {
        if (is_file($f)) {
            $c = include $f;
            if (is_array($c) && !empty($c['user']) && !empty($c['pass'])) {
                return $c;
            }
        }
    }
    return null;
}

/** Lit une réponse SMTP (éventuellement sur plusieurs lignes) et renvoie le code. */
function mt_smtp_read($s): int {
    $code = 0;
    while (($line = fgets($s, 1024)) !== false) {
        $code = (int) substr($line, 0, 3);
        if (strlen($line) < 4 || $line[3] === ' ') {
            break;
        }
    }
    return $code;
}

function mt_smtp_cmd($s, string $cmd, array $ok): bool {
    fwrite($s, $cmd . "\r\n");
    return in_array(mt_smtp_read($s), $ok, true);
}

/**
 * Envoie un email texte (UTF-8). $to et $bcc sont des listes d'adresses.
 * Renvoie true si le message est parti (SMTP, sinon mail()).
 */
function mt_send_mail(array $to, array $bcc, string $from, string $fromName, string $replyTo, string $subject, string $body, string $mailer = 'MadaTrust Travel'): bool {
    $subj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $name = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $domain = substr(strrchr($from, '@'), 1);

    $cfg = mt_smtp_config();
    if ($cfg) {
        $s = @stream_socket_client(SMTP_HOST . ':' . SMTP_PORT, $errno, $errstr, 15);
        if ($s) {
            stream_set_timeout($s, 15);
            $headers = [
                'Date: ' . date('r'),
                'From: ' . $name . ' <' . $from . '>',
                'To: ' . implode(', ', $to),
                'Reply-To: ' . $replyTo,
                'Subject: ' . $subj,
                'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
                'X-Mailer: ' . $mailer,
            ];
            $data = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
            $ok = mt_smtp_read($s) === 220
                && mt_smtp_cmd($s, 'EHLO ' . $domain, [250])
                && mt_smtp_cmd($s, 'AUTH LOGIN', [334])
                && mt_smtp_cmd($s, base64_encode($cfg['user']), [334])
                && mt_smtp_cmd($s, base64_encode($cfg['pass']), [235])
                && mt_smtp_cmd($s, 'MAIL FROM:<' . $from . '>', [250]);
            if ($ok) {
                foreach (array_merge($to, $bcc) as $rcpt) {
                    $ok = $ok && mt_smtp_cmd($s, 'RCPT TO:<' . $rcpt . '>', [250, 251]);
                }
            }
            $ok = $ok
                && mt_smtp_cmd($s, 'DATA', [354])
                && mt_smtp_cmd($s, $data . '.', [250]);
            @fwrite($s, "QUIT\r\n");
            fclose($s);
            if ($ok) {
                return true;
            }
            error_log('MadaTrust SMTP: envoi refusé, repli sur mail()');
        } else {
            error_log('MadaTrust SMTP: connexion impossible (' . $errstr . '), repli sur mail()');
        }
    }

    // Repli : fonction mail() du serveur
    $h = [
        'From: ' . $name . ' <' . $from . '>',
        'Reply-To: ' . $replyTo,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'X-Mailer: ' . $mailer,
    ];
    if ($bcc) {
        $h[] = 'Bcc: ' . implode(', ', $bcc);
    }
    return @mail(implode(', ', $to), $subj, $body, implode("\r\n", $h), '-f' . $from);
}
