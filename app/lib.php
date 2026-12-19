<?php
declare(strict_types=1);

const APP = __DIR__;
const PUB = APP . '/../public';

date_default_timezone_set('Europe/Berlin');
mb_internal_encoding('UTF-8');

const MEMBER_TYPES = ['einzel' => 'Einzelmitglied', 'ausbildung' => 'In Ausbildung oder Studium', 'korporativ' => 'Korporatives Mitglied', 'ehren' => 'Ehrenmitglied'];
const MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

/* ---------- configuration and database ---------- */

function data_dir(): string
{
    // On Vercel only /tmp is writable; nothing kept there has to last (database, key and setup code come from the environment).
    $dir = getenv('NVR_DATA') ?: (on_vercel() ? '/tmp/nvr' : APP . '/../data');
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
        file_put_contents("$dir/.htaccess", "Require all denied\n");
    }
    return $dir;
}

function config(string $key): string
{
    static $config;
    if ($config === null) {
        $file = data_dir() . '/config.php';
        $config = (is_file($file) ? require $file : []) + require APP . '/config.example.php';
        // Links in e-mails never trust the Host header, except on a local preview.
        if (!is_file($file) && preg_match('/^(127\.0\.0\.1|localhost)(:\d+)?$/', $_SERVER['HTTP_HOST'] ?? '')) {
            $config['url'] = 'http://' . $_SERVER['HTTP_HOST'];
        }
        // Hosts without a config file (Vercel) set these as environment variables.
        foreach (['url' => 'NVR_URL', 'notify' => 'NVR_NOTIFY', 'from' => 'NVR_FROM', 'from_name' => 'NVR_FROM_NAME', 'mail' => 'NVR_MAIL'] as $name => $variable) {
            if (getenv($variable)) {
                $config[$name] = getenv($variable);
            }
        }
        $config['url'] = rtrim($config['url'], '/');
    }
    return $config[$key];
}

/** True on Vercel, where a proxy in front of PHP sets the client address and protocol. */
function on_vercel(): bool
{
    return getenv('VERCEL') === '1';
}

function is_https(): bool
{
    return ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || (on_vercel() && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** Postgres when a database address is set (Vercel with Neon), SQLite in data/ otherwise. */
function database_url(): string
{
    $url = getenv('NVR_DATABASE_URL') ?: getenv('DATABASE_URL') ?: '';
    return preg_match('~^postgres(ql)?://~', $url) ? $url : '';
}

function is_pg(): bool
{
    return database_url() !== '';
}

function db(): PDO
{
    static $pdo;
    if ($pdo) {
        return $pdo;
    }
    if (is_pg()) {
        return $pdo = pg_connect_pdo();
    }
    $file = data_dir() . '/nvr.sqlite';
    $pdo = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 5,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    if (!$pdo->query('PRAGMA user_version')->fetchColumn()) {
        $pdo->exec('BEGIN EXCLUSIVE');
        if (!$pdo->query('PRAGMA user_version')->fetchColumn()) {
            $pdo->exec(file_get_contents(APP . '/schema.sql'));
            require_once APP . '/seed.php';
            seed($pdo);
            $pdo->exec('PRAGMA user_version = 1');
        }
        $pdo->exec('COMMIT');
        @chmod($file, 0600);
    }
    return $pdo;
}

function pg_connect_pdo(): PDO
{
    $url = parse_url(database_url());
    parse_str($url['query'] ?? '', $options);
    $dsn = 'pgsql:host=' . $url['host'] . ';port=' . ($url['port'] ?? 5432) . ';dbname=' . ltrim($url['path'] ?? '/postgres', '/')
        . ';sslmode=' . ($options['sslmode'] ?? 'prefer')
        // Neon finds the database by the host name (SNI); the libpq in vercel-php is too old for that, so name it outright.
        . (preg_match('~^(ep-[a-z0-9-]+?)(-pooler)?\.~', $url['host'], $neon) ? ";options='endpoint=$neon[1]'" : '');
    // Emulated prepares: a pooled connection (PgBouncer) cannot keep server-side prepared statements.
    $pdo = new PDO($dsn, rawurldecode($url['user'] ?? ''), rawurldecode($url['pass'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => true,
    ]);
    $pdo->exec("SET TIME ZONE 'Europe/Berlin'");
    if (!$pdo->query("SELECT to_regclass('public.users')")->fetchColumn()) {
        $pdo->beginTransaction();
        // Two first requests at once: the second waits here and then finds the tables.
        $pdo->exec('SELECT pg_advisory_xact_lock(4711)');
        if (!$pdo->query("SELECT to_regclass('public.users')")->fetchColumn()) {
            $pdo->exec(file_get_contents(APP . '/schema_pg.sql'));
            require_once APP . '/seed.php';
            seed($pdo);
        }
        $pdo->commit();
    }
    return $pdo;
}

function query(string $sql, array $args = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($args);
    return $statement;
}

function rows(string $sql, array $args = []): array
{
    return query($sql, $args)->fetchAll();
}

function row(string $sql, array $args = []): ?array
{
    return query($sql, $args)->fetch() ?: null;
}

function value(string $sql, array $args = []): mixed
{
    return query($sql, $args)->fetchColumn();
}

/** Column names come from the code, never from a request. */
function insert(string $table, array $data): int
{
    $sql = "INSERT INTO $table (" . implode(', ', array_keys($data)) . ') VALUES (' . implode(', ', array_fill(0, count($data), '?')) . ')';
    if ($table === 'throttle') { // the one table without an id
        query($sql, array_values($data));
        return 0;
    }
    if (is_pg()) {
        return (int) query("$sql RETURNING id", array_values($data))->fetchColumn();
    }
    query($sql, array_values($data));
    return (int) db()->lastInsertId();
}

function update(string $table, int $id, array $data): void
{
    query("UPDATE $table SET " . implode(', ', array_map(fn($c) => "$c = ?", array_keys($data))) . ' WHERE id = ?', [...array_values($data), $id]);
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function token(): string
{
    return bin2hex(random_bytes(24));
}

/* ---------- output ---------- */

function e(mixed $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function icon(string $name): string
{
    return '<svg class="icon" aria-hidden="true"><use href="#' . $name . '"/></svg>';
}

/** 2026-03-28 becomes 28. März 2026, 2025-11 becomes November 2025. */
function long_date(string $value): string
{
    return short_date($value) . ($value ? ' ' . substr($value, 0, 4) : '');
}

function short_date(string $value): string
{
    $parts = array_map('intval', explode('-', substr($value, 0, 10)));
    if (count($parts) < 2) {
        return '';
    }
    return (isset($parts[2]) ? $parts[2] . '. ' : '') . MONTHS[$parts[1] - 1];
}

/** Small text format: blank line = paragraph, "## " heading, "- " list, **bold**, [label](address). */
function markup(string $text, string $base = ''): string
{
    $html = '';
    foreach (preg_split('/\n\s*\n/', trim(str_replace("\r", '', $text))) as $block) {
        $lines = array_filter(array_map('trim', explode("\n", $block)), 'strlen');
        if (!$lines) {
            continue;
        }
        if (str_starts_with($block, '## ')) {
            $html .= '<h2>' . inline(substr(array_shift($lines), 3), $base) . '</h2>';
        }
        if ($lines && array_filter($lines, fn($l) => str_starts_with($l, '- ')) === $lines) {
            $html .= '<ul>' . implode('', array_map(fn($l) => '<li>' . inline(substr($l, 2), $base) . '</li>', $lines)) . '</ul>';
        } elseif ($lines) {
            $html .= '<p>' . implode('<br>', array_map(fn($l) => inline($l, $base), $lines)) . '</p>';
        }
    }
    return $html;
}

function inline(string $text, string $base = ''): string
{
    $text = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', e($text));
    return preg_replace_callback('~\[([^\]]+)\]\(((?:https?://|mailto:|/(?!/))[^\s)]*)\)~u',
        fn($m) => '<a href="' . ($m[2][0] === '/' ? $base : '') . $m[2] . '">' . $m[1] . '</a>', $text);
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function slug(string $text): string
{
    $text = strtr(mb_strtolower($text), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'á' => 'a']);
    return substr(trim(preg_replace('/[^a-z0-9]+/', '-', $text), '-'), 0, 80) ?: 'bericht';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name));
    return mb_strtoupper(mb_substr($parts[0], 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
}

/* ---------- input ---------- */

function post(string $key, int $max = 300): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? mb_substr(trim(str_replace("\0", '', mb_scrub($value))), 0, $max) : '';
}

/** One line only, so values are safe in mail headers and CSV rows. */
function line(string $key, int $max = 200): string
{
    return trim(preg_replace('/[\p{C}\s]+/u', ' ', post($key, $max)));
}

function is_email(string $value): bool
{
    return strlen($value) <= 200 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
}

function is_date(string $value): bool
{
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}

/** True when the bucket already holds $limit entries from the last $seconds. */
function throttled(string $bucket, int $limit, int $seconds): bool
{
    query('DELETE FROM throttle WHERE at < ?', [time() - 86400]);
    return (int) value('SELECT count(*) FROM throttle WHERE bucket = ? AND at > ?', [bucket($bucket), time() - $seconds]) >= $limit;
}

function throttle_hit(string $bucket): void
{
    insert('throttle', ['bucket' => bucket($bucket), 'at' => time()]);
}

/** Addresses are stored hashed with a local key and for one day at most. */
function bucket(string $name): string
{
    return hash_hmac('sha256', mb_strtolower($name), secret_key());
}

/** NVR_KEY where files do not last (Vercel), otherwise a key file made on first use. */
function secret_key(): string
{
    if (getenv('NVR_KEY')) {
        return getenv('NVR_KEY');
    }
    $file = data_dir() . '/key';
    if (!is_file($file)) {
        file_put_contents($file, token(), LOCK_EX);
        chmod($file, 0600);
    }
    return file_get_contents($file);
}

function client_ip(): string
{
    // Behind Vercel's proxy REMOTE_ADDR is always 127.0.0.1; the proxy passes the visitor's address on.
    return on_vercel() ? ($_SERVER['HTTP_X_REAL_IP'] ?? '') : ($_SERVER['REMOTE_ADDR'] ?? '');
}

/* ---------- pictures ---------- */

/** Stores an uploaded picture under a random name and returns [path, width, height]. Throws a message for the user.
 *  With $ratio (width / height) the middle of the picture is cut to that shape. */
function store_image(array $upload, string $folder, int $max, float $ratio = 0): array
{
    // Vercel accepts at most 4.5 MB per request, all pictures of one form together.
    $limit = blob_token() ? 4 : 15;
    if (in_array($upload['error'] ?? 4, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($upload['size'] ?? 0) > $limit * 1_000_000) {
        throw new InvalidArgumentException("Das Bild ist zu groß. Bitte wählen Sie eine Datei unter $limit MB.");
    }
    if (($upload['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
        throw new InvalidArgumentException('Das Bild konnte nicht hochgeladen werden. Bitte versuchen Sie es noch einmal.');
    }
    $info = @getimagesize($upload['tmp_name']);
    $open = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'][$info[2] ?? 0] ?? null;
    if (!$open) {
        throw new InvalidArgumentException('Bitte laden Sie ein Bild als JPG, PNG oder WebP hoch.');
    }
    if ($info[0] * $info[1] > 40_000_000) {
        throw new InvalidArgumentException('Das Bild hat zu viele Bildpunkte (höchstens 40 Megapixel).');
    }
    // Drawing the picture again drops metadata and anything hidden in the file.
    $source = @$open($upload['tmp_name']);
    if (!$source) {
        throw new InvalidArgumentException('Die Bilddatei ist beschädigt.');
    }
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $turn = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($upload['tmp_name'])['Orientation'] ?? 1] ?? 0;
        $source = $turn ? imagerotate($source, $turn, 0) : $source;
    }
    [$x, $y, $w, $h] = [0, 0, imagesx($source), imagesy($source)];
    if ($ratio > 0 && abs($w / $h - $ratio) > 0.01) {
        [$cw, $ch] = $w / $h > $ratio ? [(int) round($h * $ratio), $h] : [$w, (int) round($w / $ratio)];
        [$x, $y, $w, $h] = [intdiv($w - $cw, 2), intdiv($h - $ch, 2), $cw, $ch];
    }
    $scale = min(1, $max / max($w, $h));
    [$width, $height] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
    $target = imagecreatetruecolor($width, $height);
    imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
    imagecopyresampled($target, $source, 0, 0, $x, $y, $width, $height, $w, $h);
    if (blob_token()) {
        ob_start();
        imagewebp($target, null, 84);
        return [blob_put("$folder/" . bin2hex(random_bytes(10)) . '.webp', (string) ob_get_clean(), 'image/webp'), $width, $height];
    }
    if (!is_dir(PUB . "/uploads/$folder")) {
        mkdir(PUB . "/uploads/$folder", 0755, true);
    }
    $path = "uploads/$folder/" . bin2hex(random_bytes(10)) . '.webp';
    if (!imagewebp($target, PUB . "/$path", 84)) {
        throw new InvalidArgumentException('Das Bild konnte nicht gespeichert werden. Sind die Schreibrechte für uploads/ gesetzt?');
    }
    return [$path, $width, $height];
}

/** Only deletes uploads, never the pictures shipped with the site. */
function delete_image(string $path): void
{
    if (preg_match('~^uploads/(portraits|news)/[a-f0-9]{20}\.webp$~', $path)) {
        @unlink(PUB . "/$path");
    } elseif (blob_token() && preg_match('~^https://[a-z0-9]+\.public\.blob\.vercel-storage\.com/(portraits|news)/[a-f0-9]{20}\.webp$~', $path)) {
        try {
            blob_request('POST', '/delete', json_encode(['urls' => [$path]]), ['content-type: application/json']);
        } catch (RuntimeException $error) {
            error_log('Blob delete failed: ' . $error->getMessage()); // an orphaned picture does no harm
        }
    }
}

/** Address for an <img>: uploads on Vercel Blob are full URLs, everything else lies below the web root. */
function media(string $path): string
{
    return str_starts_with($path, 'https://') ? $path : '/' . $path;
}

/* ---------- Vercel Blob (pictures on Vercel, where the disk is not kept) ---------- */

function blob_token(): string
{
    return (string) getenv('BLOB_READ_WRITE_TOKEN');
}

/** Stores a public file under a fixed name and returns its URL. */
function blob_put(string $pathname, string $body, string $type): string
{
    try {
        $answer = blob_request('PUT', '/?' . http_build_query(['pathname' => $pathname]), $body,
            ['x-vercel-blob-access: public', "x-content-type: $type", 'x-add-random-suffix: 0', 'x-cache-control-max-age: 31536000']);
    } catch (RuntimeException) {
        $answer = [];
    }
    if (!preg_match('~^https://[a-z0-9]+\.public\.blob\.vercel-storage\.com/~', $answer['url'] ?? '')) {
        throw new InvalidArgumentException('Das Bild konnte nicht gespeichert werden. Bitte versuchen Sie es noch einmal.');
    }
    return $answer['url'];
}

function blob_request(string $method, string $path, string $body, array $headers): array
{
    $curl = curl_init('https://vercel.com/api/blob' . $path);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => [...$headers, 'authorization: Bearer ' . blob_token(), 'x-api-version: 13'],
    ]);
    $answer = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($answer === false || $status >= 300) {
        error_log("Blob $method $path: HTTP $status " . mb_substr((string) $answer, 0, 300));
        throw new RuntimeException('Der Bildspeicher hat nicht geantwortet');
    }
    return json_decode((string) $answer, true) ?: [];
}
