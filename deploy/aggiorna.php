<?php
/*
 * Aggiornamento automatico della Bussola dal repository GitHub (pubblico).
 *
 * Va messo nella cartella che contiene bussola/ e bussola-prova/ (es. /cai/),
 * insieme ad aggiorna-chiave.php, che restituisce la chiave segreta:
 *     <?php return 'la-chiave';
 *
 * Chi lo chiama:
 *  - GitHub (webhook "push", firmato con la chiave): aggiorna la cartella del ramo cambiato.
 *  - A mano:  aggiorna.php?chiave=...&ramo=prova   (oppure ramo=sito)
 *  - Diagnosi: aggiorna.php?chiave=...&diagnosi=1
 *
 * Il sito scarica lo zip del commit da GitHub e copia SOLO i file dell'app
 * (index.html, sentieri.php, maps/*.webp|json, vendor/...). Non cancella nulla
 * e non tocca cache-sentieri/ né il resto del sito.
 */

const REPO = 'loujazz/bussola-gemini';
const RAMI = [                       // ramo GitHub => cartella sul sito (accanto a questo file)
    'main' => 'bussola',
    'claude/explain-code-kJ4KB' => 'bussola-prova',
];
const NOMI = ['sito' => 'main', 'prova' => 'claude/explain-code-kJ4KB'];
const MAX_ZIP = 50 * 1024 * 1024;
const FILE_APP = '#^(index\.html|sentieri\.php|maps/[A-Za-z0-9._-]+\.(webp|json)|vendor/[A-Za-z0-9._/-]+)$#';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

function fine($code, $testo) { http_response_code($code); echo $testo, "\n"; exit; }

$fileChiave = __DIR__ . '/aggiorna-chiave.php';
$CHIAVE = is_file($fileChiave) ? (string) (include $fileChiave) : '';
if (strlen($CHIAVE) < 20) fine(500, 'Chiave mancante o troppo corta: carica aggiorna-chiave.php accanto a questo file.');

function base_zip() {
    $b = getenv('AGGIORNA_BASE');            // solo per le prove
    return $b ? rtrim($b, '/') : 'https://codeload.github.com/' . REPO;
}

function registro($riga) {
    $f = __DIR__ . '/aggiorna-registro.php';
    $testa = "<?php http_response_code(404); exit; ?>\n";
    $righe = is_file($f) ? array_slice(file($f, FILE_IGNORE_NEW_LINES), 1) : [];
    $righe[] = date('Y-m-d H:i:s') . ' | ' . $riga;
    $righe = array_slice($righe, -200);
    @file_put_contents($f, $testa . implode("\n", $righe) . "\n", LOCK_EX);
}

function scarica($url, $dest) {
    $ua = 'bussola-aggiorna/1.0 (+https://github.com/' . REPO . ')';
    if (function_exists('curl_init')) {
        $fh = fopen($dest, 'wb');
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 90, CURLOPT_USERAGENT => $ua, CURLOPT_FAILONERROR => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP]);
        $ok = curl_exec($c); $err = curl_error($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
        curl_close($c); fclose($fh);
        if (!$ok) return "download non riuscito ($code $err)";
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 90, 'user_agent' => $ua, 'follow_location' => 1, 'ignore_errors' => false]]);
        $in = @fopen($url, 'rb', false, $ctx);
        if (!$in) return 'download non riuscito (collegamento)';
        $ok = @file_put_contents($dest, $in); fclose($in);
        if ($ok === false) return 'download non riuscito (scrittura)';
    }
    $n = filesize($dest);
    if ($n < 1000) return "download troppo piccolo ($n byte)";
    if ($n > MAX_ZIP) return "download troppo grande ($n byte)";
    return '';
}

function aggiorna($ramo, $rif) {
    if (!isset(RAMI[$ramo])) return [false, "ramo $ramo non previsto: niente da fare"];
    if (!class_exists('ZipArchive')) return [false, 'manca ZipArchive in PHP'];
    $cartella = __DIR__ . '/' . RAMI[$ramo];
    if (!is_dir($cartella) && !@mkdir($cartella, 0755, true)) return [false, 'impossibile creare ' . RAMI[$ramo]];

    $lock = fopen(__DIR__ . '/.aggiorna.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) return [false, 'impossibile bloccare'];

    $tmp = tempnam(sys_get_temp_dir(), 'bussola');
    $err = scarica(base_zip() . '/zip/' . $rif, $tmp);
    if ($err) { @unlink($tmp); flock($lock, LOCK_UN); return [false, $err]; }

    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) { @unlink($tmp); flock($lock, LOCK_UN); return [false, 'zip non valido']; }
    $voci = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nome = $zip->getNameIndex($i);
        $p = strpos($nome, '/');
        if ($p === false || substr($nome, -1) === '/') continue;
        $rel = substr($nome, $p + 1);                    // toglie la cartella "repo-commit/"
        if (strpos($rel, '..') !== false || !preg_match(FILE_APP, $rel)) continue;
        $voci[$rel] = $i;
    }
    if (!isset($voci['index.html'])) { $zip->close(); @unlink($tmp); flock($lock, LOCK_UN); return [false, 'lo zip non contiene index.html: niente copiato']; }

    $scritti = 0; $uguali = 0; $errori = [];
    foreach ($voci as $rel => $i) {
        $dati = $zip->getFromIndex($i);
        if ($dati === false) { $errori[] = $rel; continue; }
        $dest = $cartella . '/' . $rel;
        if (is_file($dest) && md5_file($dest) === md5($dati)) { $uguali++; continue; }
        $dir = dirname($dest);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { $errori[] = $rel; continue; }
        if (@file_put_contents($dest . '.nuovo', $dati) === false || !@rename($dest . '.nuovo', $dest)) { @unlink($dest . '.nuovo'); $errori[] = $rel; continue; }
        $scritti++;
    }
    $zip->close(); @unlink($tmp); flock($lock, LOCK_UN);
    $msg = RAMI[$ramo] . ": $scritti file aggiornati, $uguali già uguali" . ($errori ? ', errori su: ' . implode(', ', $errori) : '');
    return [!$errori, $msg];
}

@set_time_limit(150);
ignore_user_abort(true);

// Intestazioni della richiesta, anche dietro un proxy (Aruba)
function intestazione($nome) {
    $k = 'HTTP_' . strtoupper(str_replace('-', '_', $nome));
    if (!empty($_SERVER[$k])) return (string) $_SERVER[$k];
    if (!empty($_SERVER['REDIRECT_' . $k])) return (string) $_SERVER['REDIRECT_' . $k];
    if (function_exists('getallheaders')) {
        foreach ((array) getallheaders() as $h => $v) if (strcasecmp($h, $nome) === 0) return (string) $v;
    }
    return '';
}
$metodo = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
$firma = intestazione('X-Hub-Signature-256');
$evento = intestazione('X-GitHub-Event');
$corpo = file_get_contents('php://input');

// --- Chiamata da GitHub (webhook) ---
if ($metodo === 'POST' || $firma !== '' || $evento !== '') {
    if (!hash_equals('sha256=' . hash_hmac('sha256', (string) $corpo, $CHIAVE), $firma)) {
        fine(403, 'Firma non valida. (metodo ' . $metodo . ', firma ' . ($firma !== '' ? 'presente' : 'assente') . ', corpo ' . strlen((string) $corpo) . ' byte)');
    }
    if ($evento === 'ping') fine(200, 'OK: collegamento con GitHub riuscito.');
    if ($evento !== 'push') fine(200, "Evento $evento ignorato.");
    if (strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/x-www-form-urlencoded') === 0) {
        parse_str($corpo, $form); $corpo = $form['payload'] ?? '';
    }
    $d = json_decode($corpo, true);
    $ramo = preg_replace('#^refs/heads/#', '', $d['ref'] ?? '');
    $sha = $d['after'] ?? '';
    if (!isset(RAMI[$ramo])) fine(200, "Ramo $ramo non previsto: niente da fare.");
    if (!preg_match('/^[0-9a-f]{40}$/', $sha) || $sha === str_repeat('0', 40)) fine(200, 'Nessun commit da pubblicare.');
    [$ok, $msg] = aggiorna($ramo, $sha);
    registro("github | $ramo | " . substr($sha, 0, 7) . " | $msg");
    fine($ok ? 200 : 500, $msg);
}

// --- Chiamata a mano ---
if (!hash_equals($CHIAVE, (string) ($_GET['chiave'] ?? ''))) fine(403, 'Accesso negato. (metodo ' . ($metodo ?: '?') . ', evento ' . ($evento ?: 'assente') . ', corpo ' . strlen((string) $corpo) . ' byte)');

if (isset($_GET['diagnosi'])) {
    echo "PHP: " . PHP_VERSION . "\n";
    echo "ZipArchive: " . (class_exists('ZipArchive') ? 'sì' : 'NO') . "\n";
    echo "curl: " . (function_exists('curl_init') ? 'sì' : 'no') . " · allow_url_fopen: " . (ini_get('allow_url_fopen') ? 'sì' : 'no') . "\n";
    foreach (RAMI as $r => $c) {
        $p = __DIR__ . '/' . $c;
        echo "$c: " . (is_dir($p) ? (is_writable($p) ? 'esiste, scrivibile' : 'esiste, NON scrivibile') : (is_writable(__DIR__) ? 'non esiste (verrà creata)' : 'non esiste e NON creabile')) . "\n";
    }
    $tmp = tempnam(sys_get_temp_dir(), 'bussola');
    $err = scarica(base_zip() . '/zip/refs/heads/main', $tmp);
    echo "Download di prova da GitHub: " . ($err ?: 'OK (' . round(filesize($tmp) / 1024) . ' KB)') . "\n";
    @unlink($tmp);
    $f = __DIR__ . '/aggiorna-registro.php';
    if (is_file($f)) { echo "\nUltimi aggiornamenti:\n" . implode("\n", array_slice(array_slice(file($f, FILE_IGNORE_NEW_LINES), 1), -10)) . "\n"; }
    echo "\nEsito: " . ((class_exists('ZipArchive') && !$err) ? 'OK' : 'PROBLEMI (vedi sopra)') . "\n";
    exit;
}

$nome = (string) ($_GET['ramo'] ?? '');
if (!isset(NOMI[$nome])) fine(400, 'Indica ramo=prova oppure ramo=sito.');
$ramo = NOMI[$nome];
[$ok, $msg] = aggiorna($ramo, 'refs/heads/' . $ramo);
registro("a mano | $ramo | $msg");
fine($ok ? 200 : 500, $msg);
