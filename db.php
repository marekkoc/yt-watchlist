<?php
/**
 * SQLite connection, schema, backup and interface texts shared by index.php and api.php.
 * Set YT_DB to use another database file (tests).
 *
 * Created: 2026.12.29
 * Updated: 2026.12.30
 */
declare(strict_types=1);

/** Polish name => English name. */
const START_CATEGORIES = [
    'Motywacja i rozwój' => 'Motivation and growth',
    'Psychologia i sens życia' => 'Psychology and meaning of life',
    'Zdrowie' => 'Health',
    'Publicystyka' => 'Current affairs',
    'AI i programowanie' => 'AI and programming',
    'Elektronika' => 'Electronics',
    'Inne' => 'Other',
];

function db(): PDO
{
    static $db = null;
    if ($db) {
        return $db;
    }
    $file = getenv('YT_DB') ?: __DIR__ . '/data/yt-watchlist.db';
    if (!is_dir(dirname($file))) {
        mkdir(dirname($file), 0700, true);
    }
    $db = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA foreign_keys = ON');
    $version = (int) $db->query('PRAGMA user_version')->fetchColumn();
    if ($version === 0) {
        $db->beginTransaction();
        $db->exec('CREATE TABLE category (
            id INTEGER PRIMARY KEY,
            name TEXT NOT NULL UNIQUE,
            name_en TEXT
        )');
        $db->exec('CREATE TABLE video (
            id INTEGER PRIMARY KEY,
            youtube_id TEXT NOT NULL UNIQUE,
            title TEXT,
            channel TEXT,
            thumbnail TEXT,
            duration INTEGER,
            urgency INTEGER CHECK (urgency BETWEEN 1 AND 3),
            usefulness INTEGER CHECK (usefulness BETWEEN 1 AND 3),
            category_id INTEGER REFERENCES category(id) ON DELETE SET NULL,
            note TEXT,
            watched_at TEXT,
            added_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
        $insert = $db->prepare('INSERT INTO category (name, name_en) VALUES (?, ?)');
        foreach (START_CATEGORIES as $name => $english) {
            $insert->execute([$name, $english]);
        }
        $db->exec('PRAGMA user_version = 3');
        $db->commit();
    } elseif ($version < 3) {
        if (!backupDb()) {
            throw new RuntimeException('Backup failed, the database was not upgraded');
        }
        $db->beginTransaction();
        if ($version === 1) {
            $db->exec('ALTER TABLE category ADD COLUMN name_en TEXT');
            $translate = $db->prepare('UPDATE category SET name_en = ? WHERE name = ?');
            foreach (START_CATEGORIES as $name => $english) {
                $translate->execute([$english, $name]);
            }
        }
        $db->exec('ALTER TABLE video ADD COLUMN duration INTEGER'); // seconds
        $db->exec('PRAGMA user_version = 3');
        $db->commit();
    }
    return $db;
}

/**
 * Copies the database to backups/ next to it, before the first change in every hour.
 * Keeps the 10 newest copies and the oldest one of each of the last 10 days with copies.
 * Returns false when the copy could not be made.
 */
function backupDb(): bool
{
    $dir = dirname(db()->query('PRAGMA database_list')->fetch()['file']) . '/backups';
    $copy = $dir . '/yt-watchlist-' . date('Ymd-H') . '.db';
    if (is_file($copy)) {
        return true;
    }
    $tmp = "$copy.tmp";
    try {
        if (!is_dir($dir) && !@mkdir($dir, 0700)) {
            return false;
        }
        if (is_file($tmp)) {
            unlink($tmp);
        }
        db()->exec('VACUUM INTO ' . db()->quote($tmp));
        chmod($tmp, 0600);
        if (!rename($tmp, $copy)) {
            return false;
        }
    } catch (PDOException $e) {
        error_log('Backup failed: ' . $e->getMessage());
        return false;
    }
    $copies = array_values(preg_grep('/^yt-watchlist-\d{8}-\d{2}\.db$/', scandir($dir))); // sorted by name = by time
    $days = [];
    foreach ($copies as $name) {
        $days[substr($name, 0, 21)] ??= $name;
    }
    foreach (array_diff($copies, array_slice($copies, -10), array_slice($days, -10)) as $name) {
        unlink("$dir/$name");
    }
    return true;
}

/** Interface language from the cookie shared by all hub apps. */
function currentLang(): string
{
    return ($_COOKIE['lang'] ?? '') === 'en' ? 'en' : 'pl';
}

function texts(): array
{
    return json_decode(file_get_contents(__DIR__ . '/lang/' . currentLang() . '.json'), true, 8, JSON_THROW_ON_ERROR);
}

/** Stop requests that reach the server under a foreign host name (DNS rebinding). */
function requireLocalHost(): void
{
    if (!preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $_SERVER['HTTP_HOST'] ?? '')) {
        http_response_code(403);
        exit('Forbidden');
    }
}
