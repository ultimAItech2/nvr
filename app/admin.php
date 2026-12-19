<?php
declare(strict_types=1);

require APP . '/admin_people.php';
require APP . '/admin_content.php';
require APP . '/admin_newsletter.php';

const ROLES = ['admin' => 'Verwaltung', 'redaktion' => 'Redaktion'];
const IDLE = 7200; // signed out after two hours without activity

function admin(string $path): void
{
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https://*.public.blob.vercel-storage.com; style-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    start_session();
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($post && !hash_equals($_SESSION['csrf'], post('csrf'))) {
        http_response_code(400);
        admin_page('Sitzung abgelaufen', '<p>Bitte laden Sie die Seite neu und versuchen Sie es noch einmal.</p>', bare: true);
        return;
    }
    if (!value('SELECT count(*) FROM users')) {
        setup($post);
        return;
    }
    if (preg_match('~^passwort/([a-f0-9]{48})$~', $path, $m)) {
        set_password_page($m[1], $post);
        return;
    }
    if ($path === 'passwort-vergessen') {
        forgot_page($post);
        return;
    }
    $user = current_user();
    if (!$user) {
        login_page($post, $path);
        return;
    }
    if ($path === 'abmelden' && $post) {
        session_destroy();
        redirect('/admin/anmelden');
    }
    $routes = [
        '' => fn() => dashboard($user),
        'anfragen' => 'requests_list', 'anfragen/(\d+)' => 'request_page',
        'mitglieder' => 'members_list', 'mitglieder/(neu|\d+)' => 'member_page', 'mitglieder/export' => 'members_export', 'mitglieder/import' => 'members_import',
        'vorstand' => 'people_list_page', 'vorstand/(neu|\d+)' => 'person_page',
        'termine' => 'events_list', 'termine/(neu|\d+)' => 'event_page',
        'berichte' => 'news_list', 'berichte/(neu|\d+)' => 'news_page',
        'newsletter' => 'newsletters_list', 'newsletter/(neu|\d+)' => 'newsletter_page', 'newsletter/(\d+)/senden' => 'newsletter_send',
        'newsletter/(\d+)/vorschau' => 'newsletter_preview', 'newsletter/empfaenger' => 'subscribers_page',
        'benutzer' => 'users_list', 'benutzer/(neu|\d+)' => 'user_page', 'konto' => fn() => account_page($user, $post),
    ];
    // People data (requests, members, subscribers, accounts) is only for the 'Verwaltung' role.
    $restricted = '~^(anfragen|mitglieder|benutzer|newsletter/empfaenger)~';
    foreach ($routes as $pattern => $handler) {
        if (preg_match("~^$pattern$~", $path, $m)) {
            if ($user['role'] !== 'admin' && preg_match($restricted, $path)) {
                http_response_code(403);
                admin_page('Kein Zugriff', '<p>Dieser Bereich ist der Verwaltung vorbehalten.</p>');
                return;
            }
            $handler(...array_slice($m, 1));
            return;
        }
    }
    http_response_code(404);
    admin_page('Nicht gefunden', '<p>Diese Seite gibt es nicht.</p>');
}

/* ---------- sessions and accounts ---------- */

function start_session(): void
{
    session_name('nvr_admin');
    session_set_cookie_params(['path' => '/admin', 'httponly' => true, 'samesite' => 'Strict', 'secure' => is_https()]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    if (is_pg()) {
        session_set_save_handler(new DatabaseSessions(), true);
    }
    session_start();
    $_SESSION['csrf'] ??= token();
}

/** Sessions in the database, for hosts where each request may run on a fresh machine (Vercel). */
final class DatabaseSessions implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        return (string) value('SELECT data FROM sessions WHERE id = ? AND at > ?', [hash('sha256', $id), time() - IDLE]);
    }

    public function write(string $id, string $data): bool
    {
        query('INSERT INTO sessions (id, data, at) VALUES (?, ?, ?) ON CONFLICT (id) DO UPDATE SET data = excluded.data, at = excluded.at', [hash('sha256', $id), $data, time()]);
        return true;
    }

    public function destroy(string $id): bool
    {
        query('DELETE FROM sessions WHERE id = ?', [hash('sha256', $id)]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return query('DELETE FROM sessions WHERE at < ?', [time() - max($max_lifetime, IDLE)])->rowCount();
    }

    /** Strict mode: an id the server did not hand out is replaced by a new one. */
    public function validateId(string $id): bool
    {
        return (bool) value('SELECT 1 FROM sessions WHERE id = ? AND at > ?', [hash('sha256', $id), time() - IDLE]);
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }
}

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (isset($_SESSION['uid']) && time() - ($_SESSION['seen'] ?? 0) < IDLE) {
        $found = row('SELECT * FROM users WHERE id = ?', [$_SESSION['uid']]);
        // Changing a password or role changes session_key and signs out every other session.
        if ($found && $found['password_hash'] && hash_equals($found['session_key'], $_SESSION['key'] ?? '')) {
            $user = $found;
            $_SESSION['seen'] = time();
        }
    }
    if (!$user && isset($_SESSION['uid'])) {
        unset($_SESSION['uid'], $_SESSION['key']);
        flash('Sie wurden abgemeldet. Bitte melden Sie sich neu an.');
    }
    return $user;
}

function sign_in(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $user['id'];
    $_SESSION['key'] = $user['session_key'];
    $_SESSION['seen'] = time();
    $_SESSION['csrf'] = token();
    update('users', (int) $user['id'], ['last_login' => now()]);
}

/** Private entries mention people's data and are only shown to the Verwaltung role. */
function log_activity(string $text, bool $private = false): void
{
    insert('activity', ['at' => now(), 'user_name' => current_user()['name'] ?? 'System', 'text' => $text, 'private' => (int) $private]);
    query('DELETE FROM activity WHERE id NOT IN (SELECT id FROM activity ORDER BY id DESC LIMIT 500)');
}

function flash(string $text, string $kind = 'ok'): void
{
    $_SESSION['flash'][] = [$kind, $text];
}

function password_problem(string $password, string $repeat): string
{
    if (mb_strlen($password) < 12) {
        return 'Das Passwort braucht mindestens 12 Zeichen.';
    }
    if ($password !== $repeat) {
        return 'Die beiden Passwörter stimmen nicht überein.';
    }
    return '';
}

function setup(bool $post): void
{
    // Where files are not kept (Vercel) the code comes from the environment variable NVR_SETUP_CODE.
    $file = data_dir() . '/einrichtungscode.txt';
    $code = strtoupper(trim((string) getenv('NVR_SETUP_CODE')));
    if ($code === '' && !is_file($file)) {
        file_put_contents($file, strtoupper(substr(token(), 0, 12)) . "\n", LOCK_EX);
        chmod($file, 0600);
    }
    $code = $code ?: trim(file_get_contents($file));
    $where = getenv('NVR_SETUP_CODE') ? 'in der Umgebungsvariablen <code>NVR_SETUP_CODE</code> des Vercel-Projekts' : 'auf dem Server in der Datei <code>data/einrichtungscode.txt</code>';
    $error = '';
    if ($post) {
        $error = strlen($code) < 12 || !hash_equals($code, strtoupper(line('code'))) ? 'Der Einrichtungscode stimmt nicht.'
            : (!is_email(line('email')) ? 'Bitte geben Sie eine gültige E-Mail-Adresse ein.'
            : (line('name') === '' ? 'Bitte geben Sie Ihren Namen ein.' : password_problem(post('password', 200), post('repeat', 200))));
        if (!$error && throttled('setup', 10, 3600)) {
            $error = 'Zu viele Versuche. Bitte warten Sie eine Stunde.';
        }
        throttle_hit('setup');
        if (!$error) {
            $id = insert('users', ['email' => line('email'), 'name' => line('name'), 'role' => 'admin', 'session_key' => token(),
                'password_hash' => password_hash(post('password', 200), PASSWORD_DEFAULT), 'created_at' => now()]);
            @unlink($file);
            sign_in(row('SELECT * FROM users WHERE id = ?', [$id]));
            log_activity('Verwaltungsbereich eingerichtet');
            flash('Willkommen. Ihr Zugang ist eingerichtet.');
            redirect('/admin/');
        }
    }
    admin_page('Verwaltung einrichten', ($error ? '<p class="alert bad" role="alert">' . e($error) . '</p>' : '')
        . '<p>Legen Sie den ersten Zugang an. Den Einrichtungscode finden Sie ' . $where . '. Er gilt nur für diesen ersten Zugang.</p>'
        . '<form method="post" class="stack">' . csrf() . field('Einrichtungscode', 'code', '', 'required autocomplete="off"') . field('Ihr Name', 'name', line('name'), 'required autocomplete="name"')
        . field('E-Mail-Adresse', 'email', line('email'), 'type="email" required autocomplete="email"') . password_fields() . '<button class="btn primary">Zugang anlegen</button></form>', bare: true);
}

function password_fields(): string
{
    return field('Neues Passwort', 'password', '', 'type="password" required minlength="12" autocomplete="new-password"', 'Mindestens 12 Zeichen. Ein Satz aus mehreren Wörtern ist sicher und gut zu merken.')
        . field('Passwort wiederholen', 'repeat', '', 'type="password" required minlength="12" autocomplete="new-password"');
}

function login_page(bool $post, string $path): void
{
    $error = '';
    if ($post && $path === 'anmelden') {
        $email = mb_strtolower(line('email'));
        if (throttled("login:$email", 5, 900) || throttled('login:' . client_ip(), 20, 900)) {
            $error = 'Zu viele Fehlversuche. Bitte warten Sie 15 Minuten.';
        } else {
            $user = row('SELECT * FROM users WHERE email = ?', [$email]);
            $hash = $user['password_hash'] ?? '$2y$10$0123456789012345678901uL0Z8jJBj9zp1uP1qqU5/5OMYdBhzEq'; // same work when the account is unknown
            if (password_verify(post('password', 200), $hash) && $user && $user['password_hash']) {
                if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
                    update('users', (int) $user['id'], ['password_hash' => password_hash(post('password', 200), PASSWORD_DEFAULT)]);
                }
                sign_in($user);
                $next = $_SESSION['next'] ?? '/admin/';
                unset($_SESSION['next']);
                redirect($next);
            }
            throttle_hit("login:$email");
            throttle_hit('login:' . client_ip());
            $error = 'E-Mail-Adresse oder Passwort stimmen nicht.';
        }
    } elseif (!$post && $path !== 'anmelden') {
        $_SESSION['next'] = '/admin/' . $path;
        redirect('/admin/anmelden');
    }
    admin_page('Anmelden', ($error ? '<p class="alert bad" role="alert">' . e($error) . '</p>' : '')
        . '<form method="post" action="/admin/anmelden" class="stack">' . csrf() . field('E-Mail-Adresse', 'email', line('email'), 'type="email" required autofocus autocomplete="username"')
        . field('Passwort', 'password', '', 'type="password" required autocomplete="current-password"') . '<button class="btn primary">Anmelden</button></form>'
        . '<p class="aside"><a href="/admin/passwort-vergessen">Passwort vergessen?</a></p>', bare: true);
}

function forgot_page(bool $post): void
{
    if ($post) {
        $email = line('email');
        $user = is_email($email) ? row('SELECT * FROM users WHERE email = ?', [$email]) : null;
        if ($user && !throttled("reset:$email", 3, 3600)) {
            throttle_hit("reset:$email");
            try {
                send_mail($user['email'], 'Neues Passwort für die Vereinsverwaltung', "Moin $user[name],\n\nüber diesen Link vergeben Sie ein neues Passwort. Er gilt eine Stunde:\n\n"
                    . password_link((int) $user['id'], 3600) . "\n\nSie haben das nicht angefordert? Dann ignorieren Sie diese E-Mail. Ihr Passwort bleibt unverändert.\n");
            } catch (RuntimeException $error) {
                error_log('Reset mail failed: ' . $error->getMessage());
            }
        }
        admin_page('E-Mail unterwegs', '<p>Wenn es zu dieser Adresse einen Zugang gibt, kommt gleich eine E-Mail mit einem Link. Er gilt eine Stunde.</p><p class="aside"><a href="/admin/anmelden">Zur Anmeldung</a></p>', bare: true);
        return;
    }
    admin_page('Passwort vergessen', '<p>Wir schicken Ihnen einen Link, mit dem Sie ein neues Passwort vergeben.</p><form method="post" class="stack">' . csrf()
        . field('E-Mail-Adresse', 'email', '', 'type="email" required autocomplete="username"') . '<button class="btn primary">Link anfordern</button></form><p class="aside"><a href="/admin/anmelden">Zur Anmeldung</a></p>', bare: true);
}

/** One-time link for invitations (7 days) and resets (1 hour). Only a hash is stored. */
function password_link(int $user, int $seconds): string
{
    $token = token();
    query('DELETE FROM tokens WHERE user_id = ? OR expires_at < ?', [$user, time()]);
    insert('tokens', ['user_id' => $user, 'hash' => hash('sha256', $token), 'expires_at' => time() + $seconds]);
    return config('url') . "/admin/passwort/$token";
}

function set_password_page(string $token, bool $post): void
{
    $found = row('SELECT u.* FROM tokens t JOIN users u ON u.id = t.user_id WHERE t.hash = ? AND t.expires_at > ?', [hash('sha256', $token), time()]);
    if (!$found) {
        admin_page('Link abgelaufen', '<p>Dieser Link ist nicht mehr gültig. Fordern Sie einen neuen an oder bitten Sie die Verwaltung um eine neue Einladung.</p><p class="aside"><a href="/admin/passwort-vergessen">Neuen Link anfordern</a></p>', bare: true);
        return;
    }
    $error = $post ? password_problem(post('password', 200), post('repeat', 200)) : '';
    if ($post && !$error) {
        update('users', (int) $found['id'], ['password_hash' => password_hash(post('password', 200), PASSWORD_DEFAULT), 'session_key' => token()]);
        query('DELETE FROM tokens WHERE user_id = ?', [$found['id']]);
        sign_in(row('SELECT * FROM users WHERE id = ?', [$found['id']]));
        log_activity('Passwort gesetzt');
        flash('Ihr Passwort ist gespeichert.');
        redirect('/admin/');
    }
    admin_page('Passwort vergeben', ($error ? '<p class="alert bad" role="alert">' . e($error) . '</p>' : '') . '<p>Zugang für <strong>' . e($found['email']) . '</strong></p><form method="post" class="stack">'
        . csrf() . '<input type="hidden" name="username" autocomplete="username" value="' . e($found['email']) . '">' . password_fields() . '<button class="btn primary">Passwort speichern</button></form>', bare: true);
}

/* ---------- page frame and form parts ---------- */

function csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function field(string $label, string $name, string $value, string $attrs = '', string $hint = ''): string
{
    $id = 'f-' . $name;
    $type = preg_match('/type="(\w+)"/', $attrs) ? '' : 'type="text" ';
    return "<div class=\"field\"><label for=\"$id\">" . e($label) . '</label>' . ($hint ? "<p class=\"hint\" id=\"$id-hint\">" . e($hint) . '</p>' : '')
        . "<input id=\"$id\" name=\"$name\" {$type}value=\"" . e($value) . "\" $attrs" . ($hint ? " aria-describedby=\"$id-hint\"" : '') . '></div>';
}

function area(string $label, string $name, string $value, int $rows = 5, string $hint = '', string $attrs = ''): string
{
    $id = 'f-' . $name;
    return "<div class=\"field\"><label for=\"$id\">" . e($label) . '</label>' . ($hint ? "<p class=\"hint\" id=\"$id-hint\">" . $hint . '</p>' : '')
        . "<textarea id=\"$id\" name=\"$name\" rows=\"$rows\" $attrs" . ($hint ? " aria-describedby=\"$id-hint\"" : '') . '>' . e($value) . '</textarea></div>';
}

function choice(string $label, string $name, array $options, string $value, string $attrs = ''): string
{
    $html = '';
    foreach ($options as $key => $text) {
        $html .= '<option value="' . e($key) . '"' . ((string) $key === $value ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    return "<div class=\"field\"><label for=\"f-$name\">" . e($label) . "</label><select id=\"f-$name\" name=\"$name\" $attrs>$html</select></div>";
}

function check(string $label, string $name, bool $on, string $hint = ''): string
{
    return "<label class=\"check\"><input type=\"checkbox\" name=\"$name\" value=\"1\"" . ($on ? ' checked' : '') . '><span>' . e($label) . ($hint ? '<small>' . e($hint) . '</small>' : '') . '</span></label>';
}

function markup_hint(): string
{
    return 'Leerzeile = neuer Absatz · <code>**fett**</code> · <code>[Linktext](https://…)</code> · Zeilen mit <code>- </code> werden eine Liste';
}

function badge(string $text, string $kind = ''): string
{
    return "<span class=\"badge $kind\">" . e($text) . '</span>';
}

/** Posts action=delete to the current page after the browser asked once more. */
function delete_button(string $label, string $question): string
{
    return '<form method="post" class="inline" data-confirm="' . e($question) . '">' . csrf() . '<input type="hidden" name="action" value="delete"><button class="btn danger">' . e($label) . '</button></form>';
}

function admin_page(string $title, string $body, string $actions = '', bool $bare = false, string $back = ''): void
{
    $flash = '';
    foreach ($_SESSION['flash'] ?? [] as [$kind, $text]) {
        $flash .= "<p class=\"alert $kind\" role=\"status\">" . e($text) . '</p>';
    }
    unset($_SESSION['flash']);
    $user = $bare ? null : current_user();
    $nav = '';
    if ($user) {
        $open = (int) value("SELECT count(*) FROM requests WHERE status = 'neu'");
        $here = '/' . trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
        $items = ['/admin' => ['Übersicht', 'home']];
        if ($user['role'] === 'admin') {
            $items += ['/admin/anfragen' => ['Anfragen', 'inbox', $open], '/admin/mitglieder' => ['Mitglieder', 'people']];
        }
        $items += ['/admin/vorstand' => ['Vorstand', 'person'], '/admin/termine' => ['Termine', 'calendar'], '/admin/berichte' => ['Berichte', 'news'], '/admin/newsletter' => ['Newsletter', 'mail']];
        if ($user['role'] === 'admin') {
            $items['/admin/benutzer'] = ['Zugänge', 'key'];
        }
        foreach ($items as $href => [$label, $symbol]) {
            $active = $href === '/admin' ? $here === '/admin' : str_starts_with($here, $href);
            $count = ($items[$href][2] ?? 0) ? '<b class="count" aria-label="' . $items[$href][2] . ' neu">' . $items[$href][2] . '</b>' : '';
            $nav .= "<a href=\"$href" . ($href === '/admin' ? '/' : '') . '"' . ($active ? ' aria-current="page"' : '') . '>' . admin_icon($symbol) . "<span>$label</span>$count</a>";
        }
    }
    $version = filemtime(PUB . '/admin/admin.css') . filemtime(PUB . '/admin/admin.js');
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . e($title) . ' · Vereinsverwaltung</title>'
        . "<link rel=\"icon\" href=\"/assets/kompass.png\"><link rel=\"stylesheet\" href=\"/admin/admin.css?v=$version\"><script defer src=\"/admin/admin.js?v=$version\"></script></head><body class=\"" . ($bare ? 'bare' : 'app') . '">'
        . admin_symbols()
        . ($user ? '<header class="side"><a class="logo" href="/admin/"><img src="/assets/kompass.png" alt=""><span>Vereinsverwaltung<small>Nautischer Verein Rostock</small></span></a>'
            . "<nav aria-label=\"Verwaltung\">$nav</nav><div class=\"me\"><a href=\"/admin/konto\">" . admin_icon('person') . '<span>' . e($user['name']) . '<small>' . ROLES[$user['role']] . '</small></span></a>'
            . '<a href="/" target="_blank" rel="noopener">' . admin_icon('external') . '<span>Website ansehen</span></a><form method="post" action="/admin/abmelden">' . csrf() . '<button>' . admin_icon('logout') . '<span>Abmelden</span></button></form></div></header>'
            : '<header class="bare-head"><img src="/assets/kompass.png" alt=""><span>Nautischer Verein Rostock<small>Vereinsverwaltung</small></span></header>')
        . '<main id="inhalt"><div class="head">' . ($back ? "<a class=\"back\" href=\"$back\">" . admin_icon('back') . 'Zurück</a>' : '') . '<h1>' . e($title) . "</h1><div class=\"actions\">$actions</div></div>$flash$body</main></body></html>";
}

function admin_icon(string $name): string
{
    return "<svg class=\"i\" aria-hidden=\"true\"><use href=\"#i-$name\"/></svg>";
}

function admin_symbols(): string
{
    $paths = [
        'home' => 'M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z', 'inbox' => 'M3 13h5l1.5 3h5L16 13h5M5 4h14l2 9v7H3v-7z', 'people' => 'M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M22 19v-1a4 4 0 0 0-3-3.9M16 3.1a3.5 3.5 0 0 1 0 6.8',
        'person' => 'M20 21v-1a5 5 0 0 0-5-5H9a5 5 0 0 0-5 5v1M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8', 'calendar' => 'M4 6h16v15H4zM4 10h16M8 3v5M16 3v5', 'news' => 'M5 4h14v16H5zM9 8h6M9 12h6M9 16h3',
        'mail' => 'M3 5h18v14H3zM3 6l9 7 9-7', 'key' => 'M14.5 9.5a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0M13 12.5l8 8M18 17.5l2-2M15.5 15l2-2', 'external' => 'M14 4h6v6M20 4l-9 9M18 14v6H4V6h6',
        'logout' => 'M15 4h5v16h-5M10 17l5-5-5-5M15 12H3', 'back' => 'M20 12H5m6-6-6 6 6 6', 'up' => 'M12 19V5m-6 6 6-6 6 6', 'down' => 'M12 5v14m-6-6 6 6 6-6', 'plus' => 'M12 5v14M5 12h14',
        'download' => 'M12 4v11m-5-5 5 5 5-5M4 20h16', 'upload' => 'M12 16V4m-5 5 5-5 5 5M4 20h16', 'search' => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14M21 21l-5-5',
    ];
    return '<svg width="0" height="0" class="symbols" aria-hidden="true">' . implode('', array_map(fn($k, $d) => "<symbol id=\"i-$k\" viewBox=\"0 0 24 24\"><path d=\"$d\"/></symbol>", array_keys($paths), $paths)) . '</svg>';
}

/* ---------- overview ---------- */

function dashboard(array $user): void
{
    $admin = $user['role'] === 'admin';
    $next = row("SELECT * FROM events WHERE published = 1 AND date >= substr(?, 1, length(date)) ORDER BY date, time LIMIT 1", [date('Y-m-d')]);
    $cards = '';
    if ($admin) {
        $open = (int) value("SELECT count(*) FROM requests WHERE status = 'neu'");
        $cards .= stat_card('/admin/anfragen', 'Neue Anfragen', (string) $open, $open ? 'warten auf Bearbeitung' : 'alles erledigt', $open ? 'attention' : '', 'inbox');
        $cards .= stat_card('/admin/mitglieder', 'Mitglieder', (string) value("SELECT count(*) FROM members WHERE status = 'aktiv'"), 'aktiv', '', 'people');
    }
    $cards .= stat_card('/admin/newsletter', 'Newsletter-Empfänger', (string) count(newsletter_recipients('newsletter')), 'Mitglieder und Abonnenten', '', 'mail');
    $cards .= stat_card('/admin/termine', 'Nächster Termin', $next ? short_date($next['date']) : '–', $next ? $next['title'] : 'Kein Termin angekündigt', '', 'calendar');
    $quick = ['/admin/termine/neu' => ['Termin anlegen', 'calendar'], '/admin/berichte/neu' => ['Bericht schreiben', 'news'], '/admin/newsletter/neu' => ['Newsletter schreiben', 'mail']];
    if ($admin) {
        $quick['/admin/mitglieder/neu'] = ['Mitglied eintragen', 'people'];
    }
    $body = "<div class=\"stats\">$cards</div><nav class=\"quick\" aria-label=\"Schnellzugriff\">" . implode('', array_map(fn($href, $q) => "<a href=\"$href\">" . admin_icon($q[1]) . '<span>' . $q[0] . '</span>' . admin_icon('plus') . '</a>', array_keys($quick), $quick)) . '</nav><div class="dash">';
    if ($admin) {
        $latest = rows("SELECT * FROM requests ORDER BY CASE status WHEN 'neu' THEN 0 ELSE 1 END, id DESC LIMIT 6");
        $body .= '<section class="panel"><div class="panel-head"><h2>Letzte Anfragen</h2><a href="/admin/anfragen">Alle Anfragen</a></div>' . ($latest ? requests_table($latest) : '<p class="empty">Noch keine Anfragen.</p>') . '</section>';
    }
    $log = rows('SELECT * FROM activity' . ($admin ? '' : ' WHERE private = 0') . ' ORDER BY id DESC LIMIT 8');
    $body .= '<section class="panel"><div class="panel-head"><h2>Zuletzt geändert</h2></div>' . ($log ? '<ul class="log">' . implode('', array_map(fn($a) => '<li><time>' . e(date('d.m. H:i', strtotime($a['at'])))
        . '</time><span>' . e($a['text']) . '</span><small>' . e($a['user_name']) . '</small></li>', $log)) . '</ul>' : '<p class="empty">Noch keine Änderungen.</p>') . '</section></div>';
    $hour = (int) date('G');
    admin_page(($hour < 11 ? 'Moin' : ($hour < 18 ? 'Hallo' : 'Guten Abend')) . ', ' . explode(' ', $user['name'])[0], $body);
}

function stat_card(string $href, string $label, string $number, string $note, string $class = '', string $icon = ''): string
{
    return "<a class=\"stat $class\" href=\"$href\">" . ($icon ? '<i class="stat-icon">' . admin_icon($icon) . '</i>' : '') . '<span>' . e($label) . '</span><strong>' . e($number) . '</strong><small>' . e($note) . '</small></a>';
}

/* ---------- accounts ---------- */

function users_list(): void
{
    $rows = '';
    foreach (rows('SELECT * FROM users ORDER BY name') as $u) {
        $rows .= "<tr><td><a href=\"/admin/benutzer/$u[id]\">" . e($u['name']) . '</a></td><td>' . e($u['email']) . '</td><td>' . ROLES[$u['role']] . '</td><td>'
            . ($u['password_hash'] ? ($u['last_login'] ? e(date('d.m.Y', strtotime($u['last_login']))) : 'noch nie') : badge('Einladung offen', 'warn')) . '</td></tr>';
    }
    admin_page('Zugänge', '<p class="intro">Wer sich hier anmelden darf. <strong>Verwaltung</strong> sieht alles, auch Mitglieder und Anfragen. <strong>Redaktion</strong> pflegt Vorstand, Termine, Berichte und Newsletter.</p>'
        . "<div class=\"table\"><table><thead><tr><th>Name</th><th>E-Mail</th><th>Rolle</th><th>Zuletzt angemeldet</th></tr></thead><tbody>$rows</tbody></table></div>",
        '<a class="btn primary" href="/admin/benutzer/neu">' . admin_icon('plus') . 'Zugang anlegen</a>');
}

function user_page(string $id): void
{
    $user = $id === 'neu' ? null : row('SELECT * FROM users WHERE id = ?', [$id]);
    if ($id !== 'neu' && !$user) {
        redirect('/admin/benutzer');
    }
    $me = current_user();
    $admins = (int) value("SELECT count(*) FROM users WHERE role = 'admin'");
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = post('action');
        if ($action === 'delete' && $user) {
            if ($user['id'] === $me['id']) {
                $error = 'Ihren eigenen Zugang können Sie hier nicht löschen.';
            } else {
                query('DELETE FROM users WHERE id = ?', [$user['id']]);
                log_activity("Zugang von $user[name] gelöscht", true);
                flash('Zugang gelöscht.');
                redirect('/admin/benutzer');
            }
        } elseif ($action === 'invite' && $user) {
            $link = password_link((int) $user['id'], 7 * 86400);
            $sent = invite_mail($user, $link);
            $_SESSION['invite'] = $link;
            flash($sent ? 'Neuer Link erstellt und per E-Mail verschickt.' : 'Neuer Link erstellt. Die E-Mail ließ sich nicht senden, bitte geben Sie den Link selbst weiter.', $sent ? 'ok' : 'warn');
            redirect("/admin/benutzer/$user[id]");
        } else {
            $data = ['name' => line('name'), 'email' => mb_strtolower(line('email')), 'role' => line('role')];
            $taken = value('SELECT id FROM users WHERE email = ? AND id != ?', [$data['email'], $user['id'] ?? 0]);
            $error = $data['name'] === '' ? 'Bitte geben Sie einen Namen ein.' : (!is_email($data['email']) ? 'Bitte geben Sie eine gültige E-Mail-Adresse ein.'
                : ($taken ? 'Für diese Adresse gibt es schon einen Zugang.' : (!isset(ROLES[$data['role']]) ? 'Bitte wählen Sie eine Rolle.'
                : ($user && $user['role'] === 'admin' && $data['role'] !== 'admin' && $admins < 2 ? 'Es muss mindestens einen Zugang mit der Rolle Verwaltung geben.' : ''))));
            if (!$error && $user) {
                $changed = $data['role'] !== $user['role'] || $data['email'] !== $user['email'];
                update('users', (int) $user['id'], $data + ($changed ? ['session_key' => token()] : []));
                if ($changed && $user['id'] === $me['id']) {
                    $_SESSION['key'] = value('SELECT session_key FROM users WHERE id = ?', [$user['id']]);
                }
                log_activity("Zugang von $data[name] geändert", true);
                flash('Gespeichert.');
                redirect('/admin/benutzer');
            }
            if (!$error) {
                $new = insert('users', $data + ['session_key' => token(), 'created_at' => now()]);
                $link = password_link($new, 7 * 86400);
                $sent = invite_mail(row('SELECT * FROM users WHERE id = ?', [$new]), $link);
                $_SESSION['invite'] = $link;
                log_activity("Zugang für $data[name] angelegt", true);
                flash($sent ? 'Zugang angelegt. Die Einladung ist per E-Mail unterwegs.' : 'Zugang angelegt. Die E-Mail ließ sich nicht senden, bitte geben Sie den Link selbst weiter.', $sent ? 'ok' : 'warn');
                redirect("/admin/benutzer/$new");
            }
        }
    }
    $u = $user ?? ['name' => '', 'email' => '', 'role' => 'redaktion'];
    if ($error) {
        $u = ['name' => line('name'), 'email' => line('email'), 'role' => line('role')] + $u;
    }
    $invite = '';
    if (isset($_SESSION['invite'])) {
        $invite = '<div class="alert info"><p>Einladungslink, sieben Tage gültig. Nur einmal sichtbar:</p><p class="copy"><input readonly value="' . e($_SESSION['invite']) . '" aria-label="Einladungslink"><button type="button" class="btn" data-copy>Kopieren</button></p></div>';
        unset($_SESSION['invite']);
    }
    $body = $invite . ($error ? '<p class="alert bad" role="alert">' . e($error) . '</p>' : '') . '<form method="post" class="card stack narrow">' . csrf()
        . field('Name', 'name', $u['name'], 'required autocomplete="off"') . field('E-Mail-Adresse', 'email', $u['email'], 'type="email" required autocomplete="off"')
        . choice('Rolle', 'role', ROLES, $u['role']) . '<div class="row"><button class="btn primary">' . ($user ? 'Speichern' : 'Anlegen und einladen') . '</button></div></form>';
    if ($user) {
        $body .= '<div class="card narrow danger-zone"><h2>Zugang</h2><p>' . ($user['password_hash'] ? 'Passwort gesetzt.' : 'Die Einladung wurde noch nicht angenommen.') . ' Ein neuer Link ersetzt alle älteren.</p><div class="row">'
            . "<form method=\"post\" class=\"inline\">" . csrf() . '<input type="hidden" name="action" value="invite"><button class="btn">Neuen Einladungslink senden</button></form>'
            . ($user['id'] !== $me['id'] ? delete_button('Zugang löschen', "Zugang von $user[name] wirklich löschen?") : '') . '</div></div>';
    }
    admin_page($user ? $user['name'] : 'Zugang anlegen', $body, back: '/admin/benutzer');
}

function invite_mail(array $user, string $link): bool
{
    try {
        send_mail($user['email'], 'Ihr Zugang zur Vereinsverwaltung', "Moin $user[name],\n\nfür Sie wurde ein Zugang zur Verwaltung des Nautischen Vereins Rostock angelegt. Über diesen Link vergeben Sie Ihr Passwort. Er gilt sieben Tage:\n\n$link\n\nDanach melden Sie sich hier an: " . config('url') . "/admin/\n");
        return true;
    } catch (RuntimeException $error) {
        error_log('Invite mail failed: ' . $error->getMessage());
        return false;
    }
}

function account_page(array $user, bool $post): void
{
    $error = '';
    if ($post) {
        if (!password_verify(post('current', 200), $user['password_hash'])) {
            $error = 'Das bisherige Passwort stimmt nicht.';
        } elseif (!($error = password_problem(post('password', 200), post('repeat', 200)))) {
            $key = token();
            update('users', (int) $user['id'], ['password_hash' => password_hash(post('password', 200), PASSWORD_DEFAULT), 'session_key' => $key]);
            $_SESSION['key'] = $key;
            log_activity('Eigenes Passwort geändert');
            flash('Neues Passwort gespeichert. Andere Geräte sind jetzt abgemeldet.');
            redirect('/admin/konto');
        }
    }
    admin_page('Mein Zugang', ($error ? '<p class="alert bad" role="alert">' . e($error) . '</p>' : '') . '<div class="card narrow"><dl class="facts"><div><dt>Name</dt><dd>' . e($user['name'])
        . '</dd></div><div><dt>E-Mail</dt><dd>' . e($user['email']) . '</dd></div><div><dt>Rolle</dt><dd>' . ROLES[$user['role']] . '</dd></div></dl></div>'
        . '<form method="post" class="card stack narrow"><h2>Passwort ändern</h2>' . csrf() . '<input type="hidden" name="username" autocomplete="username" value="' . e($user['email']) . '">'
        . field('Bisheriges Passwort', 'current', '', 'type="password" required autocomplete="current-password"') . password_fields() . '<div class="row"><button class="btn primary">Passwort ändern</button></div></form>');
}
