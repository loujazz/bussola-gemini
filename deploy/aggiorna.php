<?php
/*
 * Aggiornamento automatico della Bussola dal repository GitHub (pubblico).
 *
 * Va messo nella cartella che contiene bussola/ e bussola-prova/ (es. /cai/),
 * insieme ad aggiorna-chiave.php, che restituisce la chiave segreta:
 *     <?php return 'la-chiave';
 *
 * Chi lo chiama:
 *  - Pannello: aggiorna.php?chiave=...   (pulsanti Aggiorna / Apri per prova e sito vero)
 *  - A mano:   aggiorna.php?chiave=...&ramo=prova   (oppure ramo=sito), risposta in testo
 *  - Diagnosi: aggiorna.php?chiave=...&diagnosi=1
 *  - GitHub (webhook "push", firmato con la chiave), se raggiunge il sito.
 *
 * Il sito scarica lo zip del commit da GitHub e copia SOLO i file dell'app
 * (index.html, sw.js, sentieri.php, maps/*.webp|json, vendor/...). Non cancella nulla
 * e non tocca cache-sentieri/ né il resto del sito.
 */

const REPO = 'loujazz/bussola-gemini';
const RAMI = [                       // ramo GitHub => cartella sul sito (accanto a questo file)
    'main' => 'bussola',
    'claude/explain-code-kJ4KB' => 'bussola-prova',
];
const NOMI = ['sito' => 'main', 'prova' => 'claude/explain-code-kJ4KB'];
const MAX_ZIP = 50 * 1024 * 1024;
const FILE_APP = '#^(index\.html|sw\.js|sentieri\.php|maps/[A-Za-z0-9._-]+\.(webp|json)|vendor/[A-Za-z0-9._/-]+)$#';

date_default_timezone_set('Europe/Rome');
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

function base_api() {
    $b = getenv('AGGIORNA_API');             // solo per le prove
    return $b ? rtrim($b, '/') : 'https://api.github.com/repos/' . REPO;
}

// Ultimo commit di un ramo su GitHub: ['sha', 'msg', 'data'] oppure null
function ultimo_commit($ramo) {
    $url = base_api() . '/commits/' . $ramo;
    $ua = 'bussola-aggiorna/1.0';
    $testo = false;
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 12,
            CURLOPT_USERAGENT => $ua, CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'], CURLOPT_FAILONERROR => true]);
        $testo = curl_exec($c); curl_close($c);
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 12, 'user_agent' => $ua, 'header' => "Accept: application/vnd.github+json\r\n"]]);
        $testo = @file_get_contents($url, false, $ctx);
    }
    $d = $testo ? json_decode($testo, true) : null;
    if (!is_array($d) || !preg_match('/^[0-9a-f]{40}$/', $d['sha'] ?? '')) return null;
    $msg = strtok((string) ($d['commit']['message'] ?? ''), "\n");
    $t = strtotime((string) ($d['commit']['committer']['date'] ?? ''));
    return ['sha' => $d['sha'], 'msg' => $msg, 'data' => $t ?: 0];
}

// Stato in JSON dentro un file .php che dal browser risponde 404 (letto come testo, non con include,
// così la cache di PHP non restituisce una versione vecchia).
const TESTA_PRIVATA = "<?php http_response_code(404); exit; ?>\n";
function leggi_stato() {
    $f = __DIR__ . '/aggiorna-stato.php';
    $t = is_file($f) ? (string) @file_get_contents($f) : '';
    $s = json_decode(substr($t, strlen(TESTA_PRIVATA)), true);
    return is_array($s) ? $s : [];
}
function salva_stato($ramo, $info) {
    $s = leggi_stato();
    $s[$ramo] = $info;
    @file_put_contents(__DIR__ . '/aggiorna-stato.php', TESTA_PRIVATA . json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n", LOCK_EX);
}

function registro($riga) {
    $f = __DIR__ . '/aggiorna-registro.php';
    $testa = TESTA_PRIVATA;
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

function aggiorna($ramo, $rif, $commit = null) {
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
    if (!$errori) salva_stato($ramo, ['sha' => $commit['sha'] ?? (preg_match('/^[0-9a-f]{40}$/', $rif) ? $rif : ''),
        'msg' => $commit['msg'] ?? '', 'data_commit' => $commit['data'] ?? 0, 'quando' => time()]);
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
    $hc = $d['head_commit'] ?? [];
    [$ok, $msg] = aggiorna($ramo, $sha, ['sha' => $sha, 'msg' => strtok((string) ($hc['message'] ?? ''), "\n"), 'data' => strtotime((string) ($hc['timestamp'] ?? '')) ?: 0]);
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

function aggiorna_a_mano($nome) {
    $ramo = NOMI[$nome];
    $c = ultimo_commit($ramo);
    [$ok, $msg] = $c ? aggiorna($ramo, $c['sha'], $c) : aggiorna($ramo, 'refs/heads/' . $ramo);
    registro("a mano | $ramo | " . ($c ? substr($c['sha'], 0, 7) . ' | ' : '') . $msg);
    return [$ok, $msg];
}

$nome = (string) ($_GET['ramo'] ?? '');
if ($nome !== '' && !isset(NOMI[$nome])) fine(400, 'Indica ramo=prova oppure ramo=sito.');

if ($nome !== '' && !isset($_GET['pannello'])) {      // risposta in testo (vecchi link)
    [$ok, $msg] = aggiorna_a_mano($nome);
    fine($ok ? 200 : 500, $msg);
}

$base = '?chiave=' . rawurlencode($CHIAVE);
if ($nome !== '') {                                   // pulsante del pannello: aggiorna e torna al pannello
    [$ok, $msg] = aggiorna_a_mano($nome);
    header('Location: ' . $base . '&esito=' . rawurlencode($msg) . '&ok=' . ($ok ? 1 : 0), true, 303);
    exit;
}

pannello($base);

function h($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); }
function quando($t) { return $t ? date('d/m/Y H:i', $t) : '—'; }

function pannello($base) {
    header('Content-Type: text/html; charset=utf-8');
    $stato = leggi_stato();
    $esito = isset($_GET['esito']) ? (string) $_GET['esito'] : '';
    $esitoOk = ($_GET['ok'] ?? '1') === '1';
    $schede = [
        ['nome' => 'prova', 'titolo' => 'Sito di prova', 'cartella' => RAMI[NOMI['prova']], 'testo' => 'Per controllare le novità prima di pubblicarle.'],
        ['nome' => 'sito', 'titolo' => 'Sito vero', 'cartella' => RAMI[NOMI['sito']], 'testo' => 'Quello che vedono tutti.'],
    ];
    $f = __DIR__ . '/aggiorna-registro.php';
    $reg = [];
    foreach (is_file($f) ? array_reverse(array_slice(array_slice(file($f, FILE_IGNORE_NEW_LINES), 1), -8)) : [] as $r) {
        $c = explode(' | ', $r);
        $t = strtotime($c[0] ?? '');
        $chi = array_search($c[2] ?? '', NOMI, true);
        $testo = preg_replace('#^[a-z-]+: #', '', (string) end($c));
        $reg[] = ($t ? date('d/m H:i', $t) : ($c[0] ?? '')) . ' · ' . ($chi === 'sito' ? 'sito vero' : ($chi ?: ($c[2] ?? ''))) . ' · ' . $testo;
    }
    ?><!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="referrer" content="no-referrer">
<meta name="robots" content="noindex, nofollow">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Bussola">
<meta name="theme-color" content="#F4EFE4">
<title>Bussola · Pannello</title>
<style>
  :root { --ink:#1F2A2E; --muted:#6A6F66; --paper:#F4EFE4; --card:#FFFDF8; --line:#E4DCCB; --accent:#D2471C; --forest:#2E6B4F; }
  * { box-sizing: border-box; }
  body { margin:0; background:var(--paper); color:var(--ink); font:16px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", Inter, Roboto, sans-serif; }
  main { max-width:560px; margin:0 auto; padding:max(20px, env(safe-area-inset-top)) 16px 32px; }
  h1 { font:600 26px/1.2 Georgia, "Times New Roman", serif; margin:4px 0 2px; }
  .sub { color:var(--muted); font-size:14px; margin:0 0 18px; }
  .esito { border-radius:14px; padding:12px 14px; margin:0 0 16px; font-size:15px; }
  .esito.ok { background:#E3EFE7; color:#1E4D37; } .esito.ko { background:#F8E1D8; color:#8A2A0C; }
  .card { background:var(--card); border:1px solid var(--line); border-radius:18px; padding:16px; margin:0 0 14px; box-shadow:0 1px 2px rgba(31,42,46,.06); }
  .riga { display:flex; align-items:center; justify-content:space-between; gap:10px; }
  h2 { font-size:18px; margin:0; }
  .cart { color:var(--muted); font:13px ui-monospace, Menlo, monospace; }
  .badge { font-size:12.5px; font-weight:600; padding:4px 10px; border-radius:999px; white-space:nowrap; }
  .b-ok { background:#E3EFE7; color:var(--forest); } .b-new { background:#FBE3D9; color:var(--accent); } .b-nd { background:#EEE9DE; color:var(--muted); }
  .info { font-size:14px; color:var(--muted); margin:10px 0 14px; }
  .info b { color:var(--ink); font-weight:600; }
  .btns { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
  .btn { display:flex; align-items:center; justify-content:center; gap:6px; min-height:48px; border-radius:14px; font-weight:600; font-size:15.5px; text-decoration:none; }
  .btn-pri { background:var(--ink); color:#FAF7F0; } .btn-sec { background:#EFE8DA; color:var(--ink); }
  .btn:active { transform:scale(.98); }
  .btn.busy { opacity:.6; pointer-events:none; }
  h3 { font-size:13px; letter-spacing:.08em; text-transform:uppercase; color:var(--muted); margin:22px 4px 8px; font-weight:600; }
  .reg { font-size:13.5px; line-height:1.5; color:var(--muted); background:var(--card); border:1px solid var(--line); border-radius:14px; padding:10px 14px; }
  .reg div + div { border-top:1px solid var(--line); margin-top:6px; padding-top:6px; }
  .piede { text-align:center; margin-top:18px; font-size:13.5px; }
  .piede a { color:var(--muted); }
</style>
</head>
<body>
<main>
  <h1>Bussola &amp; Cartografia</h1>
  <p class="sub">Pannello di aggiornamento · salva questa pagina nei preferiti</p>
<?php if ($esito !== ''): ?>
  <div class="esito <?= $esitoOk ? 'ok' : 'ko' ?>"><?= $esitoOk ? 'Fatto · ' : 'Problema · ' ?><?= h(preg_replace(['#^bussola-prova: #', '#^bussola: #'], ['sito di prova: ', 'sito vero: '], $esito)) ?></div>
<?php endif; ?>
<?php foreach ($schede as $sc):
    $ramo = NOMI[$sc['nome']];
    $gh = ultimo_commit($ramo);
    $st = $stato[$ramo] ?? null;
    if (!$gh || !$st || empty($st['sha'])) { $badge = ['b-nd', $gh ? 'Da aggiornare una prima volta' : 'Confronto non disponibile']; }
    elseif ($gh['sha'] === $st['sha']) { $badge = ['b-ok', 'Aggiornato']; }
    else { $badge = ['b-new', 'Novità da caricare']; }
?>
  <section class="card">
    <div class="riga">
      <div><h2><?= h($sc['titolo']) ?></h2><div class="cart">/cai/<?= h($sc['cartella']) ?>/</div></div>
      <span class="badge <?= $badge[0] ?>"><?= h($badge[1]) ?></span>
    </div>
    <div class="info">
      <?= h($sc['testo']) ?><br>
      Sul sito: <b><?= $st && $st['msg'] !== '' ? h($st['msg']) : '—' ?></b><?= $st ? ' · aggiornato il ' . quando($st['quando']) : '' ?><br>
      Su GitHub: <b><?= $gh ? h($gh['msg']) : '—' ?></b><?= $gh ? ' · ' . quando($gh['data']) : '' ?>
    </div>
    <div class="btns">
      <a class="btn btn-pri js-agg" href="<?= h($base . '&ramo=' . $sc['nome'] . '&pannello=1') ?>">Aggiorna</a>
      <a class="btn btn-sec" href="<?= h($sc['cartella']) ?>/" target="_blank" rel="noopener noreferrer">Apri ↗</a>
    </div>
  </section>
<?php endforeach; ?>
  <h3>Ultimi aggiornamenti</h3>
  <div class="reg"><?= $reg ? '<div>' . implode('</div><div>', array_map('h', $reg)) . '</div>' : 'Nessuno ancora.' ?></div>
  <p class="piede"><a href="<?= h($base . '&diagnosi=1') ?>">Diagnosi</a></p>
</main>
<script>
  document.querySelectorAll('.js-agg').forEach(a => a.addEventListener('click', () => { a.classList.add('busy'); a.textContent = 'Aggiorno…'; }));
</script>
</body>
</html>
<?php
    exit;
}
