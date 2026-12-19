<?php
declare(strict_types=1);

const AUDIENCES = ['newsletter' => 'Newsletter-Empfänger', 'mitglieder' => 'Alle aktiven Mitglieder (Vereinsmitteilung)'];
const BATCH = 10;

/** E-mail => unsubscribe token (empty for club notices), each address once. */
function newsletter_recipients(string $audience): array
{
    $list = [];
    $members = rows("SELECT email, token FROM members WHERE status = 'aktiv' AND email != ''" . ($audience === 'mitglieder' ? '' : ' AND newsletter = 1') . ' ORDER BY id');
    foreach ($members as $m) {
        $list[mb_strtolower($m['email'])] ??= $audience === 'mitglieder' ? '' : $m['token'];
    }
    if ($audience !== 'mitglieder') {
        foreach (rows("SELECT email, token FROM subscribers WHERE status = 'aktiv' ORDER BY id") as $s) {
            $list[mb_strtolower($s['email'])] ??= $s['token'];
        }
    }
    return $list;
}

function leave_link(string $token): string
{
    return $token === '' ? '' : config('url') . "/newsletter/abmelden/$token/";
}

function newsletters_list(): void
{
    $html = '';
    foreach (rows("SELECT n.*, (SELECT count(*) FROM deliveries WHERE newsletter_id = n.id AND status = 'gesendet') AS sent FROM newsletters n ORDER BY CASE status WHEN 'gesendet' THEN 1 ELSE 0 END, id DESC") as $n) {
        $state = ['entwurf' => badge('Entwurf', 'muted'), 'sendet' => badge('Wird gesendet', 'warn'), 'gesendet' => badge('Gesendet', 'good')][$n['status']];
        $html .= "<tr><td><a href=\"/admin/newsletter/$n[id]\">" . e($n['subject']) . '</a><small>' . e(AUDIENCES[$n['audience']] ?? '') . "</small></td><td>$state</td><td class=\"num\">" . ($n['status'] === 'entwurf' ? '' : $n['sent'])
            . '</td><td class="nowrap">' . de_date($n['sent_at'] ?: $n['created_at']) . '</td></tr>';
    }
    $count = count(newsletter_recipients('newsletter'));
    $admin = current_user()['role'] === 'admin';
    admin_page('Newsletter', '<p class="intro">Aktuell erhalten <strong>' . $count . '</strong> Adressen den Newsletter: Mitglieder, die ihn wünschen, und bestätigte Abonnenten von der Website.'
        . ($admin ? ' <a href="/admin/newsletter/empfaenger">Empfänger ansehen</a>' : '') . '</p>'
        . ($html ? "<div class=\"table\"><table><thead><tr><th>Betreff</th><th>Status</th><th class=\"num\">Empfänger</th><th>Datum</th></tr></thead><tbody>$html</tbody></table></div>" : '<p class="empty">Noch kein Newsletter geschrieben.</p>'),
        '<a class="btn primary" href="/admin/newsletter/neu">' . admin_icon('plus') . 'Newsletter schreiben</a>');
}

function newsletter_page(string $id): void
{
    $letter = $id === 'neu' ? null : row('SELECT * FROM newsletters WHERE id = ?', [$id]);
    if ($id !== 'neu' && !$letter) {
        redirect('/admin/newsletter');
    }
    $me = current_user();
    if ($letter && $letter['status'] !== 'entwurf') {
        newsletter_report($letter);
        return;
    }
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = post('action');
        if ($action === 'delete' && $letter) {
            query('DELETE FROM newsletters WHERE id = ?', [$id]);
            flash('Entwurf gelöscht.');
            redirect('/admin/newsletter');
        }
        $data = ['subject' => line('subject', 150), 'body' => post('body', 30000), 'audience' => isset(AUDIENCES[post('audience')]) ? post('audience') : 'newsletter'];
        if ($action === 'events') {
            $data['body'] = rtrim($data['body']) . "\n\n" . upcoming_events_text();
        }
        if ($data['subject'] === '') {
            $error = 'Bitte geben Sie einen Betreff ein.';
        } else {
            $letter ? update('newsletters', (int) $id, $data) : $id = (string) insert('newsletters', $data + ['created_by' => $me['name'], 'created_at' => now()]);
            if ($action === 'test') {
                try {
                    send_newsletter_mail($data, $me['email'], '', true);
                    flash("Testversand an $me[email] ist unterwegs.");
                } catch (RuntimeException $problem) {
                    flash('Der Testversand hat nicht geklappt: ' . $problem->getMessage(), 'bad');
                }
            } elseif ($action === 'send') {
                redirect("/admin/newsletter/$id/senden");
            } else {
                flash('Entwurf gespeichert.');
            }
            redirect("/admin/newsletter/$id" . ($action === 'events' ? '#f-body' : ''));
        }
        $letter = $data + ($letter ?? []);
    }
    $n = $letter ?? ['subject' => '', 'body' => "Moin,\n\n", 'audience' => 'newsletter'];
    $counts = array_map(fn($a) => count(newsletter_recipients($a)), array_combine(array_keys(AUDIENCES), array_keys(AUDIENCES)));
    $labels = array_map(fn($k, $l) => "$l · $counts[$k] Adressen", array_keys(AUDIENCES), AUDIENCES);
    $saved = $letter && isset($letter['id']);
    $body = ($error ? '<p class="alert bad" role="alert">' . e($error) . '</p>' : '') . '<form method="post" class="card form-grid narrow-form">' . csrf()
        . field('Betreff', 'subject', $n['subject'], 'required maxlength="150" autocomplete="off"') . choice('Empfänger', 'audience', array_combine(array_keys(AUDIENCES), $labels), $n['audience'])
        . '<p class="hint">Vereinsmitteilungen gehen an alle aktiven Mitglieder mit E-Mail-Adresse, auch ohne Newsletter-Wunsch. Bitte nur für Vereinsangelegenheiten wie Einladungen zur Mitgliederversammlung.</p>'
        . area('Text', 'body', $n['body'], 18, markup_hint()) . '<div class="row"><button class="btn" name="action" value="events" formnovalidate>' . admin_icon('calendar') . 'Kommende Termine einfügen</button></div>'
        . '<div class="row sticky"><button class="btn primary" name="action" value="save">Entwurf speichern</button><button class="btn" name="action" value="test">' . admin_icon('mail') . 'Test an mich</button>'
        . ($saved ? "<a class=\"btn\" href=\"/admin/newsletter/$id/vorschau\" target=\"_blank\" rel=\"noopener\">" . admin_icon('external') . 'Vorschau</a>' : '')
        . '<button class="btn send" name="action" value="send">Weiter zum Versand ' . admin_icon('back') . '</button></div></form>';
    if ($saved) {
        $body .= '<div class="card danger-zone narrow">' . delete_button('Entwurf löschen', 'Diesen Entwurf löschen?') . '</div>';
    }
    admin_page($saved ? $n['subject'] : 'Newsletter schreiben', $body, back: '/admin/newsletter');
}

function upcoming_events_text(): string
{
    $events = rows("SELECT * FROM events WHERE published = 1 AND date >= substr(?, 1, length(date)) ORDER BY date, time LIMIT 8", [date('Y-m-d')]);
    if (!$events) {
        return '## Termine';
    }
    return "## Unsere nächsten Termine\n\n" . implode("\n", array_map(fn($ev) => '- **' . event_when($ev) . "**: $ev[title]" . ($ev['place'] ? " ($ev[place])" : ''), $events))
        . "\n\nAlle Termine: [nv-rostock.de/veranstaltungen](/veranstaltungen/)";
}

function send_newsletter_mail(array $letter, string $to, string $token, bool $test = false): void
{
    $leave = leave_link($token);
    $subject = ($test ? '[Test] ' : '') . $letter['subject'];
    $headers = $leave ? ['List-Unsubscribe' => "<$leave>", 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'] : [];
    send_mail($to, $subject, newsletter_text($letter['subject'], $letter['body'], $leave), newsletter_html($letter['subject'], $letter['body'], $leave), $headers);
}

function newsletter_preview(string $id): void
{
    $letter = row('SELECT * FROM newsletters WHERE id = ?', [$id]);
    if (!$letter) {
        redirect('/admin/newsletter');
    }
    // The mail layout uses inline styles, so this page gets its own, even stricter rules.
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; frame-ancestors 'none'; form-action 'none'");
    echo newsletter_html($letter['subject'], $letter['body'], $letter['audience'] === 'mitglieder' ? '' : '#');
}

function newsletter_send(string $id): void
{
    $letter = row('SELECT * FROM newsletters WHERE id = ?', [$id]);
    if (!$letter) {
        redirect('/admin/newsletter');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = post('action');
        if ($action === 'start' && $letter['status'] === 'entwurf') {
            db()->beginTransaction();
            foreach (newsletter_recipients($letter['audience']) as $email => $token) {
                query('INSERT INTO deliveries (newsletter_id, email, token) VALUES (?, ?, ?) ON CONFLICT DO NOTHING', [$id, $email, $token]);
            }
            update('newsletters', (int) $id, ['status' => 'sendet']);
            db()->commit();
            log_activity("Newsletter „$letter[subject]“ wird versendet");
        } elseif ($action === 'retry') {
            query("UPDATE deliveries SET status = 'wartet', error = '' WHERE newsletter_id = ? AND status = 'fehler'", [$id]);
            update('newsletters', (int) $id, ['status' => 'sendet']);
        } elseif ($action === 'batch' && $letter['status'] === 'sendet') {
            send_batch($letter);
        }
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            header('Content-Type: application/json');
            echo json_encode(delivery_counts((int) $id));
            return;
        }
        redirect("/admin/newsletter/$id/senden");
    }
    if ($letter['status'] === 'entwurf') {
        $count = count(newsletter_recipients($letter['audience']));
        $body = '<div class="card narrow stack"><dl class="facts"><div><dt>Betreff</dt><dd>' . e($letter['subject']) . '</dd></div><div><dt>Empfänger</dt><dd>' . e(AUDIENCES[$letter['audience']]) . ": <strong>$count Adressen</strong></dd></div></dl>"
            . ($count ? '<p>Haben Sie sich den Testversand angesehen? Einmal verschickt, lässt sich ein Newsletter nicht zurückholen.</p><form method="post" class="row">' . csrf()
                . "<input type=\"hidden\" name=\"action\" value=\"start\"><button class=\"btn primary\">Jetzt an $count Adressen senden</button><a class=\"btn\" href=\"/admin/newsletter/$id\">Zurück zum Text</a></form>"
                : '<p class="alert warn">Für diese Auswahl gibt es noch keine Empfänger.</p>') . '</div>';
        admin_page('Newsletter senden', $body, back: "/admin/newsletter/$id");
        return;
    }
    newsletter_report($letter);
}

/** Sends the next few messages. Rows are claimed first, so two open tabs never send twice. */
function send_batch(array $letter): void
{
    @set_time_limit(120);
    // SQLite locks the whole file; Postgres locks the claimed rows and skips rows another tab holds.
    is_pg() ? db()->beginTransaction() : db()->exec('BEGIN IMMEDIATE');
    $batch = rows("SELECT * FROM deliveries WHERE newsletter_id = ? AND status = 'wartet' ORDER BY id LIMIT " . BATCH . (is_pg() ? ' FOR UPDATE SKIP LOCKED' : ''), [$letter['id']]);
    foreach ($batch as $d) {
        update('deliveries', (int) $d['id'], ['status' => 'unterwegs', 'at' => time()]);
    }
    is_pg() ? db()->commit() : db()->exec('COMMIT');
    foreach ($batch as $d) {
        try {
            send_newsletter_mail($letter, $d['email'], $d['token']);
            update('deliveries', (int) $d['id'], ['status' => 'gesendet', 'at' => time()]);
        } catch (RuntimeException $problem) {
            update('deliveries', (int) $d['id'], ['status' => 'fehler', 'error' => mb_substr($problem->getMessage(), 0, 200), 'at' => time()]);
        }
    }
    if (!value("SELECT count(*) FROM deliveries WHERE newsletter_id = ? AND status IN ('wartet', 'unterwegs')", [$letter['id']])) {
        update('newsletters', (int) $letter['id'], ['status' => 'gesendet', 'sent_at' => now()]);
        log_activity("Newsletter „$letter[subject]“ versendet");
    }
}

function delivery_counts(int $id): array
{
    $counts = ['wartet' => 0, 'unterwegs' => 0, 'gesendet' => 0, 'fehler' => 0];
    foreach (rows('SELECT status, count(*) AS n FROM deliveries WHERE newsletter_id = ? GROUP BY status', [$id]) as $r) {
        $counts[$r['status']] = (int) $r['n'];
    }
    return $counts + ['total' => array_sum($counts), 'done' => $counts['wartet'] === 0 && $counts['unterwegs'] === 0];
}

function newsletter_report(array $letter): void
{
    $c = delivery_counts((int) $letter['id']);
    $percent = $c['total'] ? (int) floor(100 * ($c['gesendet'] + $c['fehler']) / $c['total']) : 100;
    $body = '<div class="card narrow stack">';
    if ($letter['status'] === 'sendet') {
        $body .= "<div class=\"progress\" data-send=\"/admin/newsletter/$letter[id]/senden\" data-csrf=\"" . e($_SESSION['csrf']) . '"><p><strong data-sent>' . $c['gesendet'] . "</strong> von $c[total] verschickt" . ($c['fehler'] ? ", <span data-failed>$c[fehler]</span> Fehler" : '') . '</p>'
            . "<progress max=\"100\" value=\"$percent\">$percent %</progress><p class=\"hint\" data-status>Bitte lassen Sie diese Seite geöffnet, bis alles verschickt ist. Sie können sie auch später wieder öffnen, dann geht es weiter.</p></div>"
            . '<form method="post" class="row no-js">' . csrf() . '<input type="hidden" name="action" value="batch"><button class="btn primary">Nächste ' . BATCH . ' senden</button></form>';
    } else {
        $body .= '<dl class="facts"><div><dt>Verschickt</dt><dd>' . de_date($letter['sent_at'], true) . "</dd></div><div><dt>Empfänger</dt><dd>$c[gesendet] von $c[total]</dd></div></dl>";
    }
    if ($c['fehler']) {
        $failed = rows("SELECT email, error FROM deliveries WHERE newsletter_id = ? AND status = 'fehler' LIMIT 30", [$letter['id']]);
        $body .= '<div class="alert warn"><p>Nicht zugestellt:</p><ul>' . implode('', array_map(fn($f) => '<li>' . e($f['email']) . ' <small>' . e($f['error']) . '</small></li>', $failed)) . '</ul></div>'
            . '<form method="post">' . csrf() . '<input type="hidden" name="action" value="retry"><button class="btn">Fehlgeschlagene erneut versuchen</button></form>';
    }
    $body .= "<p><a href=\"/admin/newsletter/$letter[id]/vorschau\" target=\"_blank\" rel=\"noopener\">So sah der Newsletter aus</a></p></div>";
    admin_page($letter['subject'], $body, $letter['status'] === 'sendet' ? badge('Wird gesendet', 'warn') : badge('Gesendet', 'good'), back: '/admin/newsletter');
}

function subscribers_page(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'delete') {
        $s = row('SELECT * FROM subscribers WHERE id = ?', [post('id')]);
        if ($s) {
            query('DELETE FROM subscribers WHERE id = ?', [$s['id']]);
            log_activity("Abonnent $s[email] gelöscht", true);
            flash("$s[email] gelöscht.");
        }
        redirect('/admin/newsletter/empfaenger');
    }
    $html = '';
    foreach (rows("SELECT * FROM subscribers ORDER BY CASE status WHEN 'aktiv' THEN 0 WHEN 'offen' THEN 1 ELSE 2 END, email") as $s) {
        $html .= '<tr><td>' . e($s['email']) . '</td><td>' . ['aktiv' => badge('Bestätigt', 'good'), 'offen' => badge('Nicht bestätigt', 'warn'), 'abgemeldet' => badge('Abgemeldet', 'muted')][$s['status']]
            . '</td><td class="nowrap">' . de_date($s['confirmed_at'] ?: $s['created_at']) . '</td><td><form method="post" class="inline" data-confirm="' . e($s['email']) . ' löschen?">' . csrf()
            . "<input type=\"hidden\" name=\"action\" value=\"delete\"><input type=\"hidden\" name=\"id\" value=\"$s[id]\"><button class=\"link danger\">Löschen</button></form></td></tr>";
    }
    $members = (int) value("SELECT count(*) FROM members WHERE status = 'aktiv' AND newsletter = 1 AND email != ''");
    admin_page('Newsletter-Empfänger', '<p class="intro">Außerdem erhalten <a href="/admin/mitglieder">' . $members . ' Mitglieder</a> den Newsletter, bei denen „Erhält den Newsletter“ angekreuzt ist. '
        . 'Abonnenten melden sich auf der Website an und bestätigen per E-Mail. Unbestätigte Anmeldungen bekommen nichts.</p>'
        . ($html ? "<div class=\"table\"><table><thead><tr><th>E-Mail</th><th>Status</th><th>Seit</th><th></th></tr></thead><tbody>$html</tbody></table></div>" : '<p class="empty">Noch keine Anmeldungen über die Website.</p>'), back: '/admin/newsletter');
}
