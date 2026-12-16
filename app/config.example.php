<?php
// Copy to data/config.php and adjust. Without this file the site uses PHP's mail() and the addresses below.
return [
    'url' => 'https://nv-rostock.de',            // used in e-mail links
    'notify' => 'info@nv-rostock.de',            // receives a note about every new request
    'from' => 'info@nv-rostock.de',
    'from_name' => 'Nautischer Verein Rostock',
    // 'mail' = PHP mail(). Better: your mailbox over SMTP, e.g. 'smtps://USER:PASSWORD@HOST:465' (URL-encode special characters)
    'mail' => 'mail',
];
