<?php
/**
 * Main page and router; the router keeps data/ and other project files from being served.
 * Start: php -S 127.0.0.1:7538 index.php   (always with index.php at the end)
 *
 * Created: 2026.12.29
 * Updated: 2026.12.30
 */
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (in_array($path, ['/api.php', '/js/app.js', '/css/app.css'], true)) {
    return false;
}
require __DIR__ . '/db.php';
requireLocalHost();
if (!in_array($path, ['/', '/index.php'], true)) {
    http_response_code(404);
    exit('Not found');
}
if (in_array($_GET['lang'] ?? null, ['pl', 'en'], true)) {
    setcookie('lang', $_GET['lang'], ['expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax']);
    header('Location: /');
    exit;
}
$lang = currentLang();
$texts = texts();
$t = fn(string $key): string => htmlspecialchars($texts[$key], ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $t('title') ?></title>
<link rel="icon" href="data:,">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
<link rel="stylesheet" href="/css/app.css">
</head>
<body data-texts="<?= htmlspecialchars(json_encode($texts, JSON_THROW_ON_ERROR), ENT_QUOTES) ?>">
<main class="container py-4">
  <header class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0"><?= $t('title') ?></h1>
    <nav aria-label="<?= $t('language') ?>">
<?php foreach (['pl', 'en'] as $n => $l): ?>
      <?= $n ? '| ' : '' ?><a href="/?lang=<?= $l ?>"<?= $l === $lang ? ' class="fw-bold text-body text-decoration-none" aria-current="true"' : '' ?>><?= strtoupper($l) ?></a>
<?php endforeach ?>
    </nav>
  </header>
  <form id="add" class="mb-4">
    <label for="links" class="visually-hidden"><?= $t('links_label') ?></label>
    <div class="d-flex align-items-start gap-2 mb-2" data-full>
      <textarea id="links" class="form-control" rows="1" required autofocus placeholder="<?= $t('links_label') ?>"></textarea>
      <button class="btn btn-primary px-4 py-2"><?= $t('add') ?></button>
    </div>
    <div class="d-flex align-items-center gap-3">
      <div id="message" role="status"></div>
      <a id="show-all" href="/" class="ms-auto d-none"><?= $t('show_all') ?></a>
      <div class="small ms-auto text-nowrap" data-full>
        <a href="#" class="bookmarklet text-decoration-none me-2" title="<?= $t('bookmarklet_hint') ?>" aria-label="<?= $t('to_watch') ?>">🎬</a>
        <a href="#" class="bookmarklet" title="<?= $t('bookmarklet_hint') ?>">+ <?= $t('to_watch') ?></a>
      </div>
    </div>
  </form>
  <ul class="nav nav-tabs mb-3" id="tabs" data-full>
<?php foreach (['to_watch', 'watched'] as $n => $tab): ?>
    <li class="nav-item"><button type="button" class="nav-link<?= $n ? '' : ' active' ?>" data-tab="<?= $tab ?>" aria-pressed="<?= $n ? 'false' : 'true' ?>"><?= $t($tab) ?> <span class="badge text-bg-secondary"></span></button></li>
<?php endforeach ?>
    <li class="nav-item ms-auto"><button type="button" class="nav-link" id="categories-toggle" aria-expanded="false" aria-controls="categories"><?= $t('categories') ?></button></li>
  </ul>
  <section id="categories" class="card card-body mb-3 d-none" aria-label="<?= $t('categories') ?>">
    <div id="category-list" class="row g-2 mb-3"></div>
    <form id="category-add" class="d-flex flex-wrap align-items-center gap-2">
      <input name="category" class="form-control form-control-sm w-auto" required maxlength="60" placeholder="<?= $t('new_category') ?>" aria-label="<?= $t('new_category') ?>">
      <input name="category_en" class="form-control form-control-sm w-auto" maxlength="60" placeholder="<?= $t('category_en') ?>" aria-label="<?= $t('category_en') ?>">
      <button class="btn btn-sm btn-primary"><?= $t('add') ?></button>
      <div id="category-message" role="status" class="text-danger"></div>
    </form>
  </section>
  <div id="filters" class="d-flex flex-wrap gap-2 mb-3" role="search" data-full>
    <input type="search" id="search" class="form-control" placeholder="<?= $t('search') ?>" aria-label="<?= $t('search') ?>">
    <select id="category-filter" class="form-select" aria-label="<?= $t('category') ?>"></select>
    <select id="sort" class="form-select" aria-label="<?= $t('sort') ?>">
<?php foreach (['newest', 'urgency', 'usefulness', 'oldest', 'shortest', 'longest', 'title'] as $order): ?>
      <option value="<?= $order ?>"<?= $order === 'urgency' ? ' selected' : '' ?>><?= $t('sort_' . $order) ?></option>
<?php endforeach ?>
    </select>
  </div>
  <div id="videos" class="row g-3"></div>
</main>
<script src="/js/app.js"></script>
</body>
</html>
