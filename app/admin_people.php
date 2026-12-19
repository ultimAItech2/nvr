<?php
declare(strict_types=1);

const REQUEST_STATES = ['neu' => 'Neu', 'offen' => 'In Bearbeitung', 'angenommen' => 'Aufgenommen', 'abgelehnt' => 'Abgelehnt', 'erledigt' => 'Erledigt'];
const MEMBER_STATES = ['aktiv' => 'Aktiv', 'ausgetreten' => 'Ausgetreten'];
const SECTIONS = ['vorstand' => 'Vorstand', 'beirat' => 'Beirat', 'pruefer' => 'Kassenprüfer'];

function full_name(array $p): string
{
    return trim("$p[first_name] $p[last_name]") ?: ($p['company'] ?? '') ?: '(ohne Namen)';
}

function de_date(string $value, bool $time = false): string
{
    return $value === '' ? '' : date($time ? 'd.m.Y, H:i' : 'd.m.Y', strtotime($value));
}

/* ---------- requests ---------- */

function request_badge(string $status): string
{
    return badge(REQUEST_STATES[$status] ?? $status, ['neu' => 'new', 'offen' => 'warn', 'angenommen' => 'good', 'abgelehnt' => 'muted', 'erledigt' => 'muted'][$status] ?? '');
}

function requests_table(array $items): string
{
    $html = '';
    foreach ($items as $r) {
        $html .= '<tr' . ($r['status'] === 'neu' ? ' class="unread"' : '') . "><td><a href=\"/admin/anfragen/$r[id]\">" . e(full_name($r)) . '</a><small>' . e($r['email']) . '</small></td><td>'
            . ($r['kind'] === 'antrag' ? 'Mitgliedsantrag' : 'Nachricht') . '</td><td class="clip">' . e($r['kind'] === 'antrag' ? (MEMBER_TYPES[$r['type']] ?? '') : mb_substr($r['message'], 0, 90))
            . '</td><td>' . request_badge($r['status']) . '</td><td class="nowrap">' . de_date($r['created_at']) . '</td></tr>';
    }
    return "<div class=\"table\"><table><thead><tr><th>Von</th><th>Art</th><th>Inhalt</th><th>Status</th><th>Eingang</th></tr></thead><tbody>$html</tbody></table></div>";
}

function requests_list(): void
{
    $show = $_GET['zeigen'] ?? 'offen';
    $where = ['offen' => "status IN ('neu', 'offen')", 'antraege' => "kind = 'antrag'", 'nachrichten' => "kind = 'nachricht'", 'alle' => '1 = 1'][$show] ?? "status IN ('neu', 'offen')";
    $items = rows("SELECT * FROM requests WHERE $where ORDER BY CASE status WHEN 'neu' THEN 0 WHEN 'offen' THEN 1 ELSE 2 END, id DESC");
    $tabs = tabs('/admin/anfragen', ['offen' => 'Offen', 'antraege' => 'Mitgliedsanträge', 'nachrichten' => 'Nachrichten', 'alle' => 'Alle'], $show);
    admin_page('Anfragen', '<p class="intro">Mitgliedsanträge und Nachrichten aus den Formularen der Website.</p>' . $tabs
        . ($items ? requests_table($items) : '<p class="empty">' . ($show === 'offen' ? 'Keine offenen Anfragen. Alles erledigt.' : 'Keine Anfragen.') . '</p>'));
}

function tabs(string $base, array $options, string $current, string $name = 'zeigen'): string
{
    $html = '';
    foreach ($options as $key => $label) {
        $html .= "<a href=\"$base?$name=$key\"" . ($key === $current ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
    }
    return "<nav class=\"tabs\" aria-label=\"Filter\">$html</nav>";
}

function request_page(string $id): void
{
    $r = row('SELECT * FROM requests WHERE id = ?', [$id]);
    if (!$r) {
        redirect('/admin/anfragen');
    }
    $me = current_user();
    $name = full_name($r);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = post('action');
        if ($action === 'delete') {
            query('DELETE FROM requests WHERE id = ?', [$id]);
            log_activity("Anfrage von $name gelöscht", true);
            flash('Anfrage gelöscht.');
            redirect('/admin/anfragen');
        }
        if ($action === 'accept' && $r['kind'] === 'antrag' && !$r['member_id']) {
            $member = insert('members', ['number' => next_member_number(), 'type' => $r['type'] ?: 'einzel', 'first_name' => $r['first_name'], 'last_name' => $r['last_name'],
                'company' => $r['company'], 'street' => $r['street'], 'house_no' => $r['house_no'], 'zip' => $r['zip'], 'city' => $r['city'], 'phone' => $r['phone'], 'email' => $r['email'],
                'joined_on' => date('Y-m-d'), 'newsletter' => $r['newsletter'], 'token' => token(), 'created_at' => now()]);
            update('requests', (int) $id, ['status' => 'angenommen', 'member_id' => $member, 'handled_by' => $me['name'], 'handled_at' => now()]);
            log_activity("$name als Mitglied aufgenommen", true);
            $sent = '';
            if (post('welcome') && post('welcome_text', 5000) !== '') {
                try {
                    send_mail($r['email'], 'Willkommen im Nautischen Verein Rostock', post('welcome_text', 5000));
                    $sent = ' Die Begrüßung ist per E-Mail unterwegs.';
                } catch (RuntimeException $error) {
                    flash('Die Begrüßungs-E-Mail ließ sich nicht senden: ' . $error->getMessage(), 'warn');
                }
            }
            flash("$name ist jetzt Mitglied.$sent");
            redirect("/admin/mitglieder/$member");
        }
        if ($action === 'save') {
            $status = post('status');
            update('requests', (int) $id, ['note' => post('note', 5000)] + (isset(REQUEST_STATES[$status]) && $status !== $r['status'] ? ['status' => $status, 'handled_by' => $me['name'], 'handled_at' => now()] : []));
            flash('Gespeichert.');
            redirect("/admin/anfragen/$id");
        }
    }
    if ($r['status'] === 'neu') {
        update('requests', (int) $id, ['status' => 'offen']);
        $r['status'] = 'offen';
    }
    $antrag = $r['kind'] === 'antrag';
    $facts = ['E-Mail' => '<a href="mailto:' . e($r['email']) . '">' . e($r['email']) . '</a>'];
    if ($antrag) {
        $facts = ['Mitgliedsart' => e(MEMBER_TYPES[$r['type']] ?? $r['type'])] + ($r['company'] ? ['Firma' => e($r['company'])] : []) + $facts + [
            'Telefon' => '<a href="tel:' . e(preg_replace('/[^\d+]/', '', $r['phone'])) . '">' . e($r['phone']) . '</a>',
            'Anschrift' => e("$r[street] $r[house_no]") . '<br>' . e("$r[zip] $r[city]"),
            'Newsletter' => $r['newsletter'] ? 'Ja, gewünscht' : 'Nein',
        ];
    }
    $facts += ['Eingegangen' => de_date($r['created_at'], true)];
    $known = $r['email'] ? row("SELECT id, first_name, last_name, company FROM members WHERE lower(email) = lower(?) AND id != ?", [$r['email'], $r['member_id'] ?? 0]) : null;
    $body = '<div class="split"><div><section class="card">' . '<dl class="facts">' . implode('', array_map(fn($k, $v) => "<div><dt>$k</dt><dd>$v</dd></div>", array_keys($facts), $facts)) . '</dl>'
        . ($r['message'] !== '' ? '<h2>Nachricht</h2><blockquote class="message">' . nl2br(e($r['message'])) . '</blockquote>' : '') . '</section>'
        . ($known ? "<p class=\"alert warn\">Mit dieser E-Mail-Adresse gibt es schon ein Mitglied: <a href=\"/admin/mitglieder/$known[id]\">" . e(full_name($known)) . '</a></p>' : '');
    if ($antrag && !$r['member_id'] && $r['status'] !== 'abgelehnt') {
        $welcome = "Moin $r[first_name] $r[last_name],\n\nvielen Dank für Ihren Antrag. Der Vorstand hat Sie gern als Mitglied im Nautischen Verein Rostock e.V. aufgenommen. Herzlich willkommen an Bord!\n\nÜber unsere Termine informieren wir Sie per E-Mail und auf " . config('url') . "/veranstaltungen/.\n\nMit freundlichen Grüßen\n$me[name]\nNautischer Verein Rostock e.V.";
        $body .= '<form method="post" class="card stack accept"><h2>Als Mitglied aufnehmen</h2><p>Legt ein Mitglied mit diesen Angaben an, Eintritt heute, nächste freie Mitgliedsnummer.</p>' . csrf()
            . '<input type="hidden" name="action" value="accept">' . check('Begrüßung per E-Mail senden', 'welcome', true) . area('Text der Begrüßung', 'welcome_text', $welcome, 9)
            . '<div class="row"><button class="btn primary">Aufnehmen</button></div></form>';
    } elseif ($r['member_id']) {
        $body .= "<p class=\"alert ok\">Aufgenommen am " . de_date($r['handled_at']) . ' von ' . e($r['handled_by']) . ". <a href=\"/admin/mitglieder/$r[member_id]\">Zum Mitglied</a></p>";
    }
    $states = $antrag ? array_diff_key(REQUEST_STATES, ['erledigt' => 1, 'neu' => 1] + ($r['member_id'] ? [] : ['angenommen' => 1])) : array_intersect_key(REQUEST_STATES, ['offen' => 1, 'erledigt' => 1]);
    $body .= '</div><aside><form method="post" class="card stack">' . csrf() . '<input type="hidden" name="action" value="save"><h2>Bearbeitung</h2>' . choice('Status', 'status', $states, $r['status'])
        . area('Interne Notiz', 'note', $r['note'], 5, 'Nur im Verwaltungsbereich sichtbar.') . '<div class="row"><button class="btn primary">Speichern</button></div>'
        . ($r['handled_by'] ? '<p class="hint">Zuletzt bearbeitet von ' . e($r['handled_by']) . ', ' . de_date($r['handled_at'], true) . '</p>' : '') . '</form>'
        . '<div class="card"><a class="btn" href="mailto:' . e($r['email']) . '?subject=' . rawurlencode($antrag ? 'Ihr Mitgliedsantrag' : 'Ihre Nachricht an den Nautischen Verein Rostock') . '">' . admin_icon('mail') . 'Per E-Mail antworten</a></div>'
        . '<div class="card danger-zone"><p>Nach Abschluss nicht mehr nötige Anfragen bitte löschen (Datenschutz).</p>' . delete_button('Anfrage löschen', 'Diese Anfrage endgültig löschen?') . '</div></aside></div>';
    admin_page(($antrag ? 'Mitgliedsantrag: ' : 'Nachricht: ') . $name, $body, request_badge($r['status']), back: '/admin/anfragen');
}

/* ---------- members ---------- */

function next_member_number(): int
{
    return (int) value('SELECT coalesce(max(number), 0) + 1 FROM members');
}

function members_list(): void
{
    $q = trim((string) ($_GET['suche'] ?? ''));
    $status = $_GET['status'] ?? 'aktiv';
    $type = $_GET['art'] ?? '';
    $where = ['1 = 1'];
    $args = [];
    if (isset(MEMBER_STATES[$status])) {
        $where[] = 'status = ?';
        $args[] = $status;
    }
    if (isset(MEMBER_TYPES[$type])) {
        $where[] = 'type = ?';
        $args[] = $type;
    }
    if ($q !== '') {
        // LIKE ignores case in SQLite; Postgres needs ILIKE for the same.
        $where[] = "(first_name || ' ' || last_name || ' ' || company || ' ' || email || ' ' || city || ' ' || coalesce(CAST(number AS TEXT), '')) " . (is_pg() ? 'ILIKE' : 'LIKE') . ' ?';
        $args[] = '%' . str_replace(['%', '_'], '', $q) . '%';
    }
    $members = rows('SELECT * FROM members WHERE ' . implode(' AND ', $where) . ' ORDER BY lower(last_name), lower(first_name), company', $args);
    $html = '';
    foreach ($members as $m) {
        $html .= '<tr><td class="num">' . e($m['number']) . "</td><td><a href=\"/admin/mitglieder/$m[id]\">" . e(trim("$m[last_name], $m[first_name]", ', ') ?: $m['company']) . '</a>'
            . ($m['company'] && $m['last_name'] ? '<small>' . e($m['company']) . '</small>' : '') . '</td><td>' . e(MEMBER_TYPES[$m['type']] ?? $m['type']) . '</td><td>'
            . ($m['email'] ? '<a href="mailto:' . e($m['email']) . '">' . e($m['email']) . '</a>' : '') . '</td><td class="nowrap">' . e($m['phone']) . '</td><td>' . e($m['city']) . '</td><td class="nowrap">'
            . de_date($m['joined_on']) . '</td><td>' . ($m['newsletter'] ? badge('Newsletter', 'good') : '') . ($m['status'] !== 'aktiv' ? badge(MEMBER_STATES[$m['status']], 'muted') : '') . '</td></tr>';
    }
    $total = (int) value("SELECT count(*) FROM members WHERE status = 'aktiv'");
    $filters = '<form class="filters" method="get" role="search"><label class="search">' . admin_icon('search') . '<span class="visually-hidden">Suchen</span><input type="search" name="suche" value="' . e($q) . '" placeholder="Name, Ort, E-Mail oder Nummer"></label>'
        . '<label><span class="visually-hidden">Status</span><select name="status" data-submit>' . options(['aktiv' => 'Aktive Mitglieder', 'ausgetreten' => 'Ausgetretene', 'alle' => 'Alle'], $status) . '</select></label>'
        . '<label><span class="visually-hidden">Mitgliedsart</span><select name="art" data-submit>' . options(['' => 'Alle Mitgliedsarten'] + MEMBER_TYPES, $type) . '</select></label><button class="btn">Suchen</button></form>';
    $body = $filters . ($members ? '<p class="count-line">' . count($members) . ' von ' . $total . ' aktiven Mitgliedern</p><div class="table"><table><thead><tr><th class="num">Nr.</th><th>Name</th><th>Art</th><th>E-Mail</th><th>Telefon</th><th>Ort</th><th>Eintritt</th><th></th></tr></thead><tbody>'
        . $html . '</tbody></table></div>' : ($total || $q !== '' || $status !== 'aktiv' ? '<p class="empty">Keine Mitglieder gefunden.</p>'
        : '<div class="empty big"><h2>Noch keine Mitglieder eingetragen</h2><p>Übernehmen Sie die bestehende Mitgliederliste als CSV-Datei, zum Beispiel aus Excel. Neue Mitglieder kommen danach über die Mitgliedsanträge dazu.</p><div class="row"><a class="btn primary" href="/admin/mitglieder/import">' . admin_icon('upload') . 'Liste importieren</a><a class="btn" href="/admin/mitglieder/neu">' . admin_icon('plus') . 'Mitglied eintragen</a></div></div>'));
    admin_page('Mitglieder', $body, '<a class="btn" href="/admin/mitglieder/export">' . admin_icon('download') . 'Export</a><a class="btn" href="/admin/mitglieder/import">' . admin_icon('upload') . 'Import</a><a class="btn primary" href="/admin/mitglieder/neu">' . admin_icon('plus') . 'Mitglied eintragen</a>');
}

function options(array $options, string $value): string
{
    return implode('', array_map(fn($k, $l) => '<option value="' . e($k) . '"' . ((string) $k === $value ? ' selected' : '') . '>' . e($l) . '</option>', array_keys($options), $options));
}

function member_page(string $id): void
{
    $member = $id === 'neu' ? null : row('SELECT * FROM members WHERE id = ?', [$id]);
    if ($id !== 'neu' && !$member) {
        redirect('/admin/mitglieder');
    }
    $fields = ['first_name', 'last_name', 'company', 'street', 'house_no', 'zip', 'city', 'phone', 'email'];
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (post('action') === 'delete' && $member) {
            query('DELETE FROM members WHERE id = ?', [$id]);
            log_activity('Mitglied ' . full_name($member) . ' gelöscht', true);
            flash('Mitglied gelöscht.');
            redirect('/admin/mitglieder');
        }
        $data = array_combine($fields, array_map('line', $fields)) + ['type' => post('type'), 'status' => post('status'), 'joined_on' => post('joined_on'), 'left_on' => post('left_on'),
            'newsletter' => post('newsletter') ? 1 : 0, 'note' => post('note', 5000), 'number' => post('number') === '' ? null : (int) post('number')];
        if ($data['first_name'] . $data['last_name'] . $data['company'] === '') {
            $errors[] = 'Bitte geben Sie einen Namen oder eine Firma ein.';
        }
        if ($data['email'] !== '' && !is_email($data['email'])) {
            $errors[] = 'Die E-Mail-Adresse scheint nicht zu stimmen.';
        }
        if ($data['number'] !== null && value('SELECT id FROM members WHERE number = ? AND id != ?', [$data['number'], $member['id'] ?? 0])) {
            $errors[] = "Die Mitgliedsnummer $data[number] ist schon vergeben.";
        }
        foreach (['joined_on' => 'Eintritt', 'left_on' => 'Austritt'] as $key => $label) {
            if ($data[$key] !== '' && !is_date($data[$key])) {
                $errors[] = "Bitte prüfen Sie das Datum beim $label.";
            }
        }
        $data['type'] = isset(MEMBER_TYPES[$data['type']]) ? $data['type'] : 'einzel';
        $data['status'] = isset(MEMBER_STATES[$data['status']]) ? $data['status'] : 'aktiv';
        if (!$errors) {
            if ($member) {
                update('members', (int) $id, $data);
                log_activity('Mitglied ' . full_name($data) . ' geändert', true);
            } else {
                $id = (string) insert('members', $data + ['token' => token(), 'created_at' => now()]);
                log_activity('Mitglied ' . full_name($data) . ' eingetragen', true);
            }
            flash('Gespeichert.');
            redirect("/admin/mitglieder/$id");
        }
        $member = $data + ($member ?? []);
    }
    $m = $member ?? array_fill_keys($fields, '') + ['type' => 'einzel', 'status' => 'aktiv', 'joined_on' => date('Y-m-d'), 'left_on' => '', 'newsletter' => 0, 'note' => '', 'number' => next_member_number()];
    $body = ($errors ? '<p class="alert bad" role="alert">' . implode('<br>', array_map('e', $errors)) . '</p>' : '') . '<form method="post" class="card form-grid">' . csrf()
        . '<fieldset><legend>Person</legend><div class="cols">' . field('Vorname', 'first_name', $m['first_name'], 'autocomplete="off"') . field('Nachname', 'last_name', $m['last_name'], 'autocomplete="off"') . '</div>'
        . field('Firma oder Einrichtung', 'company', $m['company'], 'autocomplete="off"') . '</fieldset>'
        . '<fieldset><legend>Kontakt</legend><div class="cols">' . field('E-Mail', 'email', $m['email'], 'type="email" autocomplete="off"') . field('Telefon', 'phone', $m['phone'], 'type="tel" autocomplete="off"') . '</div>'
        . '<div class="cols address">' . field('Straße', 'street', $m['street'], 'autocomplete="off"') . field('Nr.', 'house_no', $m['house_no'], 'autocomplete="off"') . '</div><div class="cols address reverse">'
        . field('PLZ', 'zip', $m['zip'], 'autocomplete="off" inputmode="numeric"') . field('Ort', 'city', $m['city'], 'autocomplete="off"') . '</div></fieldset>'
        . '<fieldset><legend>Mitgliedschaft</legend><div class="cols">' . field('Mitgliedsnummer', 'number', (string) $m['number'], 'type="number" min="1"') . choice('Mitgliedsart', 'type', MEMBER_TYPES, $m['type']) . '</div><div class="cols">'
        . field('Eintritt', 'joined_on', $m['joined_on'], 'type="date"') . choice('Status', 'status', MEMBER_STATES, $m['status']) . '</div>' . field('Austritt', 'left_on', $m['left_on'], 'type="date"')
        . check('Erhält den Newsletter', 'newsletter', (bool) $m['newsletter'], 'Nur mit Einwilligung des Mitglieds ankreuzen.') . '</fieldset>'
        . '<fieldset><legend>Notiz</legend>' . area('Interne Notiz', 'note', $m['note'], 4) . '</fieldset><div class="row sticky"><button class="btn primary">' . ($member ? 'Speichern' : 'Mitglied eintragen') . '</button><a class="btn" href="/admin/mitglieder">Abbrechen</a></div></form>';
    if ($member && isset($member['id'])) {
        $from = row('SELECT id, created_at FROM requests WHERE member_id = ?', [$member['id']]);
        $body .= '<div class="card danger-zone">' . ($from ? "<p>Aufgenommen über den <a href=\"/admin/anfragen/$from[id]\">Mitgliedsantrag vom " . de_date($from['created_at']) . '</a>.</p>' : '')
            . '<p>Ausgetretene Mitglieder setzen Sie besser auf <strong>Ausgetreten</strong>. Löschen entfernt alle Angaben endgültig.</p>'
            . delete_button('Mitglied löschen', full_name($member) . ' endgültig löschen? Das lässt sich nicht rückgängig machen.') . '</div>';
    }
    admin_page($member && isset($member['id']) ? full_name($member) : 'Mitglied eintragen', $body, back: '/admin/mitglieder');
}

const CSV_COLUMNS = ['number' => 'Nr', 'first_name' => 'Vorname', 'last_name' => 'Nachname', 'company' => 'Firma', 'street' => 'Straße', 'house_no' => 'Hausnummer', 'zip' => 'PLZ', 'city' => 'Ort',
    'phone' => 'Telefon', 'email' => 'E-Mail', 'type' => 'Mitgliedsart', 'status' => 'Status', 'joined_on' => 'Eintritt', 'left_on' => 'Austritt', 'newsletter' => 'Newsletter', 'note' => 'Notiz'];

function members_export(): void
{
    log_activity('Mitgliederliste exportiert', true);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="mitglieder-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // lets Excel read the umlauts
    fputcsv($out, array_values(CSV_COLUMNS), ';', '"', '');
    foreach (rows('SELECT * FROM members ORDER BY number') as $m) {
        $m['type'] = MEMBER_TYPES[$m['type']] ?? $m['type'];
        $m['status'] = MEMBER_STATES[$m['status']] ?? $m['status'];
        $m['newsletter'] = $m['newsletter'] ? 'ja' : 'nein';
        foreach (['joined_on', 'left_on'] as $d) {
            $m[$d] = de_date($m[$d]);
        }
        // A leading = + - @ would run as a formula in Excel.
        fputcsv($out, array_map(fn($k) => preg_replace('/^([=+\-@\t\r])/', "'$1", (string) $m[$k]), array_keys(CSV_COLUMNS)), ';', '"', '');
    }
}

function members_import(): void
{
    $result = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $file = $_FILES['file'] ?? [];
        $text = ($file['error'] ?? 4) === UPLOAD_ERR_OK && ($file['size'] ?? 0) < 5_000_000 ? file_get_contents($file['tmp_name']) : '';
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $text = preg_replace('/^\xEF\xBB\xBF/', '', str_replace("\r\n", "\n", $text));
        $first = strtok($text, "\n") ?: '';
        $sep = substr_count($first, ';') >= substr_count($first, ',') ? ';' : (substr_count($first, ',') ? ',' : "\t");
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $head = fgetcsv($stream, null, $sep, '"', '') ?: [];
        $norm = fn(string $s) => preg_replace('/[^a-z]/', '', strtr(mb_strtolower(trim($s)), ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss']));
        $aliases = ['nr' => 'number', 'mitgliedsnummer' => 'number', 'nummer' => 'number', 'vorname' => 'first_name', 'nachname' => 'last_name', 'name' => 'last_name', 'firma' => 'company',
            'strasse' => 'street', 'str' => 'street', 'hausnummer' => 'house_no', 'hausnr' => 'house_no', 'nr' => 'number', 'plz' => 'zip', 'postleitzahl' => 'zip', 'ort' => 'city', 'stadt' => 'city',
            'telefon' => 'phone', 'tel' => 'phone', 'mobil' => 'phone', 'email' => 'email', 'mail' => 'email', 'mitgliedsart' => 'type', 'art' => 'type', 'status' => 'status',
            'eintritt' => 'joined_on', 'eintrittsdatum' => 'joined_on', 'austritt' => 'left_on', 'newsletter' => 'newsletter', 'notiz' => 'note', 'bemerkung' => 'note'];
        $map = [];
        foreach ($head as $i => $h) {
            if (isset($aliases[$norm($h)]) && !in_array($aliases[$norm($h)], $map, true)) {
                $map[$i] = $aliases[$norm($h)];
            }
        }
        if (!$text || !array_intersect($map, ['last_name', 'company'])) {
            flash('Die Datei ließ sich nicht lesen. Die erste Zeile braucht Spaltennamen, mindestens „Nachname“ oder „Firma“.', 'bad');
            redirect('/admin/mitglieder/import');
        }
        $date = function (string $v): string {
            $v = trim($v);
            if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $v, $m)) {
                $v = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            } elseif (preg_match('/^\d{4}$/', $v)) {
                $v .= '-01-01';
            }
            return is_date($v) ? $v : '';
        };
        [$added, $changed, $skipped] = [0, 0, []];
        $line = 1;
        db()->beginTransaction();
        while (($cells = fgetcsv($stream, null, $sep, '"', '')) !== false) {
            $line++;
            if ($cells === [null] || !array_filter($cells, fn($c) => trim((string) $c) !== '')) {
                continue;
            }
            $m = array_fill_keys(array_keys(CSV_COLUMNS), '');
            foreach ($map as $i => $key) {
                $m[$key] = mb_substr(trim(preg_replace('/[\p{C}]+/u', ' ', ltrim((string) ($cells[$i] ?? ''), "'"))), 0, $key === 'note' ? 5000 : 200);
            }
            if ($m['first_name'] . $m['last_name'] . $m['company'] === '') {
                $skipped[] = "Zeile $line: kein Name";
                continue;
            }
            if ($m['email'] !== '' && !is_email($m['email'])) {
                $skipped[] = "Zeile $line: E-Mail-Adresse ungültig, ohne E-Mail übernommen";
                $m['email'] = '';
            }
            $type = mb_strtolower($m['type']);
            $m['type'] = str_contains($type, 'korp') || str_contains($type, 'firm') ? 'korporativ' : (str_contains($type, 'ehren') ? 'ehren' : (str_contains($type, 'ausbild') || str_contains($type, 'stud') ? 'ausbildung' : 'einzel'));
            $m['status'] = preg_match('/aus|ehemal|inaktiv/i', $m['status']) || $m['left_on'] !== '' ? 'ausgetreten' : 'aktiv';
            $m['newsletter'] = preg_match('/^(ja|j|x|1|yes|true)$/i', $m['newsletter']) ? 1 : 0;
            $m['joined_on'] = $date($m['joined_on']);
            $m['left_on'] = $date($m['left_on']);
            $m['number'] = ctype_digit($m['number']) ? (int) $m['number'] : null;
            $existing = $m['number'] ? value('SELECT id FROM members WHERE number = ?', [$m['number']]) : null;
            if ($existing) {
                update('members', (int) $existing, $m);
                $changed++;
            } else {
                insert('members', $m + ['token' => token(), 'created_at' => now()]);
                $added++;
            }
        }
        db()->commit();
        log_activity("Mitgliederliste importiert: $added neu, $changed aktualisiert", true);
        flash("Import fertig: $added Mitglieder neu eingetragen, $changed aktualisiert." . ($skipped ? ' ' . count($skipped) . ' Hinweise unten.' : ''));
        $_SESSION['import_notes'] = array_slice($skipped, 0, 50);
        redirect('/admin/mitglieder/import');
    }
    $notes = $_SESSION['import_notes'] ?? [];
    unset($_SESSION['import_notes']);
    $body = ($notes ? '<div class="alert warn"><ul>' . implode('', array_map(fn($n) => '<li>' . e($n) . '</li>', $notes)) . '</ul></div>' : '')
        . '<div class="split"><form method="post" enctype="multipart/form-data" class="card stack">' . csrf() . '<h2>CSV-Datei hochladen</h2><p>Speichern Sie die Liste in Excel mit <em>Datei › Speichern unter › CSV (Trennzeichen-getrennt)</em>.</p>'
        . '<div class="field"><label for="f-file">Datei</label><input id="f-file" type="file" name="file" accept=".csv,text/csv" required></div><div class="row"><button class="btn primary">' . admin_icon('upload') . 'Importieren</button></div></form>'
        . '<aside class="card"><h2>So muss die Datei aussehen</h2><p>Die erste Zeile enthält die Spaltennamen. Erkannt werden:</p><p class="columns">' . implode(', ', array_map('e', CSV_COLUMNS)) . '</p>'
        . '<p>Fehlende Spalten bleiben leer. Gibt es eine Mitgliedsnummer schon, wird dieses Mitglied aktualisiert, sonst neu eingetragen. Datumsangaben als 31.12.2024.</p><p><a href="/admin/mitglieder/export">Vorlage: aktuelle Liste exportieren</a></p></aside></div>';
    admin_page('Mitgliederliste importieren', $body, back: '/admin/mitglieder');
}

/* ---------- board, council and auditors ---------- */

function people_list_page(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $person = row('SELECT * FROM people WHERE id = ?', [post('id')]);
        if ($person && in_array(post('move'), ['up', 'down'], true)) {
            $group = array_column(rows('SELECT id FROM people WHERE section = ? ORDER BY position, id', [$person['section']]), 'id');
            $at = array_search($person['id'], $group);
            $to = $at + (post('move') === 'up' ? -1 : 1);
            if (isset($group[$to])) {
                [$group[$at], $group[$to]] = [$group[$to], $group[$at]];
                foreach ($group as $position => $pid) {
                    update('people', (int) $pid, ['position' => $position]);
                }
                log_activity('Reihenfolge ' . SECTIONS[$person['section']] . ' geändert');
            }
        }
        redirect('/admin/vorstand#p' . ($person['id'] ?? ''));
    }
    $body = '<p class="intro">So erscheinen die Personen auf der Seite <a href="/vorstand/" target="_blank" rel="noopener">Vorstand</a>. Die erste Person im Vorstand wird groß gezeigt.</p>';
    foreach (SECTIONS as $section => $label) {
        $people = rows('SELECT * FROM people WHERE section = ? ORDER BY position, id', [$section]);
        $items = '';
        foreach ($people as $i => $p) {
            $items .= "<li id=\"p$p[id]\"" . ($p['visible'] ? '' : ' class="hidden-person"') . '>' . ($p['photo'] ? '<img class="thumb" src="' . e(media($p['photo'])) . '" alt="" width="64" height="80">' : '<span class="thumb initials">' . e(initials($p['name'])) . '</span>')
                . "<a href=\"/admin/vorstand/$p[id]\"><strong>" . e(trim("$p[title] $p[name]")) . '</strong><small>' . e($p['role'] ?: '–') . '</small></a>' . ($p['visible'] ? '' : badge('Ausgeblendet', 'muted'))
                . '<form method="post" class="order">' . csrf() . "<input type=\"hidden\" name=\"id\" value=\"$p[id]\">"
                . '<button name="move" value="up" class="icon-btn" aria-label="' . e($p['name']) . ' nach oben"' . ($i ? '' : ' disabled') . '>' . admin_icon('up') . '</button>'
                . '<button name="move" value="down" class="icon-btn" aria-label="' . e($p['name']) . ' nach unten"' . ($i < count($people) - 1 ? '' : ' disabled') . '>' . admin_icon('down') . '</button></form></li>';
        }
        $body .= "<section class=\"panel\"><div class=\"panel-head\"><h2>$label</h2><a href=\"/admin/vorstand/neu?bereich=$section\">" . admin_icon('plus') . 'Person hinzufügen</a></div>'
            . ($items ? "<ul class=\"people\">$items</ul>" : '<p class="empty">Noch niemand eingetragen.</p>') . '</section>';
    }
    admin_page('Vorstand und Gremien', $body, '<a class="btn primary" href="/admin/vorstand/neu">' . admin_icon('plus') . 'Person hinzufügen</a>');
}

function person_page(string $id): void
{
    $person = $id === 'neu' ? null : row('SELECT * FROM people WHERE id = ?', [$id]);
    if ($id !== 'neu' && !$person) {
        redirect('/admin/vorstand');
    }
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (post('action') === 'delete' && $person) {
            query('DELETE FROM people WHERE id = ?', [$id]);
            delete_image($person['photo']);
            log_activity("$person[name] aus " . SECTIONS[$person['section']] . ' entfernt');
            flash('Person entfernt.');
            redirect('/admin/vorstand');
        }
        $data = ['section' => post('section'), 'title' => line('title'), 'name' => line('name'), 'role' => line('role'), 'email' => line('email'), 'bio' => post('bio', 600), 'visible' => post('visible') ? 1 : 0];
        $data['section'] = isset(SECTIONS[$data['section']]) ? $data['section'] : 'vorstand';
        $error = $data['name'] === '' ? 'Bitte geben Sie einen Namen ein.' : ($data['email'] !== '' && !is_email($data['email']) ? 'Die E-Mail-Adresse scheint nicht zu stimmen.' : '');
        $photo = $person['photo'] ?? '';
        $uploaded = ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$error && $uploaded) {
            try {
                [$photo] = store_image($_FILES['photo'], 'portraits', 1000, 0.8);
                delete_image($person['photo'] ?? '');
            } catch (InvalidArgumentException $problem) {
                $error = $problem->getMessage();
            }
        }
        if (!$error && post('remove_photo') && !$uploaded) {
            delete_image($photo);
            $photo = '';
        }
        if (!$error) {
            $data['photo'] = $photo;
            if ($person) {
                if ($data['section'] !== $person['section']) {
                    $data['position'] = (int) value('SELECT coalesce(max(position), -1) + 1 FROM people WHERE section = ?', [$data['section']]);
                }
                update('people', (int) $id, $data);
            } else {
                $id = (string) insert('people', $data + ['position' => (int) value('SELECT coalesce(max(position), -1) + 1 FROM people WHERE section = ?', [$data['section']])]);
            }
            log_activity("$data[name] (" . SECTIONS[$data['section']] . ') ' . ($person ? 'geändert' : 'hinzugefügt'));
            flash('Gespeichert. Die Seite Vorstand zeigt die Änderung sofort.');
            redirect('/admin/vorstand#p' . $id);
        }
        $person = $data + ($person ?? ['photo' => '']);
    }
    $p = $person ?? ['section' => $_GET['bereich'] ?? 'vorstand', 'title' => '', 'name' => '', 'role' => '', 'email' => '', 'bio' => '', 'photo' => '', 'visible' => 1];
    $picture = $p['photo'] ? '<img src="' . e(media($p['photo'])) . '" alt="" width="400" height="500">' : '<span class="initials">' . e(initials($p['name'] ?: '?')) . '</span>';
    $body = ($error ? '<p class="alert bad" role="alert">' . e($error) . '</p>' : '') . '<form method="post" enctype="multipart/form-data" class="person-form">' . csrf()
        . '<div class="card photo-card"><h2>Porträt</h2><div class="cropper" data-cropper><div class="frame">' . $picture . '</div><div class="crop-tools" hidden><label for="zoom">Ausschnitt vergrößern</label><input id="zoom" type="range" min="1" max="3" step="0.01" value="1"><p class="hint">Bild mit der Maus oder dem Finger verschieben.</p></div></div>'
        . '<div class="field"><label for="f-photo" class="btn">' . admin_icon('upload') . ($p['photo'] ? 'Anderes Foto wählen' : 'Foto hochladen') . '</label><input id="f-photo" class="file-hidden" type="file" name="photo" accept="image/jpeg,image/png,image/webp"></div>'
        . '<p class="hint">JPG, PNG oder WebP. Am besten ein Porträt im Hochformat vor ruhigem Hintergrund. Das Bild wird auf 4:5 zugeschnitten.</p>'
        . ($p['photo'] ? check('Foto entfernen', 'remove_photo', false) : '') . '</div>'
        . '<div class="card stack">' . choice('Bereich', 'section', SECTIONS, $p['section']) . '<div class="cols">' . field('Titel', 'title', $p['title'], 'autocomplete="off" placeholder="z. B. Dipl.-Ing."') . field('Name', 'name', $p['name'], 'required autocomplete="off"') . '</div>'
        . field('Funktion', 'role', $p['role'], 'autocomplete="off" list="roles" placeholder="z. B. Schatzmeister"') . '<datalist id="roles">' . implode('', array_map(fn($r) => '<option value="' . e($r) . '">', array_column(rows("SELECT DISTINCT role FROM people WHERE role != ''"), 'role'))) . '</datalist>'
        . field('E-Mail', 'email', $p['email'], 'type="email" autocomplete="off"', 'Wird auf der Website gezeigt.') . area('Kurzvorstellung', 'bio', $p['bio'], 3, 'Optional, ein bis zwei Sätze, höchstens 600 Zeichen.', 'maxlength="600"')
        . check('Auf der Website zeigen', 'visible', (bool) $p['visible']) . '<div class="row"><button class="btn primary">Speichern</button><a class="btn" href="/admin/vorstand">Abbrechen</a></div></div></form>';
    if ($person && isset($person['id'])) {
        $body .= '<div class="card danger-zone narrow"><p>Wer nur vorübergehend nicht erscheinen soll, wird besser ausgeblendet.</p>' . delete_button('Person entfernen', "$person[name] entfernen?") . '</div>';
    }
    admin_page($person && isset($person['id']) ? trim("$person[title] $person[name]") : 'Person hinzufügen', $body, back: '/admin/vorstand');
}
