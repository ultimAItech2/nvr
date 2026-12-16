<?php
// Fills a new database with the content taken over from nv-rostock.de. Members are never seeded.
function seed(PDO $pdo): void
{
    $read = fn(string $name) => json_decode(file_get_contents(APP . "/seed/$name.json"), true, 512, JSON_THROW_ON_ERROR);
    $add = function (string $table, array $data) use ($pdo): int {
        $pdo->prepare("INSERT INTO $table (" . implode(', ', array_keys($data)) . ') VALUES (' . implode(', ', array_fill(0, count($data), '?')) . ')')->execute(array_values($data));
        return (int) $pdo->lastInsertId();
    };
    foreach ($read('people') as $position => $person) {
        $add('people', $person + ['position' => $position]);
    }
    foreach ($read('events') as $event) {
        if (isset($event['report'])) {
            $event['report'] = '/' . $event['report'];
        }
        $add('events', $event);
    }
    $plain = fn(string $html) => html_entity_decode(preg_replace('~<a href="([^"]+)">(.*?)</a>~', '[$2]($1)', str_replace('{{root}}', '/', $html)));
    foreach (array_reverse($read('news')) as $item) {
        $body = implode("\n\n", array_map($plain, $item['body']));
        if (!empty($item['links'])) {
            $body .= "\n\n" . implode("\n", array_map(fn($l) => "- [$l[1]](" . str_replace('{{root}}', '/', $l[0]) . ')', $item['links']));
        }
        $id = $add('news', ['date' => $item['date'], 'slug' => $item['slug'], 'title' => $item['title'], 'teaser' => $item['teaser'], 'body' => $body]);
        foreach ($item['images'] as $position => [$name, $alt]) {
            $file = str_starts_with($name, '../') ? 'assets/' . substr($name, 3) . '.webp' : "assets/news/$name.webp";
            [$width, $height] = getimagesize(PUB . "/$file");
            $add('news_images', ['news_id' => $id, 'file' => $file, 'alt' => $alt, 'width' => $width, 'height' => $height, 'position' => $position]);
        }
    }
}
