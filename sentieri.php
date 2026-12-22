<?php
/*
 * Bussola & Cartografia - intermediario per i sentieri e i luoghi (cime, rifugi, paesi, laghi).
 *
 * L'app chiede i dati di una zona a questo file invece che direttamente a Overpass
 * (il servizio dati di OpenStreetMap). Il server:
 *   - si presenta a Overpass con il nome dell'app e l'indirizzo del sito, come chiedono i gestori;
 *   - prova più server, con le attese giuste se uno è occupato;
 *   - tiene una copia di ogni zona per 30 giorni nella cartella cache-sentieri/.
 *
 * Uso:   sentieri.php?bbox=SUD,OVEST,NORD,EST              (sentieri)
 *        sentieri.php?bbox=SUD,OVEST,NORD,EST&tipo=luoghi  (cime, selle, rifugi, paesi, laghi)
 * Prova: sentieri.php?diagnosi=1
 *
 * Dati © OpenStreetMap contributors (ODbL).
 */

const CACHE_DAYS = 30;
const MAX_SPAN = 0.3;           // gradi: una zona di 10 km è circa 0,09 x 0,13
const TIMEOUT = 60;             // secondi per server
const COOLDOWN = 90;            // secondi di pausa per un server che ha rifiutato o era occupato

$SERVERS = getenv('BUSSOLA_OVERPASS')
    ? explode(' ', getenv('BUSSOLA_OVERPASS'))            // solo per le prove
    : [
        'https://overpass-api.de/api/interpreter',
        'https://overpass.private.coffee/api/interpreter',
        'https://overpass.kumi.systems/api/interpreter',
    ];

$CACHE_DIR = __DIR__ . '/cache-sentieri';

@set_time_limit(TIMEOUT * count($SERVERS) + 30);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function reply($status, $data, $cache = false) {
    http_response_code($status);
    header('Cache-Control: ' . ($cache ? 'public, max-age=86400' : 'no-store'));
    $json = is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!headers_sent() && isset($_SERVER['HTTP_ACCEPT_ENCODING']) && strpos($_SERVER['HTTP_ACCEPT_ENCODING'], 'gzip') !== false
        && function_exists('gzencode') && !ini_get('zlib.output_compression')) {
        header('Content-Encoding: gzip');
        header('Vary: Accept-Encoding');
        $json = gzencode($json, 6);
    }
    echo $json;
    exit;
}

function site_url() {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https://' : 'http://') . $host . $dir . '/';
}

function user_agent() {
    return 'BussolaCartografia/1.0 (app didattica di orientamento; +' . site_url() . ')';
}

// Una richiesta POST a Overpass: [codice HTTP, testo della risposta, errore di collegamento]
function post($url, $query) {
    $body = 'data=' . rawurlencode($query);
    $headers = ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json', 'Referer: ' . site_url()];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_USERAGENT => user_agent(), CURLOPT_ENCODING => '',
            CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => TIMEOUT, CURLOPT_FOLLOWLOCATION => true,
        ]);
        $text = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = $text === false ? curl_error($ch) : '';
        curl_close($ch);
        return [$code, $text === false ? '' : $text, $err];
    }
    if (!ini_get('allow_url_fopen')) return [0, '', 'il server non può collegarsi ad altri siti (né curl né allow_url_fopen)'];
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'header' => implode("\r\n", $headers) . "\r\nUser-Agent: " . user_agent() . "\r\n",
        'content' => $body, 'timeout' => TIMEOUT, 'ignore_errors' => true,
    ]]);
    $text = @file_get_contents($url, false, $ctx);
    $code = 0;
    foreach ($http_response_header ?? [] as $h) if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $code = (int) $m[1];
    return [$code, $text === false ? '' : $text, $text === false ? 'collegamento non riuscito' : ''];
}

function query_for($s, $w, $n, $e) {
    $bb = sprintf('%.5f,%.5f,%.5f,%.5f', $s, $w, $n, $e);
    return '[out:json][timeout:55];way["highway"~"^(path|footway|track|bridleway|steps)$"](' . $bb . ')->.w;'
        . '.w out tags geom;rel(bw.w)["route"="hiking"];out body;';
}

function places_query_for($s, $w, $n, $e) {
    $bb = sprintf('%.5f,%.5f,%.5f,%.5f', $s, $w, $n, $e);
    return '[out:json][timeout:55];('
        . 'node["natural"~"^(peak|volcano|saddle)$"]["name"](' . $bb . ');'
        . 'nwr["tourism"~"^(alpine_hut|wilderness_hut)$"]["name"](' . $bb . ');'
        . 'node["place"~"^(city|town|village|hamlet)$"]["name"](' . $bb . ');'
        . 'nwr["natural"="water"]["name"](' . $bb . ');'
        . ');out center tags;';
}

// Luoghi: solo nome, tipo, quota e posizione
function slim_places($json) {
    $out = [];
    $keep = ['name' => 1, 'ele' => 1, 'natural' => 1, 'tourism' => 1, 'place' => 1, 'water' => 1];
    foreach ($json['elements'] as $el) {
        $lat = $el['lat'] ?? ($el['center']['lat'] ?? null);
        $lon = $el['lon'] ?? ($el['center']['lon'] ?? null);
        if ($lat === null || $lon === null || empty($el['tags']['name'])) continue;
        $out[] = ['type' => 'node', 'id' => $el['id'], 'lat' => round($lat, 6), 'lon' => round($lon, 6),
                  'tags' => array_intersect_key($el['tags'], $keep)];
    }
    return ['elements' => $out, 'source' => 'sentieri.php'];
}

// Tiene solo quello che serve all'app: tipo di strada, geometria, relazioni dei sentieri con numero
function slim($json) {
    $out = [];
    foreach ($json['elements'] as $el) {
        $t = $el['tags'] ?? [];
        if (($el['type'] ?? '') === 'way' && !empty($el['geometry'])) {
            $geo = [];
            foreach ($el['geometry'] as $p) if (is_array($p)) $geo[] = ['lat' => round($p['lat'], 6), 'lon' => round($p['lon'], 6)];
            $out[] = ['type' => 'way', 'id' => $el['id'], 'tags' => ['highway' => $t['highway'] ?? ''], 'geometry' => $geo];
        } elseif (($el['type'] ?? '') === 'relation') {
            $mem = [];
            foreach ($el['members'] ?? [] as $m) if (($m['type'] ?? '') === 'way') $mem[] = ['type' => 'way', 'ref' => $m['ref']];
            $tags = array_intersect_key($t, ['route' => 1, 'ref' => 1, 'state' => 1, 'name' => 1]);
            $out[] = ['type' => 'relation', 'id' => $el['id'], 'tags' => $tags, 'members' => $mem];
        }
    }
    return ['elements' => $out, 'source' => 'sentieri.php'];
}

function snippet($text, $len) {
    return trim(mb_substr(preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', $text))), 0, $len));
}

function cooling($dir, $url) {
    $f = $dir . '/pausa-' . md5($url);
    return is_file($f) && (time() - filemtime($f)) < COOLDOWN;
}
function cool($dir, $url) { @touch($dir . '/pausa-' . md5($url)); }

// Chiede la zona ai server, uno dopo l'altro. Restituisce [dati, problemi]
function fetch_trails($servers, $dir, $query, $slim = 'slim') {
    $problems = [];
    foreach ($servers as $url) {
        $host = parse_url($url, PHP_URL_HOST);
        if (cooling($dir, $url)) { $problems[] = "$host: in pausa dopo un rifiuto recente"; continue; }
        for ($attempt = 0; $attempt < 2; $attempt++) {
            [$code, $text, $err] = post($url, $query);
            if ($code === 200) {
                $json = json_decode($text, true);
                if (!is_array($json) || !isset($json['elements'])) {
                    $problems[] = "$host: risposta non valida (" . snippet($text, 60) . ')';
                    break;
                }
                if (!$json['elements'] && !empty($json['remark'])) {
                    $problems[] = "$host: " . mb_substr(preg_replace('/\s+/', ' ', $json['remark']), 0, 80);
                    break;
                }
                return [$slim($json), $problems];
            }
            if ($code === 0) { $problems[] = "$host: $err"; break; }
            if (in_array($code, [502, 503, 504], true) && $attempt === 0) { sleep(5); continue; }   // occupato: riprova una volta
            $problems[] = "$host: risposta $code" . ($code === 429 ? ' (troppe richieste)' : ($code === 406 ? ' (richiesta rifiutata)' : ($code >= 500 ? ' (server occupato)' : '')));
            if (in_array($code, [406, 429, 502, 503, 504], true)) cool($dir, $url);
            break;
        }
    }
    return [null, $problems];
}

function ensure_cache($dir) {
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    if (is_dir($dir) && !is_file($dir . '/index.html')) @file_put_contents($dir . '/index.html', '');
    return is_dir($dir) && is_writable($dir);
}

// ------------------------------------------------------------------ diagnosi
if (isset($_GET['diagnosi'])) {
    $cacheOk = ensure_cache($CACHE_DIR);
    $report = [
        'php' => PHP_VERSION,
        'curl' => function_exists('curl_init'),
        'allow_url_fopen' => (bool) ini_get('allow_url_fopen'),
        'cartella_cache_scrivibile' => $cacheOk,
        'zone_in_cache' => $cacheOk ? count(glob($CACHE_DIR . '/z-*.json')) : 0,
        'user_agent' => user_agent(),
        'server' => [],
    ];
    $q = query_for(45.8100, 10.8800, 45.8130, 10.8840);      // un fazzoletto di Monte Baldo
    foreach ($SERVERS as $url) {
        $t0 = microtime(true);
        [$code, $text, $err] = post($url, $q);
        $json = $code === 200 ? json_decode($text, true) : null;
        $report['server'][parse_url($url, PHP_URL_HOST)] = [
            'risposta' => $code ?: $err,
            'elementi' => is_array($json) && isset($json['elements']) ? count($json['elements']) : null,
            'inizio' => $json ? null : snippet($text, 80),
            'secondi' => round(microtime(true) - $t0, 1),
        ];
    }
    $report['esito'] = array_filter($report['server'], fn($s) => $s['elementi'] !== null)
        ? 'OK: il tuo sito riesce a scaricare i sentieri' : 'Nessun server ha risposto con i sentieri';
    reply(200, $report);
}

// ------------------------------------------------------------------ richiesta di una zona
$parts = explode(',', $_GET['bbox'] ?? '');
if (count($parts) !== 4 || array_filter($parts, fn($v) => !is_numeric(trim($v)))) reply(400, ['error' => 'bbox mancante: usa bbox=SUD,OVEST,NORD,EST']);
[$s, $w, $n, $e] = array_map('floatval', $parts);
if ($s >= $n || $w >= $e || $s < -85 || $n > 85 || $w < -180 || $e > 180) reply(400, ['error' => 'bbox non valido']);
if ($n - $s > MAX_SPAN || $e - $w > MAX_SPAN) reply(400, ['error' => 'zona troppo grande']);

$places = ($_GET['tipo'] ?? '') === 'luoghi';
$query = $places ? places_query_for($s, $w, $n, $e) : query_for($s, $w, $n, $e);
$cacheOk = ensure_cache($CACHE_DIR);
$file = $CACHE_DIR . ($places ? '/l-' : '/z-') . md5(sprintf('%.5f,%.5f,%.5f,%.5f', $s, $w, $n, $e)) . '.json';

if ($cacheOk && is_file($file) && (time() - filemtime($file)) < CACHE_DAYS * 86400) {
    header('X-Bussola-Cache: hit');
    reply(200, file_get_contents($file), true);
}

// una sola richiesta a Overpass alla volta da questo sito: le altre aspettano e poi trovano la copia
$lock = $cacheOk ? @fopen($CACHE_DIR . '/.lock', 'c') : false;
if ($lock) flock($lock, LOCK_EX);
if ($cacheOk && is_file($file) && (time() - filemtime($file)) < CACHE_DAYS * 86400) {
    header('X-Bussola-Cache: hit');
    reply(200, file_get_contents($file), true);
}

// pulizia: via le copie più vecchie di 30 giorni
if ($cacheOk) foreach (array_merge(glob($CACHE_DIR . '/z-*.json') ?: [], glob($CACHE_DIR . '/l-*.json') ?: []) as $old) if (time() - filemtime($old) > CACHE_DAYS * 86400) @unlink($old);

[$data, $problems] = fetch_trails($SERVERS, $CACHE_DIR, $query, $places ? 'slim_places' : 'slim');
if (!$data) {
    if ($lock) flock($lock, LOCK_UN);
    reply(502, ['error' => implode(' · ', $problems) ?: ($places ? 'luoghi non disponibili' : 'sentieri non disponibili')]);
}
$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($cacheOk) @file_put_contents($file, $json, LOCK_EX);
if ($lock) flock($lock, LOCK_UN);
header('X-Bussola-Cache: miss');
reply(200, $json, true);
