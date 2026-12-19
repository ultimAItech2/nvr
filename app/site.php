<?php
declare(strict_types=1);

const CLUB = 'Nautischer Verein Rostock e.V.';

// address: [title, description]. The text is in views/site/<address>.html or .php.
const PAGES = [
    '' => [CLUB, 'Der Nautische Verein Rostock e.V. verbindet Seefahrende und Seefahrtbegeisterte seit 1990. Entdecken Sie Vereinsabende, praktische Ausbildung und Mitgliedschaft.'],
    'verein' => ['Über den Verein', 'Wer wir sind, wofür wir uns einsetzen und wie wir im Deutschen Nautischen Verein mitarbeiten.'],
    'mitgliedschaft' => ['Mitgliedschaft', 'Beiträge, Leistungen und der Weg in den Nautischen Verein Rostock e.V.'],
    'vorstand' => ['Vorstand', 'Vorstand, Beirat und Kassenprüfer des Nautischen Vereins Rostock e.V. mit Kontaktdaten.'],
    'veranstaltungen' => ['Veranstaltungen', 'Vorträge, Unternehmensbesuche und Ausfahrten des Nautischen Vereins Rostock e.V.'],
    'neuigkeiten' => ['Neuigkeiten', 'Neues aus dem Verein und Berichte von vergangenen Veranstaltungen.'],
    'seemannschaft-lernen' => ['Seemannschaft lernen', 'Wie Rostocker Seefahrtstudierende vor dem ersten Bordpraktikum die Grundlagen der Seemannschaft lernen.'],
    'kontakt' => ['Kontakt', 'So erreichen Sie den Nautischen Verein Rostock e.V.'],
    'mitglied-werden' => ['Mitglied werden', 'Antrag auf Mitgliedschaft im Nautischen Verein Rostock e.V.'],
    'impressum' => ['Impressum und Datenschutz', 'Anbieterkennzeichnung, Datenschutz und Bildnachweise des Nautischen Vereins Rostock e.V.'],
];

function site(string $path): void
{
    $key = trim($path, '/');
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if (preg_match('~^newsletter/(bestaetigen|abmelden)/([a-f0-9]{48})$~', $key, $m)) {
        newsletter_link($m[1], $m[2], $post);
        return;
    }
    if ($key === 'newsletter') {
        $post ? subscribe() : redirect('/neuigkeiten/#newsletter');
        return;
    }
    if (preg_match('~^veranstaltungen/(\d+)\.ics$~', $key, $m) && ($event = row('SELECT * FROM events WHERE id = ? AND published = 1', [$m[1]]))) {
        calendar_file($event);
        return;
    }
    if ($key === 'events' || str_starts_with($key, 'events/')) { // single event pages of the old WordPress site
        header('Location: /veranstaltungen/', true, 301);
        return;
    }
    if ($key !== '' && !str_ends_with($path, '/')) {
        redirect("/$key/");
    }
    if (isset(PAGES[$key])) {
        $state = ['errors' => [], 'sent' => isset($_GET['gesendet'])];
        if ($post && in_array($key, ['kontakt', 'mitglied-werden'], true)) {
            $state['errors'] = receive_request($key === 'kontakt' ? 'nachricht' : 'antrag');
        }
        page($key, ...PAGES[$key], content: view($key ?: 'index', $state));
        return;
    }
    if (preg_match('~^(\d{4})/(\d\d)/(\d\d)/([a-z0-9-]+)$~', $key, $m)
        && ($item = row('SELECT * FROM news WHERE date = ? AND slug = ? AND published = 1', ["$m[1]-$m[2]-$m[3]", $m[4]]))) {
        page('neuigkeiten', $item['title'], $item['teaser'], article($item), true);
        return;
    }
    http_response_code(404);
    message('Seite nicht gefunden', 'Diese Adresse gibt es nicht oder nicht mehr.', '<a class="button" href="/">Zur Startseite ' . icon('arrow') . '</a>');
}

/* ---------- page output ---------- */

function view(string $name, array $state = []): string
{
    $file = APP . "/views/site/$name";
    if (is_file("$file.php")) {
        extract($state);
        ob_start();
        require "$file.php";
        $html = ob_get_clean();
    } else {
        $html = file_get_contents("$file.html");
    }
    // {{name}} calls block_name(), only for the blocks a page really uses.
    return preg_replace_callback('/\{\{(\w+)\}\}/', fn($m) => $m[1] === 'root' ? '/' : ('block_' . $m[1])(), $html);
}

function page(string $section, string $title, string $description, string $content, bool $inside = false): void
{
    $html = strtr(file_get_contents(APP . '/views/site/_layout.html'), [
        '{{title}}' => e($title === CLUB ? $title : "$title | Nautischer Verein Rostock"), '{{description}}' => e($description),
        '{{content}}' => $content, '{{tail}}' => $section === '' && !$inside ? file_get_contents(APP . '/views/site/_pretext.html') : '',
        '{{home}}' => '/', '{{root}}' => '/', '{{version}}' => (string) max(array_map('filemtime', [PUB . '/tokens.css', PUB . '/base.css', PUB . '/style.css', PUB . '/site.js'])),
    ]);
    $html = str_replace('FLB 40‑3', 'FLB&nbsp;40‑3', $html);
    if ($section !== '') {
        $state = $inside ? 'true' : 'page';
        $html = preg_replace('~(<a (?:class="button join" )?href="/' . $section . '/")(?=>)~', "$1 aria-current=\"$state\"", $html);
    }
    header('Content-Type: text/html; charset=UTF-8');
    echo $html;
}

function message(string $title, string $text, string $extra = ''): void
{
    page('', $title, $text, '<section class="page-head plain notice"><div class="container"><h1>' . e($title) . '</h1><p>' . e($text) . "</p>$extra</div></section>", true);
}

/* ---------- reports ---------- */

function news_url(array $item): string
{
    return '/' . str_replace('-', '/', $item['date']) . "/$item[slug]/";
}

function all_news(): array
{
    static $news;
    return $news ??= rows('SELECT * FROM news WHERE published = 1 ORDER BY date DESC, id DESC');
}

function img(array $image, bool $lazy = true): string
{
    return '<img src="' . e(media($image['file'])) . "\" width=\"$image[width]\" height=\"$image[height]\" alt=\"" . e($image['alt']) . '"' . ($lazy ? ' loading="lazy"' : '') . '>';
}

function news_rows(array $items, bool $teaser = false): string
{
    return implode("\n", array_map(fn($n) => '<li><a href="' . news_url($n) . "\"><time datetime=\"$n[date]\">" . long_date($n['date']) . '</time><span>'
        . e($n['title']) . '</span>' . ($teaser && $n['teaser'] ? '<p>' . e($n['teaser']) . '</p>' : '') . icon('arrow') . '</a></li>', $items));
}

function block_news_latest(): string
{
    return news_rows(array_slice(all_news(), 0, 3));
}

function block_news_cards(): string
{
    return implode('', array_map('news_card', array_slice(all_news(), 0, 3)));
}

/** First picture of every report, keyed by report id. */
function news_covers(): array
{
    static $covers;
    if ($covers === null) {
        $covers = [];
        foreach (rows('SELECT * FROM news_images ORDER BY news_id, position') as $image) {
            $covers[$image['news_id']] ??= $image;
        }
    }
    return $covers;
}

function news_card(array $item): string
{
    $image = news_covers()[$item['id']] ?? null;
    $tall = $image && $image['height'] > $image['width'];
    $cover = $image
        ? '<div class="card-cover' . ($tall ? ' poster' : '') . '">' . img($image) . '</div>'
        : '<div class="card-cover plain" aria-hidden="true"><span>Aus dem Verein</span>' . '<b>' . substr($item['date'], 0, 4) . '</b></div>';
    return '<li class="news-card" data-year="' . substr($item['date'], 0, 4) . '"><a href="' . news_url($item) . "\">$cover<div class=\"card-body\"><time datetime=\"$item[date]\">"
        . long_date($item['date']) . '</time><h3>' . e($item['title']) . '</h3>' . ($item['teaser'] ? '<p>' . e($item['teaser']) . '</p>' : '')
        . '<span class="read">Bericht lesen ' . icon('arrow') . '</span></div></a></li>';
}

function block_news_archive(): string
{
    $items = array_slice(all_news(), 1);
    if (!$items) {
        return '';
    }
    $years = array_unique(array_map(fn($n) => substr($n['date'], 0, 4), $items));
    $filters = '<button type="button" aria-pressed="true" data-year="">Alle</button>';
    foreach ($years as $year) {
        $filters .= "<button type=\"button\" aria-pressed=\"false\" data-year=\"$year\">$year</button>";
    }
    return '<div class="news-tools"><p class="news-count"><b>' . count($items) . '</b> Berichte</p><div class="filters year-filter" role="group" aria-label="Nach Jahr filtern" hidden>' . $filters
        . '</div></div><p class="filter-status visually-hidden" role="status"></p><ul class="news-grid">' . implode('', array_map('news_card', $items)) . '</ul>';
}

function block_news_lead(): string
{
    $item = all_news()[0] ?? null;
    if (!$item) {
        return '<p class="prose">Noch keine Berichte.</p>';
    }
    $image = news_covers()[$item['id']] ?? null;
    return '<a class="lead-story' . ($image ? '' : ' text-only') . '" href="' . news_url($item) . '">' . ($image ? '<div class="lead-cover">' . img($image, false) . '</div>' : '')
        . '<div class="lead-text"><p class="kind">Neuester Bericht</p><time datetime="' . $item['date'] . '">' . long_date($item['date']) . '</time><h2>' . e($item['title']) . '</h2><p>'
        . e($item['teaser']) . '</p><span class="button">Bericht lesen ' . icon('arrow') . '</span></div></a>';
}

function article(array $item): string
{
    $images = rows('SELECT * FROM news_images WHERE news_id = ? ORDER BY position', [$item['id']]);
    $pictures = $images ? '<div class="gallery count-' . min(count($images), 3) . '">' . implode('', array_map(fn($i) => '<figure><a class="zoom" href="' . e(media($i['file'])) . '">' . img($i)
        . '<span class="zoom-hint">' . icon('up-right') . '<span class="visually-hidden">Bild vergrößern</span></span></a></figure>', $images)) . '</div>' : '';
    $newer = row('SELECT * FROM news WHERE published = 1 AND (date, id) > (?, ?) ORDER BY date, id LIMIT 1', [$item['date'], $item['id']]);
    $older = rows('SELECT * FROM news WHERE published = 1 AND (date, id) < (?, ?) ORDER BY date DESC, id DESC LIMIT ?', [$item['date'], $item['id'], $newer ? 2 : 3]);
    $more = array_filter(array_merge([$newer], $older));
    $count = count($images);
    $aside = '<aside class="story-aside" aria-label="Zum Bericht"><dl><div><dt>Veröffentlicht</dt><dd><time datetime="' . $item['date'] . '">' . long_date($item['date']) . '</time></dd></div>'
        . ($count ? '<div><dt>Bilder</dt><dd>' . ($count === 1 ? '1 Foto' : "$count Fotos") . '</dd></div>' : '') . '</dl>'
        . '<a class="chip-link" href="/neuigkeiten/">' . icon('arrow') . ' Alle Neuigkeiten</a>'
        . '<p>Neue Berichte per E-Mail: <a href="/neuigkeiten/#newsletter">Newsletter abonnieren</a></p></aside>';
    return '<article><header class="page-head plain story-head"><div class="container"><a class="back-link" href="/neuigkeiten/">' . icon('arrow') . ' Neuigkeiten</a>'
        . '<p class="story-date"><time datetime="' . $item['date'] . '">' . long_date($item['date']) . '</time></p><h1>' . e($item['title']) . '</h1>'
        . ($item['teaser'] ? '<p class="story-lead">' . e($item['teaser']) . '</p>' : '') . '</div></header>'
        . '<div class="container story"><div class="story-text">' . markup($item['body']) . "</div>$aside$pictures</div></article>"
        . ($more ? '<section class="journal more-news" aria-labelledby="mehr"><div class="container"><h2 id="mehr">Weitere Berichte</h2><ul class="news-grid">' . implode('', array_map('news_card', $more))
        . '</ul></div></section>' : '')
        . '<dialog class="lightbox" aria-label="Bild"><button type="button" class="lightbox-close" aria-label="Schließen">×</button><img alt=""></dialog>';
}

/* ---------- events ---------- */

function events(bool $past): array
{
    // A month without a day (2026-11) stays upcoming until the month is over.
    return rows('SELECT * FROM events WHERE published = 1 AND date ' . ($past ? '<' : '>=') . ' substr(?, 1, length(date)) ORDER BY date ' . ($past ? 'DESC' : 'ASC') . ', time', [date('Y-m-d')]);
}

function event_rows(array $events, int $level = 3, bool $upcoming = false): string
{
    $html = '';
    foreach ($events as $event) {
        $time = $event['time'] ? $event['time'] . ($event['end_time'] ? " bis $event[end_time]" : '') . ' Uhr' : '';
        $extra = $event['report'] ? '<a class="text-link" href="' . e($event['report']) . '">Zum Bericht</a>' : '';
        if ($upcoming && strlen($event['date']) === 10) {
            $extra .= "<a class=\"text-link\" href=\"/veranstaltungen/$event[id].ics\">In den Kalender</a>";
        }
        $html .= "<li><div class=\"when\"><time datetime=\"$event[date]\">" . ($upcoming ? long_date($event['date']) : short_date($event['date'])) . '</time>' . ($time ? " <span>$time</span>" : '')
            . "</div><div><h$level>" . e($event['title']) . "</h$level>" . markup($event['text']) . ($extra ? "<div class=\"event-links\">$extra</div>" : '')
            . '</div><p class="meta">' . implode('<br>', array_filter([e($event['type']), e($event['place'])])) . '</p></li>';
    }
    return "<ul class=\"events\">$html</ul>";
}

const WEEKDAYS = ['So.', 'Mo.', 'Di.', 'Mi.', 'Do.', 'Fr.', 'Sa.'];

/** Date tile for the programme: weekday, day and month, or the month alone when no day is set. */
function date_tile(string $date): string
{
    $month = mb_substr(MONTHS[(int) substr($date, 5, 2) - 1], 0, 3);
    if (strlen($date) === 7) {
        return "<time class=\"date-tile month-only\" datetime=\"$date\"><small>" . substr($date, 0, 4) . "</small><b>$month</b></time>";
    }
    return "<time class=\"date-tile\" datetime=\"$date\"><small>" . WEEKDAYS[(int) date('w', strtotime($date))] . '</small><b>' . (int) substr($date, 8, 2) . "</b><span>$month</span></time>";
}

function event_kind(string $type): string
{
    return strtolower(preg_replace('~[^a-z]+~i', '-', strtr($type, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue', 'ß' => 'ss'])));
}

function agenda_item(array $event, int $level, bool $upcoming): string
{
    $time = $event['time'] ? $event['time'] . ($event['end_time'] ? "–$event[end_time]" : '') . ' Uhr' : '';
    $facts = ($time ? '<li>' . icon('clock') . "<span>$time</span></li>" : '')
        . ($event['place'] ? '<li>' . icon('pin') . '<span>' . e($event['place']) . '</span></li>' : '')
        . ($upcoming && strlen($event['date']) === 7 ? '<li>' . icon('calendar') . '<span>Genauer Termin folgt</span></li>' : '');
    $actions = '';
    if ($upcoming && strlen($event['date']) === 10) {
        $actions .= "<a class=\"chip-link\" href=\"/veranstaltungen/$event[id].ics\">" . icon('calendar') . ' In den Kalender</a>';
    }
    if ($event['report']) {
        $actions .= '<a class="chip-link" href="' . e($event['report']) . '">Zum Bericht ' . icon('arrow') . '</a>';
    }
    $title = e($event['title']);
    $kind = event_kind($event['type']);
    return "<li class=\"agenda-item\" data-kind=\"$kind\">" . date_tile($event['date']) . '<div class="agenda-body">'
        . ($event['type'] ? "<p class=\"kind kind-$kind\">" . e($event['type']) . '</p>' : '')
        . "<h$level>$title</h$level>" . ($event['text'] ? '<div class="agenda-text">' . markup($event['text']) . '</div>' : '')
        . ($facts ? "<ul class=\"event-facts\">$facts</ul>" : '') . '</div>'
        . ($actions ? "<div class=\"agenda-actions\">$actions</div>" : '') . '</li>';
}

function block_events_upcoming(): string
{
    $events = events(false);
    if (!$events) {
        $last = events(true)[0] ?? null;
        return '<div class="agenda-empty">' . icon('calendar') . '<div><h3>Aktuell sind keine Termine angekündigt.</h3>'
            . '<p>Das neue Programm steht hier, sobald es feststeht. Mit dem Newsletter erfahren Sie davon zuerst.</p>'
            . ($last ? '<p class="last-event">Zuletzt: <a href="#rueckblick">' . e($last['title']) . ', ' . long_date($last['date']) . '</a></p>' : '')
            . '</div></div>';
    }
    return '<ol class="agenda upcoming">' . implode('', array_map(fn($ev) => agenda_item($ev, 3, true), $events)) . '</ol>';
}

function block_events_short(): string
{
    $events = array_slice(events(false), 0, 3);
    if (!$events) {
        $last = events(true)[0] ?? null;
        return '<div class="agenda-empty">' . icon('calendar') . '<div><h3>Aktuell sind keine Termine angekündigt.</h3>'
            . '<p>Das neue Programm steht auf der Seite Veranstaltungen, sobald es feststeht.</p>'
            . ($last ? '<p class="last-event">Zuletzt: <a href="/veranstaltungen/#rueckblick">' . e($last['title']) . ', ' . long_date($last['date']) . '</a></p>' : '')
            . '</div></div>';
    }
    return '<ol class="agenda upcoming">' . implode('', array_map(fn($ev) => agenda_item($ev, 3, true), $events)) . '</ol>';
}

function block_events_archive(): string
{
    $years = [];
    $kinds = [];
    foreach (events(true) as $event) {
        $years[substr($event['date'], 0, 4)][] = $event;
        if ($event['type']) {
            $kinds[event_kind($event['type'])] = $event['type'];
        }
    }
    if (!$years) {
        return '';
    }
    $filters = '<button type="button" aria-pressed="true" data-kind="">Alle</button>';
    foreach ($kinds as $kind => $type) {
        $filters .= "<button type=\"button\" aria-pressed=\"false\" data-kind=\"$kind\">" . e($type) . '</button>';
    }
    $jump = '';
    $html = '';
    foreach ($years as $year => $events) {
        $jump .= "<a href=\"#jahr-$year\">$year</a>";
        $html .= "<section class=\"year\" aria-labelledby=\"jahr-$year\"><h3 id=\"jahr-$year\">$year <small>" . count($events) . ' Termine</small></h3><ol class="agenda past">'
            . implode('', array_map(fn($ev) => agenda_item($ev, 4, false), $events)) . '</ol></section>';
    }
    return '<div class="archive-tools"><div class="filters" role="group" aria-label="Nach Art filtern" hidden>' . $filters . '</div>'
        . "<nav class=\"year-jump\" aria-label=\"Jahre\">$jump</nav></div><p class=\"filter-status visually-hidden\" role=\"status\"></p>$html";
}

function calendar_file(array $event): void
{
    $text = fn(string $s) => str_replace(["\\", ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], str_replace("\r", '', $s));
    $day = str_replace('-', '', $event['date']);
    if (strlen($day) === 6) {
        http_response_code(404);
        return;
    }
    if ($event['time']) {
        $start = new DateTime("$event[date] $event[time]");
        $end = $event['end_time'] ? new DateTime("$event[date] $event[end_time]") : (clone $start)->modify('+2 hours');
        $when = 'DTSTART:' . $start->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z') . "\r\nDTEND:" . $end->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    } else {
        $when = "DTSTART;VALUE=DATE:$day";
    }
    header('Content-Type: text/calendar; charset=UTF-8');
    header("Content-Disposition: attachment; filename=\"termin-$day.ics\"");
    echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Nautischer Verein Rostock//DE\r\nBEGIN:VEVENT\r\nUID:termin-$event[id]@nv-rostock.de\r\nDTSTAMP:" . gmdate('Ymd\THis\Z')
        . "\r\n$when\r\nSUMMARY:" . $text($event['title']) . "\r\nLOCATION:" . $text($event['place']) . "\r\nDESCRIPTION:" . $text($event['text']) . "\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
}

/* ---------- board ---------- */

function people(string $section): array
{
    return rows('SELECT * FROM people WHERE section = ? AND visible = 1 ORDER BY position, id', [$section]);
}

function portrait(array $person): string
{
    if ($person['photo']) {
        return '<span class="portrait"><img src="' . e(media($person['photo'])) . '" width="800" height="1000" alt="' . e("Porträt von $person[name]") . '" loading="lazy"></span>';
    }
    return '<span class="portrait initials" aria-hidden="true">' . e(initials($person['name'])) . '</span>';
}

function block_board(): string
{
    $html = '';
    foreach (people('vorstand') as $i => $person) {
        $html .= '<li class="member-card' . ($i === 0 ? ' chair' : '') . '">' . portrait($person) . '<div class="member-text"><p class="role">' . e($person['role']) . '</p><h2>' . ($person['title'] ? '<small>' . e($person['title']) . '</small> ' : '') . e($person['name']) . '</h2>'
            . ($person['bio'] ? '<p class="bio">' . nl2br(e($person['bio'])) . '</p>' : '')
            . ($person['email'] ? '<a class="mail-link" href="mailto:' . e($person['email']) . '" aria-label="E-Mail an ' . e($person['name']) . '"><svg class="icon" aria-hidden="true"><use href="#mail"/></svg><span>' . str_replace('@', '@<wbr>', e($person['email'])) . '</span></a>' : '') . '</div></li>';
    }
    return $html;
}

function people_list(string $section): string
{
    return implode('', array_map(fn($p) => '<li>' . portrait($p) . '<div><strong>' . e($p['name']) . '</strong><small>' . e(implode(', ', array_filter([$p['title'], $p['role']]))) . '</small></div></li>', people($section)));
}

function block_council(): string
{
    return people_list('beirat');
}

function block_auditors(): string
{
    return people_list('pruefer');
}

/* ---------- forms ---------- */

function block_newsletter_form(): string
{
    return '<form class="signup" id="newsletter" action="/newsletter/" method="post"><h3>Newsletter</h3><p>Termine und Berichte per E-Mail. Abmelden können Sie sich jederzeit.</p>'
        . '<div class="signup-row"><label class="visually-hidden" for="nl-email">E-Mail-Adresse</label><input id="nl-email" type="email" name="email" autocomplete="email" placeholder="E-Mail-Adresse" required>'
        . trap() . '<button class="button" type="submit">Anmelden</button></div><p class="hint">Hinweise zum <a href="/impressum/#datenschutz">Datenschutz</a></p></form>';
}

/** Hidden field that only bots fill in. No cookies are needed on the public site. */
function trap(): string
{
    return '<div class="trap" aria-hidden="true"><label>Dieses Feld bitte leer lassen<input name="website" tabindex="-1" autocomplete="off"></label></div>';
}

/** Saves a contact message or membership application. Returns error texts, or redirects when done. */
function receive_request(string $kind): array
{
    $page = $kind === 'antrag' ? '/mitglied-werden/' : '/kontakt/';
    if (post('website') !== '') {
        redirect("$page?gesendet");
    }
    $data = ['kind' => $kind, 'created_at' => now(), 'first_name' => line('first_name'), 'last_name' => line('last_name'), 'email' => line('email'), 'message' => post('message', 5000)];
    $errors = [];
    if (!is_email($data['email'])) {
        $errors['email'] = 'Bitte geben Sie eine gültige E-Mail-Adresse ein.';
    }
    if ($kind === 'nachricht' && $data['message'] === '') {
        $errors['message'] = 'Bitte schreiben Sie uns eine Nachricht.';
    }
    if ($kind === 'antrag') {
        foreach (['company', 'street', 'house_no', 'zip', 'city', 'phone'] as $field) {
            $data[$field] = line($field);
        }
        $data['type'] = line('type');
        $data['newsletter'] = post('newsletter') ? 1 : 0;
        if (!in_array($data['type'], ['einzel', 'ausbildung', 'korporativ'], true)) {
            $errors['type'] = 'Bitte wählen Sie eine Art der Mitgliedschaft.';
        }
        foreach (['first_name' => 'den Vornamen', 'last_name' => 'den Nachnamen', 'street' => 'die Straße', 'house_no' => 'die Hausnummer', 'zip' => 'die Postleitzahl', 'city' => 'den Ort', 'phone' => 'die Telefonnummer'] as $field => $label) {
            if ($data[$field] === '') {
                $errors[$field] = "Bitte ergänzen Sie $label.";
            }
        }
        if (!post('consent')) {
            $errors['consent'] = 'Bitte bestätigen Sie die Erklärung.';
        }
    }
    if (!$errors && throttled('request:' . client_ip(), 6, 3600)) {
        $errors['limit'] = 'Von Ihrem Anschluss kamen gerade viele Nachrichten. Bitte versuchen Sie es in einer Stunde noch einmal.';
    }
    if ($errors) {
        http_response_code(422);
        return $errors;
    }
    throttle_hit('request:' . client_ip());
    $id = insert('requests', $data);
    try { // The request is saved either way. The note leaves out the details on purpose.
        send_mail(config('notify'), $kind === 'antrag' ? 'Neuer Mitgliedsantrag' : 'Neue Nachricht über die Website',
            ($kind === 'antrag' ? 'Ein neuer Mitgliedsantrag' : 'Eine neue Nachricht') . " ist eingegangen.\n\nIm Verwaltungsbereich ansehen: " . config('url') . "/admin/anfragen/$id\n");
    } catch (RuntimeException $error) {
        error_log('Notification failed: ' . $error->getMessage());
    }
    redirect("$page?gesendet");
}

function subscribe(): void
{
    $email = line('email');
    if (!is_email($email)) {
        http_response_code(422);
        message('E-Mail-Adresse prüfen', 'Diese Adresse scheint nicht zu stimmen.', '<a class="button" href="/neuigkeiten/#newsletter">Zurück</a>');
        return;
    }
    // Same answer in every case, so nobody can test who is subscribed.
    if (post('website') === '' && !throttled('signup:' . client_ip(), 6, 3600) && !throttled("signup:$email", 3, 86400)) {
        throttle_hit('signup:' . client_ip());
        throttle_hit("signup:$email");
        $known = row('SELECT * FROM subscribers WHERE email = ?', [$email]);
        if (!$known || $known['status'] !== 'aktiv') {
            $token = token();
            $known ? update('subscribers', (int) $known['id'], ['status' => 'offen', 'token' => $token, 'created_at' => now()])
                : insert('subscribers', ['email' => $email, 'token' => $token, 'created_at' => now()]);
            try {
                send_mail($email, 'Bitte bestätigen Sie Ihre Anmeldung', "Moin,\n\nSie möchten den Newsletter des Nautischen Vereins Rostock erhalten. Bitte bestätigen Sie das hier:\n\n"
                    . config('url') . "/newsletter/bestaetigen/$token/\n\nSie haben sich nicht angemeldet? Dann löschen Sie diese E-Mail einfach. Ohne Bestätigung schreiben wir Ihnen nicht.\n\nNautischer Verein Rostock e.V.\n" . config('url') . "/impressum/\n");
            } catch (RuntimeException $error) {
                error_log('Signup mail failed: ' . $error->getMessage());
            }
        }
    }
    message('Fast geschafft', 'Wir haben Ihnen eine E-Mail geschickt. Bitte klicken Sie auf den Link darin, um die Anmeldung zu bestätigen.');
}

/** Opening the link only shows a button, because mail scanners open links on their own. */
function newsletter_link(string $action, string $token, bool $post): void
{
    header('X-Robots-Tag: noindex');
    $subscriber = row('SELECT * FROM subscribers WHERE token = ?', [$token]);
    $member = row('SELECT id FROM members WHERE token = ?', [$token]);
    if (!$subscriber && !$member || $action === 'bestaetigen' && !$subscriber) {
        http_response_code(404);
        message('Link nicht mehr gültig', 'Schreiben Sie uns an info@nv-rostock.de, wir helfen gern weiter.');
        return;
    }
    if (!$post) {
        $confirm = $action === 'bestaetigen';
        message($confirm ? 'Newsletter bestätigen' : 'Newsletter abbestellen', $confirm ? 'Ein Klick, dann sind Sie dabei.' : 'Möchten Sie keine Newsletter mehr von uns erhalten?',
            '<form method="post"><button class="button" type="submit">' . ($confirm ? 'Anmeldung bestätigen' : 'Abbestellen') . '</button></form>');
        return;
    }
    if ($action === 'bestaetigen') {
        if ($subscriber['status'] === 'offen') {
            update('subscribers', (int) $subscriber['id'], ['status' => 'aktiv', 'confirmed_at' => now(), 'left_at' => '']);
        }
        message('Willkommen an Bord', 'Ihre Anmeldung ist bestätigt.');
        return;
    }
    if ($subscriber) {
        update('subscribers', (int) $subscriber['id'], ['status' => 'abgemeldet', 'left_at' => now()]);
        query('UPDATE members SET newsletter = 0 WHERE lower(email) = lower(?)', [$subscriber['email']]);
    } else {
        $email = value('SELECT email FROM members WHERE id = ?', [$member['id']]);
        update('members', (int) $member['id'], ['newsletter' => 0]);
        query("UPDATE subscribers SET status = 'abgemeldet', left_at = ? WHERE email = ?", [now(), $email]);
    }
    message('Abgemeldet', 'Sie erhalten keine Newsletter mehr von uns.');
}
