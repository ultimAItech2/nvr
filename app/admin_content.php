<?php
declare(strict_types=1);

/* ---------- events ---------- */

function events_list(): void
{
    $past = ($_GET['zeigen'] ?? '') === 'vergangen';
    $today = date('Y-m-d');
    $events = rows('SELECT * FROM events WHERE date ' . ($past ? '<' : '>=') . ' substr(?, 1, length(date)) ORDER BY date ' . ($past ? 'DESC' : 'ASC') . ', time', [$today]);
    $html = '';
    foreach ($events as $ev) {
        $html .= '<tr><td class="nowrap">' . e(event_when($ev)) . "</td><td><a href=\"/admin/termine/$ev[id]\">" . e($ev['title']) . '</a>' . ($ev['place'] ? '<small>' . e($ev['place']) . '</small>' : '')
            . '</td><td>' . e($ev['type']) . '</td><td>' . ($ev['published'] ? ($ev['report'] ? badge('Mit Bericht', 'good') : '') : badge('Entwurf', 'muted')) . '</td></tr>';
    }
    $body = tabs('/admin/termine', ['kommend' => 'Kommende Termine', 'vergangen' => 'Vergangene'], $past ? 'vergangen' : 'kommend')
        . ($events ? "<div class=\"table\"><table><thead><tr><th>Wann</th><th>Termin</th><th>Art</th><th></th></tr></thead><tbody>$html</tbody></table></div>"
            : '<div class="empty big"><h2>' . ($past ? 'Keine vergangenen Termine' : 'Kein Termin angekündigt') . '</h2>' . ($past ? '' : '<p>Die Website zeigt dann „Aktuell sind keine Termine angekündigt“ und lädt zum Newsletter ein.</p><div class="row"><a class="btn primary" href="/admin/termine/neu">' . admin_icon('plus') . 'Termin anlegen</a></div>') . '</div>');
    admin_page('Termine', $body, '<a class="btn primary" href="/admin/termine/neu">' . admin_icon('plus') . 'Termin anlegen</a>');
}

function event_when(array $ev): string
{
    return (strlen($ev['date']) === 7 ? MONTHS[(int) substr($ev['date'], 5, 2) - 1] . ' ' . substr($ev['date'], 0, 4) : de_date($ev['date'])) . ($ev['time'] ? ", $ev[time] Uhr" : '');
}

function event_page(string $id): void
{
    $event = $id === 'neu' ? null : row('SELECT * FROM events WHERE id = ?', [$id]);
    if ($id !== 'neu' && !$event) {
        redirect('/admin/termine');
    }
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (post('action') === 'delete' && $event) {
            query('DELETE FROM events WHERE id = ?', [$id]);
            log_activity("Termin „$event[title]“ gelöscht");
            flash('Termin gelöscht.');
            redirect('/admin/termine');
        }
        $data = ['date' => post('date'), 'time' => post('time'), 'end_time' => post('end_time'), 'title' => line('title'), 'type' => line('type'), 'place' => line('place'),
            'text' => post('text', 3000), 'report' => post('report'), 'published' => post('published') ? 1 : 0];
        if (!is_date($data['date'])) {
            $errors[] = 'Bitte geben Sie ein Datum an.';
        } elseif (post('month_only')) {
            $data['date'] = substr($data['date'], 0, 7);
        }
        foreach (['time', 'end_time'] as $t) {
            if ($data[$t] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $data[$t] = substr($data[$t], 0, 5))) {
                $errors[] = 'Bitte prüfen Sie die Uhrzeit.';
            }
        }
        if (post('month_only')) {
            $data['time'] = $data['end_time'] = '';
        }
        if ($data['title'] === '') {
            $errors[] = 'Bitte geben Sie einen Titel ein.';
        }
        if ($data['report'] !== '' && !in_array($data['report'], array_map('news_path', rows('SELECT date, slug FROM news')), true)) {
            $data['report'] = '';
        }
        if (!$errors) {
            $event ? update('events', (int) $id, $data) : $id = (string) insert('events', $data);
            log_activity("Termin „$data[title]“ " . ($event ? 'geändert' : 'angelegt'));
            flash('Gespeichert.' . ($data['published'] ? ' Der Termin steht auf der Website.' : ' Der Termin ist noch nicht veröffentlicht.'));
            redirect('/admin/termine' . (strcmp($data['date'], substr(date('Y-m-d'), 0, strlen($data['date']))) < 0 ? '?zeigen=vergangen' : ''));
        }
        $event = $data + ($event ?? []);
    }
    $ev = $event ?? ['date' => '', 'time' => '18:00', 'end_time' => '', 'title' => '', 'type' => 'Vortrag', 'place' => '', 'text' => '', 'report' => '', 'published' => 1];
    $month = strlen($ev['date']) === 7;
    $reports = ['' => 'Kein Bericht'];
    foreach (rows('SELECT date, slug, title FROM news ORDER BY date DESC') as $n) {
        $reports[news_path($n)] = de_date($n['date']) . ' · ' . $n['title'];
    }
    $types = array_unique([...array_column(rows("SELECT DISTINCT type FROM events WHERE type != '' ORDER BY type"), 'type'), 'Vortrag', 'Vereinsabend', 'Exkursion', 'Unternehmensbesuch']);
    $body = ($errors ? '<p class="alert bad" role="alert">' . implode('<br>', array_map('e', array_unique($errors))) . '</p>' : '') . '<form method="post" class="card form-grid narrow-form">' . csrf()
        . field('Titel', 'title', $ev['title'], 'required autocomplete="off"')
        . '<div class="cols three">' . field('Datum', 'date', $month ? $ev['date'] . '-01' : $ev['date'], 'type="date" required') . field('Beginn', 'time', $ev['time'], 'type="time"' . ($month ? ' disabled' : '')) . field('Ende', 'end_time', $ev['end_time'], 'type="time"' . ($month ? ' disabled' : '')) . '</div>'
        . check('Der genaue Tag steht noch nicht fest', 'month_only', $month, 'Die Website zeigt dann nur den Monat.')
        . '<div class="cols">' . field('Art', 'type', $ev['type'], 'list="types" autocomplete="off"') . field('Ort', 'place', $ev['place'], 'autocomplete="off"') . '</div>'
        . '<datalist id="types">' . implode('', array_map(fn($t) => '<option value="' . e($t) . '">', $types)) . '</datalist>'
        . area('Beschreibung', 'text', $ev['text'], 5, markup_hint()) . choice('Bericht zum Termin', 'report', $reports, $ev['report'])
        . check('Auf der Website zeigen', 'published', (bool) $ev['published']) . '<div class="row"><button class="btn primary">Speichern</button><a class="btn" href="/admin/termine">Abbrechen</a></div></form>';
    if ($event && isset($event['id'])) {
        $body .= '<div class="card danger-zone narrow">' . delete_button('Termin löschen', "Termin „$event[title]“ löschen?") . '</div>';
    }
    admin_page($event && isset($event['id']) ? $event['title'] : 'Termin anlegen', $body, back: '/admin/termine');
}

/* ---------- reports ---------- */

function news_path(array $n): string
{
    return '/' . str_replace('-', '/', $n['date']) . "/$n[slug]/";
}

function news_list(): void
{
    $html = '';
    foreach (rows('SELECT n.*, (SELECT file FROM news_images WHERE news_id = n.id ORDER BY position LIMIT 1) AS cover, (SELECT count(*) FROM news_images WHERE news_id = n.id) AS pictures FROM news n ORDER BY date DESC, id DESC') as $n) {
        $html .= '<tr><td class="thumb-cell">' . ($n['cover'] ? '<img src="/' . e($n['cover']) . '" alt="" width="72" height="48" loading="lazy">' : '<span class="no-thumb"></span>') . '</td><td class="nowrap">' . de_date($n['date'])
            . "</td><td><a href=\"/admin/berichte/$n[id]\">" . e($n['title']) . '</a><small>' . e(mb_substr($n['teaser'], 0, 110)) . '</small></td><td class="num">' . $n['pictures'] . '</td><td>'
            . ($n['published'] ? '<a class="text-link" href="' . news_path($n) . '" target="_blank" rel="noopener">Ansehen</a>' : badge('Entwurf', 'muted')) . '</td></tr>';
    }
    admin_page('Berichte', '<p class="intro">Berichte erscheinen unter <a href="/neuigkeiten/" target="_blank" rel="noopener">Neuigkeiten</a>, der neueste groß. Die drei neuesten stehen auch auf der Startseite.</p>'
        . ($html ? "<div class=\"table\"><table><thead><tr><th><span class=\"visually-hidden\">Bild</span></th><th>Datum</th><th>Bericht</th><th class=\"num\">Bilder</th><th></th></tr></thead><tbody>$html</tbody></table></div>" : '<p class="empty">Noch keine Berichte.</p>'),
        '<a class="btn primary" href="/admin/berichte/neu">' . admin_icon('plus') . 'Bericht schreiben</a>');
}

function news_page(string $id): void
{
    $item = $id === 'neu' ? null : row('SELECT * FROM news WHERE id = ?', [$id]);
    if ($id !== 'neu' && !$item) {
        redirect('/admin/berichte');
    }
    $images = $item ? rows('SELECT * FROM news_images WHERE news_id = ? ORDER BY position, id', [$id]) : [];
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (post('action') === 'delete' && $item) {
            query("UPDATE events SET report = '' WHERE report = ?", [news_path($item)]);
            query('DELETE FROM news WHERE id = ?', [$id]);
            array_map(fn($i) => delete_image($i['file']), $images);
            log_activity("Bericht „$item[title]“ gelöscht");
            flash('Bericht gelöscht.');
            redirect('/admin/berichte');
        }
        $data = ['date' => post('date'), 'title' => line('title', 160), 'teaser' => line('teaser', 320), 'body' => post('body', 30000), 'published' => post('published') ? 1 : 0];
        $data['slug'] = slug(line('slug') ?: $data['title']);
        if (!is_date($data['date'])) {
            $errors[] = 'Bitte geben Sie ein Datum an.';
        }
        if ($data['title'] === '') {
            $errors[] = 'Bitte geben Sie einen Titel ein.';
        }
        if (!$errors && value('SELECT id FROM news WHERE date = ? AND slug = ? AND id != ?', [$data['date'], $data['slug'], $item['id'] ?? 0])) {
            $errors[] = 'Am selben Tag gibt es schon einen Bericht mit dieser Adresse. Bitte ändern Sie die Adresse.';
        }
        $new = [];
        foreach (normalize_files($_FILES['images'] ?? []) as $file) {
            try {
                $new[] = store_image($file, 'news', 1600);
            } catch (InvalidArgumentException $problem) {
                $errors[] = ($file['name'] ? $file['name'] . ': ' : '') . $problem->getMessage();
            }
        }
        if ($errors) {
            array_map(fn($n) => delete_image($n[0]), $new);
        } else {
            db()->beginTransaction();
            if ($item) {
                update('news', (int) $id, $data);
                if (news_path($item) !== news_path($data)) {
                    query('UPDATE events SET report = ? WHERE report = ?', [news_path($data), news_path($item)]);
                }
            } else {
                $id = (string) insert('news', $data);
            }
            $alts = is_array($_POST['alt'] ?? null) ? $_POST['alt'] : [];
            $remove = is_array($_POST['remove'] ?? null) ? $_POST['remove'] : [];
            $cover = (int) post('cover');
            $position = 1;
            foreach ($images as $image) {
                if (isset($remove[$image['id']])) {
                    query('DELETE FROM news_images WHERE id = ?', [$image['id']]);
                    delete_image($image['file']);
                    continue;
                }
                $alt = is_string($alts[$image['id']] ?? null) ? mb_substr(trim($alts[$image['id']]), 0, 300) : $image['alt'];
                update('news_images', (int) $image['id'], ['alt' => $alt, 'position' => $image['id'] === $cover ? 0 : $position++]);
            }
            foreach ($new as [$file, $width, $height]) {
                insert('news_images', ['news_id' => $id, 'file' => $file, 'alt' => '', 'width' => $width, 'height' => $height, 'position' => $position++]);
            }
            db()->commit();
            log_activity("Bericht „$data[title]“ " . ($item ? 'geändert' : 'angelegt'));
            flash($new ? 'Gespeichert. Bitte beschreiben Sie die neuen Bilder kurz, für Menschen, die sie nicht sehen können.' : 'Gespeichert.');
            redirect("/admin/berichte/$id" . ($new ? '#bilder' : ''));
        }
        $item = $data + ($item ?? []);
    }
    $n = $item ?? ['date' => date('Y-m-d'), 'title' => '', 'slug' => '', 'teaser' => '', 'body' => '', 'published' => 1];
    $pictures = '';
    foreach ($images as $i => $image) {
        $pictures .= '<li><img src="' . e(media($image['file'])) . "\" alt=\"\" width=\"160\" height=\"" . (int) round(160 * $image['height'] / $image['width']) . '" loading="lazy"><div class="stack">'
            . "<div class=\"field\"><label for=\"alt$image[id]\">Bildbeschreibung</label><input id=\"alt$image[id]\" name=\"alt[$image[id]]\" value=\"" . e($image['alt']) . '"' . ($image['alt'] ? '' : ' class="needs" placeholder="Was ist zu sehen?"') . '></div><div class="row">'
            . "<label class=\"check\"><input type=\"radio\" name=\"cover\" value=\"$image[id]\"" . ($i === 0 ? ' checked' : '') . '><span>Titelbild</span></label>'
            . "<label class=\"check\"><input type=\"checkbox\" name=\"remove[$image[id]]\" value=\"1\"><span>Entfernen</span></label></div></div></li>";
    }
    $saved = $item && isset($item['id']);
    $body = ($errors ? '<p class="alert bad" role="alert">' . implode('<br>', array_map('e', $errors)) . '</p>' : '') . '<form method="post" enctype="multipart/form-data" class="form-grid">' . csrf()
        . '<div class="card stack">' . field('Titel', 'title', $n['title'], 'required maxlength="160" autocomplete="off" data-slug-source') . '<div class="cols">' . field('Datum', 'date', $n['date'], 'type="date" required')
        . field('Adresse', 'slug', $n['slug'], 'autocomplete="off" pattern="[a-z0-9\-]*" data-slug', 'Teil der Webadresse. Bleibt leer, wird sie aus dem Titel gebildet.') . '</div>'
        . area('Vorspann', 'teaser', $n['teaser'], 2, 'Ein bis zwei Sätze für die Übersicht und Suchmaschinen.', 'maxlength="320"') . area('Text', 'body', $n['body'], 16, markup_hint())
        . check('Veröffentlicht', 'published', (bool) $n['published']) . '</div>'
        . '<div class="card stack" id="bilder"><h2>Bilder</h2>' . ($pictures ? "<ul class=\"pictures\">$pictures</ul>" : '<p class="hint">Noch keine Bilder.</p>')
        . '<div class="field"><label for="f-images">Bilder hinzufügen</label><p class="hint" id="f-images-hint">JPG, PNG oder WebP, mehrere auf einmal möglich. Große Fotos werden automatisch verkleinert. Bitte nur Bilder, für die der Verein die Rechte hat.</p><input id="f-images" type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple aria-describedby="f-images-hint"></div></div>'
        . '<div class="row sticky"><button class="btn primary">Speichern</button>' . ($saved && $n['published'] ? '<a class="btn" href="' . news_path($n) . '" target="_blank" rel="noopener">' . admin_icon('external') . 'Auf der Website ansehen</a>' : '') . '</div></form>';
    if ($saved) {
        $body .= '<div class="card danger-zone narrow">' . delete_button('Bericht löschen', "Bericht „$n[title]“ mit allen Bildern löschen?") . '</div>';
    }
    admin_page($saved ? $n['title'] : 'Bericht schreiben', $body, back: '/admin/berichte');
}

/** Turns PHP's images[name][0] layout into a list of single uploads. */
function normalize_files(array $files): array
{
    $list = [];
    foreach ((array) ($files['error'] ?? []) as $i => $error) {
        if ($error !== UPLOAD_ERR_NO_FILE) {
            $list[] = ['name' => (string) $files['name'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $error, 'size' => $files['size'][$i]];
        }
    }
    return $list;
}
