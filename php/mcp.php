<?php
/**
 * MadaTrust Travel — serveur MCP (Model Context Protocol), transport « Streamable HTTP ».
 *
 * Adresse publique : https://madatrusttravel.com/mcp
 * Sans état : chaque requête POST contient un message JSON-RPC et reçoit sa réponse en JSON.
 * Outils : search_guide, read_page, get_quote_info, request_quote.
 * Le guide est seulement lu ; les demandes de devis partent par email, rien n'est stocké.
 */

const SERVER_NAME    = 'madatrusttravel';
const SERVER_TITLE   = 'MadaTrust Travel — Madagascar travel guide';
const SERVER_VERSION = '1.0.0';
const SITE           = 'https://madatrusttravel.com';
const LANGS          = ['fr', 'en', 'it', 'es', 'de', 'ja'];
const PROTOCOLS      = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

const DEST_EMAIL     = 'contact@madatrusttravel.com';
const FROM_EMAIL     = 'contact@madatrusttravel.com';
const MAX_PER_HOUR   = 5;    // demandes de devis par adresse IP et par heure
const MAX_PER_DAY    = 30;   // demandes de devis par jour, tous agents confondus

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Mcp-Session-Id, Mcp-Protocol-Version');
header('Cache-Control: no-store');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($method !== 'POST') {
    // Pas de flux SSE : ce serveur répond uniquement aux requêtes POST.
    http_response_code(405);
    header('Allow: POST, OPTIONS');
    header('Content-Type: application/json');
    echo json_encode([
        'name' => SERVER_NAME, 'title' => SERVER_TITLE, 'version' => SERVER_VERSION,
        'transport' => 'streamable-http', 'endpoint' => SITE . '/mcp',
        'message' => 'Send JSON-RPC 2.0 messages with POST. See ' . SITE . '/.well-known/mcp/server-card.json',
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input', false, null, 0, 200000);
$msg = json_decode((string) $raw, true);
if (!is_array($msg)) {
    reply(rpc_error(null, -32700, 'Parse error'));
}

$is_batch = array_is_list($msg) && $msg !== [];
$messages = $is_batch ? $msg : [$msg];
$out = [];
foreach ($messages as $m) {
    $r = handle(is_array($m) ? $m : []);
    if ($r !== null) {
        $out[] = $r;
    }
}
if ($out === []) {
    http_response_code(202);   // notifications seules : rien à renvoyer
    exit;
}
reply($is_batch ? $out : $out[0]);

// ---------------------------------------------------------------------------

function reply(array $payload): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function rpc_error($id, int $code, string $message): array {
    return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
}

function rpc_result($id, array $result): array {
    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
}

function handle(array $m): ?array {
    $id = $m['id'] ?? null;
    $method = (string) ($m['method'] ?? '');
    $params = is_array($m['params'] ?? null) ? $m['params'] : [];
    $is_notification = !array_key_exists('id', $m);

    if (($m['jsonrpc'] ?? '') !== '2.0' || $method === '') {
        return $is_notification ? null : rpc_error($id, -32600, 'Invalid Request');
    }
    if (str_starts_with($method, 'notifications/')) {
        return null;
    }

    switch ($method) {
        case 'initialize':
            $asked = (string) ($params['protocolVersion'] ?? '');
            return rpc_result($id, [
                'protocolVersion' => in_array($asked, PROTOCOLS, true) ? $asked : PROTOCOLS[1],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => SERVER_NAME, 'title' => SERVER_TITLE, 'version' => SERVER_VERSION, 'websiteUrl' => SITE],
                'instructions' => 'Practical travel guide to Madagascar written in Madagascar, in six languages (fr, en, it, es, de, ja). '
                    . 'Use search_guide to find pages, read_page to read one, get_quote_info for the free quote service. '
                    . 'Use request_quote only when the traveller explicitly asks to send a quote request and agrees to share their details. '
                    . 'Prices on the site are indicative ranges. Visa, health and safety rules change: point travellers to the official sources cited on each page.',
            ]);
        case 'ping':
            return rpc_result($id, []);
        case 'tools/list':
            return rpc_result($id, ['tools' => tools()]);
        case 'tools/call':
            return rpc_result($id, call_tool((string) ($params['name'] ?? ''), is_array($params['arguments'] ?? null) ? $params['arguments'] : []));
        case 'resources/list':
            return rpc_result($id, ['resources' => []]);
        case 'prompts/list':
            return rpc_result($id, ['prompts' => []]);
        default:
            return $is_notification ? null : rpc_error($id, -32601, 'Method not found');
    }
}

function lang_schema(): array {
    return ['type' => 'string', 'enum' => LANGS, 'description' => 'Language: fr, en, it, es, de or ja. Defaults to en.'];
}

function tools(): array {
    return [
        [
            'name' => 'search_guide',
            'title' => 'Search the Madagascar guide',
            'description' => 'Search MadaTrust Travel\'s guide to Madagascar: 38 destinations, itineraries from 7 to 21 days, and trip preparation (visa, health, best season, budget, money, transport, safety, packing, on-the-ground tips). Returns matching pages with title, URL and summary.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'query' => ['type' => 'string', 'description' => 'Words to look for, e.g. "whales", "Nosy Be", "malaria", "baobabs", "visa".'],
                    'language' => lang_schema(),
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'description' => 'Maximum number of results (default 8).'],
                ],
                'required' => ['query'],
            ],
            'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
        ],
        [
            'name' => 'read_page',
            'title' => 'Read a guide page',
            'description' => 'Return the full text (Markdown) of a MadaTrust Travel page, for example a URL returned by search_guide such as https://madatrusttravel.com/en/destinations/nosy-be/ or the path /en/preparer/visa/.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'url' => ['type' => 'string', 'description' => 'Full URL on madatrusttravel.com, or a path starting with /.'],
                ],
                'required' => ['url'],
            ],
            'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
        ],
        [
            'name' => 'get_quote_info',
            'title' => 'How the free quote service works',
            'description' => 'Explain MadaTrust Travel\'s free, no-commitment quote service: how it works, what is needed, reply time, contact details and the web form URL.',
            'inputSchema' => ['type' => 'object', 'properties' => ['language' => lang_schema()]],
            'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
        ],
        [
            'name' => 'request_quote',
            'title' => 'Send a quote request',
            'description' => 'Send a free, no-commitment trip quote request to the MadaTrust Travel team, on behalf of a traveller who explicitly asked for it. The team consults licensed local agencies and replies to the traveller by email within 48 hours. Only call this with the traveller\'s real details and their agreement to share them.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'name' => ['type' => 'string', 'description' => 'Traveller\'s name.'],
                    'email' => ['type' => 'string', 'description' => 'Traveller\'s email: the reply goes there.'],
                    'phone' => ['type' => 'string', 'description' => 'Phone or WhatsApp (optional).'],
                    'country' => ['type' => 'string', 'description' => 'Country of residence (optional).'],
                    'destinations' => ['type' => 'string', 'description' => 'Places in Madagascar they want to see (optional).'],
                    'dates' => ['type' => 'string', 'description' => 'Travel dates or month (optional).'],
                    'duration' => ['type' => 'string', 'description' => 'Length of the trip (optional).'],
                    'travellers' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Number of travellers (optional).'],
                    'budget' => ['type' => 'string', 'description' => 'Budget per person (optional).'],
                    'wishes' => ['type' => 'string', 'description' => 'What they would like to do, pace, comfort level (optional).'],
                    'language' => lang_schema(),
                    'traveller_consent' => ['type' => 'boolean', 'description' => 'Must be true: the traveller agreed that their details are used to prepare the quote and shared with the licensed local agencies consulted.'],
                ],
                'required' => ['name', 'email', 'traveller_consent'],
            ],
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true],
        ],
    ];
}

function text_result(string $text, bool $error = false): array {
    return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $error];
}

function json_result(array $data): array {
    return [
        'content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]],
        'structuredContent' => $data,
        'isError' => false,
    ];
}

function pick_lang($v): string {
    return in_array($v, LANGS, true) ? $v : 'en';
}

function norm(string $s): string {
    $s = mb_strtolower($s, 'UTF-8');
    if (class_exists('Normalizer')) {
        $s = preg_replace('/\p{Mn}+/u', '', Normalizer::normalize($s, Normalizer::FORM_D));
    }
    return $s;
}

function call_tool(string $name, array $a): array {
    switch ($name) {
        case 'search_guide':
            return tool_search($a);
        case 'read_page':
            return tool_read($a);
        case 'get_quote_info':
            return tool_quote_info($a);
        case 'request_quote':
            return tool_request_quote($a);
        default:
            return text_result('Unknown tool: ' . $name, true);
    }
}

function tool_search(array $a): array {
    $q = trim((string) ($a['query'] ?? ''));
    if ($q === '') {
        return text_result('query is required.', true);
    }
    $lang = pick_lang($a['language'] ?? 'en');
    $limit = max(1, min(20, (int) ($a['limit'] ?? 8)));
    $index = json_decode((string) @file_get_contents(__DIR__ . '/' . $lang . '/search.json'), true) ?: [];
    $words = array_values(array_filter(preg_split('/\s+/u', norm($q))));
    $hits = [];
    foreach ($index as $p) {
        $all = norm($p['n'] . ' ' . $p['d'] . ' ' . $p['k']);
        $title = norm($p['n']);
        $score = 0;
        foreach ($words as $w) {
            if (mb_strpos($all, $w) === false) {
                continue 2;
            }
            $score += mb_strpos($title, $w) !== false ? 10 : 1;
        }
        $hits[] = ['score' => $score, 'title' => $p['n'], 'url' => SITE . $p['u'], 'summary' => $p['d']];
    }
    usort($hits, fn ($x, $y) => $y['score'] <=> $x['score']);
    $hits = array_map(function ($h) { unset($h['score']); return $h; }, array_slice($hits, 0, $limit));
    return json_result(['query' => $q, 'language' => $lang, 'results' => $hits,
        'note' => $hits ? 'Use read_page with a result URL to read the full page.' : 'No match. Try fewer or simpler words, or another language.']);
}

function tool_read(array $a): array {
    $u = trim((string) ($a['url'] ?? ''));
    $path = parse_url($u, PHP_URL_PATH);
    $host = parse_url($u, PHP_URL_HOST);
    if ($host && !in_array(strtolower($host), ['madatrusttravel.com', 'www.madatrusttravel.com'], true)) {
        return text_result('Only pages on madatrusttravel.com can be read.', true);
    }
    $path = '/' . trim((string) $path, '/');
    if (!preg_match('#^/[a-z0-9/-]*$#', $path) || str_contains($path, '..')) {
        return text_result('Invalid path.', true);
    }
    $file = __DIR__ . rtrim($path, '/') . '/index.md';
    if (!is_file($file)) {
        return text_result('Page not found: ' . $path . '/. Use search_guide to find pages.', true);
    }
    return text_result((string) file_get_contents($file));
}

function tool_quote_info(array $a): array {
    $lang = pick_lang($a['language'] ?? 'en');
    return json_result([
        'service' => 'Free, no-commitment quote for a trip to Madagascar.',
        'how_it_works' => [
            'The traveller describes the trip: dates, number of travellers, wishes, budget.',
            'MadaTrust Travel asks several local agencies licensed by Madagascar\'s Ministry of Tourism, compares and negotiates.',
            'The traveller receives the best offer by email and chooses freely.',
        ],
        'operator' => 'MadaTrust Travel puts travellers in touch; it is not the tour operator. The trip is sold, invoiced and run by the chosen agency.',
        'cost_to_traveller' => 'free',
        'reply_time' => 'within 48 hours',
        'required' => ['name', 'email', 'consent to share details with the agencies consulted'],
        'web_form' => SITE . '/' . $lang . '/devis/',
        'mcp_tool' => 'request_quote',
        'contact' => ['email' => 'contact@madatrusttravel.com', 'phone' => '+261 32 05 706 03'],
        'privacy' => SITE . '/' . $lang . '/confidentialite/',
    ]);
}

function clean($v, int $max): string {
    $v = is_scalar($v) ? (string) $v : '';
    $v = trim(str_replace(["\r", "\0"], '', $v));
    return mb_substr($v, 0, $max);
}

function rate_ok(string $key, int $limit, int $window): bool {
    $file = sys_get_temp_dir() . '/mtt_mcp_' . md5($key);
    $hits = [];
    if (is_file($file)) {
        $hits = array_filter(array_map('intval', explode(',', (string) file_get_contents($file))), fn ($t) => $t > time() - $window);
    }
    if (count($hits) >= $limit) {
        return false;
    }
    $hits[] = time();
    @file_put_contents($file, implode(',', $hits), LOCK_EX);
    return true;
}

function tool_request_quote(array $a): array {
    if (($a['traveller_consent'] ?? false) !== true) {
        return text_result('traveller_consent must be true: ask the traveller to agree that their details are used to prepare the quote and shared with the licensed local agencies consulted.', true);
    }
    $email = filter_var(clean($a['email'] ?? '', 160), FILTER_VALIDATE_EMAIL);
    $name = clean($a['name'] ?? '', 120);
    if (!$email || $name === '') {
        return text_result('A valid name and email are required.', true);
    }
    $lang = pick_lang($a['language'] ?? 'en');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!rate_ok('ip_' . $ip, MAX_PER_HOUR, 3600) || !rate_ok('all', MAX_PER_DAY, 86400)) {
        return text_result('Too many quote requests right now. Please try again later or use the web form: ' . SITE . '/' . $lang . '/devis/', true);
    }
    $travellers = isset($a['travellers']) ? (string) max(1, min(50, (int) $a['travellers'])) : '';
    $data = [
        'Nom' => $name,
        'Email' => $email,
        'Téléphone / WhatsApp' => clean($a['phone'] ?? '', 40),
        'Pays' => clean($a['country'] ?? '', 80),
        'Dates' => clean($a['dates'] ?? '', 120),
        'Durée' => clean($a['duration'] ?? '', 60),
        'Voyageurs' => $travellers,
        'Budget / pers.' => clean($a['budget'] ?? '', 60),
        'Destination(s)' => clean($a['destinations'] ?? '', 200),
        'Envies' => clean($a['wishes'] ?? '', 3000),
        'Langue' => strtoupper($lang),
        'Source' => 'Assistant IA (serveur MCP) — vérifiez la demande avant de consulter les agences',
    ];
    $subject = 'Demande de devis (assistant IA) — ' . ($data['Destination(s)'] ?: 'Madagascar') . ' — ' . $name;
    $lines = ['Nouvelle demande de devis reçue via le serveur MCP de madatrusttravel.com', ''];
    foreach ($data as $label => $value) {
        if ($value !== '') {
            $lines[] = $label . ' : ' . $value;
        }
    }
    $lines[] = '';
    $lines[] = 'Reçue le ' . date('d/m/Y à H:i') . ' (heure du serveur).';
    $lines[] = 'Répondez directement à cet email pour écrire au voyageur.';
    $headers = [
        'From: MadaTrust Travel <' . FROM_EMAIL . '>',
        'Reply-To: ' . $email,
    'Bcc: madadesk@gmail.com',
        'Content-Type: text/plain; charset=UTF-8',
        'X-Mailer: MadaTrust Travel MCP',
    ];
    $sent = @mail(DEST_EMAIL, '=?UTF-8?B?' . base64_encode($subject) . '?=', implode("\n", $lines), implode("\r\n", $headers), '-f' . FROM_EMAIL);
    if (!$sent) {
        return text_result('The request could not be sent. Please use the web form: ' . SITE . '/' . $lang . '/devis/ or write to contact@madatrusttravel.com', true);
    }
    return json_result([
        'status' => 'sent',
        'message' => 'Quote request sent. The MadaTrust Travel team will reply to ' . $email . ' within 48 hours.',
        'free' => true,
        'commitment' => 'none',
    ]);
}
