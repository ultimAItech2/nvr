<?php
declare(strict_types=1);

/** Sends one message as text and, if given, HTML. Throws RuntimeException when the server refuses it. */
function send_mail(string $to, string $subject, string $text, string $html = '', array $headers = []): void
{
    $clean = fn(string $s) => trim(preg_replace('/[\p{C}]+/u', ' ', $s));
    if (!is_email($to)) {
        throw new RuntimeException('Ungültige E-Mail-Adresse');
    }
    $from = config('from');
    $encode = fn(string $s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
    $subject = implode("\r\n ", array_map($encode, mb_str_split($clean($subject), 18)));
    $headers += [
        'From' => $encode($clean(config('from_name'))) . " <$from>",
        'Date' => date(DATE_RFC2822),
        'Message-ID' => '<' . token() . '@' . substr(strrchr($from, '@'), 1) . '>',
        'MIME-Version' => '1.0',
    ];
    $part = fn(string $type, string $body) => "Content-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($body));
    if ($html === '') {
        [$head, $body] = explode("\r\n\r\n", $part('text/plain', $text), 2);
    } else {
        $mark = 'nvr' . token();
        $head = "Content-Type: multipart/alternative; boundary=\"$mark\"";
        $body = "--$mark\r\n" . $part('text/plain', $text) . "--$mark\r\n" . $part('text/html', $html) . "--$mark--\r\n";
    }
    $lines = implode("\r\n", array_map(fn($k, $v) => "$k: $v", array_keys($headers), $headers)) . "\r\n$head";
    if (config('mail') === 'mail') {
        if (!mail($to, $subject, $body, $lines, "-f$from")) {
            throw new RuntimeException('Der Mailserver hat die Nachricht nicht angenommen');
        }
        return;
    }
    smtp_send($from, $to, "To: <$to>\r\nSubject: $subject\r\n$lines\r\n\r\n$body");
}

/** Minimal SMTP client. Address: smtp://host:25 (STARTTLS if offered) or smtps://user:password@host:465. One connection per request. */
function smtp_send(string $from, string $to, string $message): void
{
    static $socket = null;
    $read = function () use (&$socket): string {
        $answer = '';
        do {
            $line = fgets($socket, 2048);
            if ($line === false) {
                $socket = null;
                throw new RuntimeException('Verbindung zum Mailserver unterbrochen');
            }
            $answer .= $line;
        } while (($line[3] ?? ' ') === '-');
        return $answer;
    };
    $say = function (string $command, string $expect) use (&$socket, $read): string {
        fwrite($socket, $command . "\r\n");
        $answer = $read();
        if (!str_starts_with($answer, $expect)) {
            throw new RuntimeException('Mailserver: ' . mb_substr(trim(mb_scrub($answer)), 0, 160));
        }
        return $answer;
    };
    if (!$socket) {
        $url = parse_url(config('mail'));
        $secure = ($url['scheme'] ?? '') === 'smtps';
        $host = $url['host'] ?? '';
        $socket = @stream_socket_client(($secure ? 'ssl://' : 'tcp://') . $host . ':' . ($url['port'] ?? ($secure ? 465 : 25)), $code, $error, 15);
        if (!$socket) {
            throw new RuntimeException('Mailserver nicht erreichbar');
        }
        stream_set_timeout($socket, 20);
        $read();
        $name = 'EHLO ' . (parse_url(config('url'), PHP_URL_HOST) ?: 'localhost');
        $offers = $say($name, '250');
        if (!$secure && stripos($offers, 'STARTTLS') !== false) {
            $say('STARTTLS', '220');
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('Verschlüsselung zum Mailserver fehlgeschlagen');
            }
            $secure = true;
            $say($name, '250');
        }
        if (isset($url['user'])) {
            if (!$secure) {
                throw new RuntimeException('Anmeldung am Mailserver nur über eine verschlüsselte Verbindung');
            }
            $say('AUTH LOGIN', '334');
            $say(base64_encode(rawurldecode($url['user'])), '334');
            $say(base64_encode(rawurldecode($url['pass'] ?? '')), '235');
        }
    } else {
        $say('RSET', '250');
    }
    $say("MAIL FROM:<$from>", '250');
    $say("RCPT TO:<$to>", '25');
    $say('DATA', '354');
    $say(preg_replace('/^\./m', '..', $message) . "\r\n.", '250');
}

/** Wraps newsletter text in a plain, robust e-mail layout. */
function newsletter_html(string $subject, string $body, string $leave): string
{
    $content = markup($body, config('url'));
    $content = str_replace(['<h2>', '<p>', '<ul>', '<a '], [
        '<h2 style="font-size:20px;line-height:1.3;margin:32px 0 8px;color:#00004d">', '<p style="margin:0 0 18px">',
        '<ul style="margin:0 0 18px;padding-left:20px">', '<a style="color:#0d0d8f" '], $content);
    $url = e(config('url'));
    return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . e($subject) . '</title></head>'
        . '<body style="margin:0;background:#f0f0f8;font-family:Manrope,Arial,sans-serif;color:#00004d"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#fff"><tr><td style="background:#000080;color:#d4af37;padding:22px 32px;font-size:15px;font-weight:600">Nautischer Verein Rostock e.V.</td></tr>'
        . '<tr><td style="padding:36px 32px 24px;font-size:16px;line-height:1.65"><h1 style="font-size:27px;line-height:1.2;margin:0 0 22px;letter-spacing:-.02em">' . e($subject) . "</h1>$content</td></tr>"
        . '<tr><td style="padding:20px 32px 28px;border-top:1px solid #d1d1e8;font-size:13px;line-height:1.6;color:#4d4d80">Nautischer Verein Rostock e.V., c/o Dr.-Ing. Thomas Böcker, Hortensienhof 9, 18107 Elmenhorst/Lichtenhagen<br>'
        . "<a style=\"color:#4d4d80\" href=\"$url/impressum/\">Impressum</a> &nbsp; " . ($leave ? '<a style="color:#4d4d80" href="' . e($leave) . '">Newsletter abbestellen</a>' : 'Sie erhalten diese Mitteilung als Mitglied des Vereins.') . '</td></tr></table></td></tr></table></body></html>';
}

function newsletter_text(string $subject, string $body, string $leave): string
{
    $body = preg_replace('/\*\*(.+?)\*\*/u', '$1', str_replace("\r", '', $body));
    $body = preg_replace('/^## /m', '', $body);
    $body = preg_replace_callback('~\[([^\]]+)\]\(([^\s)]+)\)~u', fn($m) => $m[1] . ': ' . ($m[2][0] === '/' ? config('url') : '') . $m[2], $body);
    return "$subject\n\n$body\n\n--\nNautischer Verein Rostock e.V.\n" . config('url') . "/impressum/\n" . ($leave ? "Newsletter abbestellen: $leave\n" : "Sie erhalten diese Mitteilung als Mitglied des Vereins.\n");
}
