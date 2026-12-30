<?php
/**
 * JSON API:
 *   GET                              videos and categories
 *   POST   {"text"}                  adds every YouTube link found in the text
 *   PATCH  {"id", "field", "value"}  changes one field of a video
 *   DELETE {"id"}                    deletes a video
 *   POST   {"category", "category_en"}       adds a category; the English name may be empty
 *   PATCH  {"category_id", "lang", "name"}   changes the Polish ("pl") or English ("en") name
 *   DELETE {"category_id"}           deletes a category; its videos stay, without a category
 *
 * Created: 2026.12.29
 * Updated: 2026.12.30
 */
declare(strict_types=1);
require __DIR__ . '/db.php';
requireLocalHost();

const MAX_LINKS = 50;
const MAX_NOTE = 10000;
const MAX_CATEGORY = 60;

function reply(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    exit(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
}

/** Video ID from any common YouTube address, or null. */
function youtubeId(string $link): ?string
{
    $url = parse_url(preg_match('~^https?://~i', $link) ? $link : 'https://' . $link);
    $host = preg_replace('/^(www|m|music)\./', '', strtolower($url['host'] ?? ''));
    $path = $url['path'] ?? '';
    parse_str($url['query'] ?? '', $query);
    $id = null;
    if ($host === 'youtu.be') {
        $id = explode('/', $path)[1] ?? null;
    } elseif ($host === 'youtube.com' && $path === '/watch') {
        $id = $query['v'] ?? null;
    } elseif ($host === 'youtube.com' && preg_match('~^/(?:shorts|live|embed)/([^/]+)~', $path, $m)) {
        $id = $m[1];
    }
    return is_string($id) && preg_match('/^[\w-]{11}$/D', $id) ? $id : null;
}

/** oEmbed answer: [HTTP status (0 = no connection), title, channel, thumbnail]. */
function metadata(string $id): array
{
    $curl = curl_init('https://www.youtube.com/oembed?format=json&url='
        . rawurlencode('https://www.youtube.com/watch?v=' . $id));
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8]);
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $data = $status === 200 && is_string($body) ? json_decode($body, true) : null;
    return [$status, $data['title'] ?? null, $data['author_name'] ?? null, $data['thumbnail_url'] ?? null];
}

/** Length in seconds from the video page (oEmbed does not give it), or null when unknown, e.g. for a live stream. */
function videoLength(string $id): ?int
{
    $curl = curl_init('https://www.youtube.com/watch?v=' . $id);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8,
        CURLOPT_ENCODING => '']);
    $page = curl_exec($curl);
    $pattern = '/"videoDetails":\{"videoId":"' . $id . '".*?"lengthSeconds":"(\d+)"/s';
    return is_string($page) && preg_match($pattern, $page, $m) ? ((int) $m[1] ?: null) : null;
}

function addVideos(string $text): array
{
    $result = ['added' => 0, 'duplicates' => 0, 'without_title' => 0, 'not_found' => [], 'invalid' => [], 'on_list' => []];
    $ids = [];
    foreach (preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
        $id = youtubeId($word);
        if ($id === null) {
            // Other words (titles, numbering) are skipped; only things that look like links are reported.
            if (preg_match('~^https?://|youtube\.com|youtu\.be~i', $word)) {
                $result['invalid'][] = $word;
            }
        } elseif (isset($ids[$id])) {
            $result['duplicates']++;
        } else {
            $ids[$id] = true;
        }
    }
    if (count($ids) > MAX_LINKS) {
        reply(['error' => 'too_many'], 400);
    }
    $find = db()->prepare('SELECT title, duration FROM video WHERE youtube_id = ?');
    $save = db()->prepare('INSERT INTO video (youtube_id, title, channel, thumbnail, duration) VALUES (?, ?, ?, ?, ?)
        ON CONFLICT (youtube_id) DO UPDATE SET title = excluded.title, channel = excluded.channel,
            thumbnail = excluded.thumbnail, duration = coalesce(excluded.duration, duration)
        WHERE excluded.title IS NOT NULL');
    $saveLength = db()->prepare('UPDATE video SET duration = ? WHERE youtube_id = ?');
    foreach (array_map('strval', array_keys($ids)) as $id) {
        $find->execute([$id]);
        $old = $find->fetch();
        $find->closeCursor();
        if ($old && $old['title'] !== null) {
            if ($old['duration'] === null) { // adding the link again retries
                $saveLength->execute([videoLength($id), $id]);
            }
            $result['duplicates']++;
            $result['on_list'][] = $id;
            continue;
        }
        [$status, $title, $channel, $thumbnail] = metadata($id);
        if (!$old && in_array($status, [400, 404], true)) {
            $result['not_found'][] = $id;
            continue;
        }
        // Offline or embedding blocked: keep the video without a title; adding the link again retries.
        $save->execute([$id, $title, $channel, $thumbnail, $status === 0 ? null : videoLength($id)]);
        $result[$old ? 'duplicates' : 'added']++;
        $result['on_list'][] = $id;
        $result['without_title'] += $title === null ? 1 : 0;
    }
    return $result;
}

/** Change one field of a video: urgency, usefulness, category_id, note or watched. */
function updateVideo(int $id, string $field, mixed $value): void
{
    $isCategory = function (int $category): bool {
        $find = db()->prepare('SELECT 1 FROM category WHERE id = ?');
        $find->execute([$category]);
        return (bool) $find->fetchColumn();
    };
    $valid = match ($field) {
        'urgency', 'usefulness' => $value === null || in_array($value, [1, 2, 3], true),
        'category_id' => $value === null || (is_int($value) && $isCategory($value)),
        'note' => is_string($value) && mb_strlen($value) <= MAX_NOTE,
        'watched' => is_bool($value),
        default => false,
    };
    if (!$valid) {
        reply(['error' => 'bad_request'], 400);
    }
    if ($field === 'note') {
        $value = trim($value) === '' ? null : $value;
    } elseif ($field === 'watched') {
        $field = 'watched_at';
        $value = $value ? gmdate('Y-m-d H:i:s') : null;
    }
    // $field is one of the names listed above, never free text from the request.
    $update = db()->prepare("UPDATE video SET $field = ? WHERE id = ?");
    $update->execute([$value, $id]);
    if ($update->rowCount() === 0) {
        reply(['error' => 'not_found'], 404);
    }
}

/**
 * Trimmed category name; refuses too long and repeated names (letter case ignored).
 * $column is name (Polish, required) or name_en (null when empty).
 */
function categoryName(string $name, string $column, ?int $ownId = null): ?string
{
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    if ($name === '' && $column === 'name_en') {
        return null;
    }
    if ($name === '' || mb_strlen($name) > MAX_CATEGORY) {
        reply(['error' => 'bad_request'], 400);
    }
    foreach (db()->query("SELECT id, $column AS name FROM category WHERE $column IS NOT NULL") as $other) {
        if ($other['id'] !== $ownId && mb_strtolower($other['name']) === mb_strtolower($name)) {
            reply(['error' => 'duplicate'], 409);
        }
    }
    return $name;
}

$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'GET') {
    reply([
        'videos' => db()->query('SELECT * FROM video ORDER BY id DESC')->fetchAll(),
        'categories' => db()->query('SELECT id, name, name_en FROM category ORDER BY id')->fetchAll(),
    ]);
}
if (!in_array($method, ['POST', 'PATCH', 'DELETE'], true)) {
    reply(['error' => 'method'], 405);
}
// A JSON content type cannot be sent by a form on another site, so foreign pages cannot change anything.
if (!str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    reply(['error' => 'content_type'], 415);
}
if (!backupDb()) {
    reply(['error' => 'backup'], 500);
}
$input = json_decode(file_get_contents('php://input'), true);
if ($method === 'POST' && is_string($input['text'] ?? null)) {
    reply(addVideos($input['text']));
}
if ($method === 'PATCH' && is_int($input['id'] ?? null) && is_string($input['field'] ?? null)) {
    updateVideo($input['id'], $input['field'], $input['value'] ?? null);
    reply(['ok' => true]);
}
if ($method === 'POST' && is_string($input['category'] ?? null)) {
    $english = $input['category_en'] ?? '';
    if (!is_string($english)) {
        reply(['error' => 'bad_request'], 400);
    }
    $names = [categoryName($input['category'], 'name'), categoryName($english, 'name_en')];
    db()->prepare('INSERT INTO category (name, name_en) VALUES (?, ?)')->execute($names);
    reply(['id' => (int) db()->lastInsertId()]);
}
if ($method === 'PATCH' && is_int($input['category_id'] ?? null) && is_string($input['name'] ?? null)
    && in_array($input['lang'] ?? null, ['pl', 'en'], true)) {
    $column = $input['lang'] === 'en' ? 'name_en' : 'name';
    $name = categoryName($input['name'], $column, $input['category_id']);
    $rename = db()->prepare("UPDATE category SET $column = ? WHERE id = ?");
    $rename->execute([$name, $input['category_id']]);
    if ($rename->rowCount() === 0) {
        reply(['error' => 'not_found'], 404);
    }
    reply(['id' => $input['category_id'], 'name' => $name]);
}
if ($method === 'DELETE' && is_int($input['category_id'] ?? null)) {
    db()->prepare('DELETE FROM category WHERE id = ?')->execute([$input['category_id']]);
    reply(['ok' => true]);
}
if ($method === 'DELETE' && is_int($input['id'] ?? null)) {
    db()->prepare('DELETE FROM video WHERE id = ?')->execute([$input['id']]);
    reply(['ok' => true]);
}
reply(['error' => 'bad_request'], 400);
