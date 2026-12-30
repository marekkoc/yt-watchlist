# yt-watchlist

A small web app that keeps the YouTube videos you want to watch, instead of dozens of open
browser tabs. It runs on your own computer, for one user: no account, no API key, no cloud,
just PHP and one SQLite file.

![The list of videos](screenshots/list.png)

## Features

- **Add videos** by pasting one or more links (up to 50 at once). The title, channel, thumbnail and
  length are fetched from YouTube; videos already on the list are not added twice.
- **Add with one click** from any YouTube video page, using a button on the bookmarks bar.
- **Two ratings**, one to three stars each: urgency (what to watch first) and usefulness
  (what is worth coming back to).
- **Categories** that you can add, rename and delete, with Polish and English names.
- **Notes**, a "watched" tab, search, a category filter and seven sort orders.
- **Automatic backups** of the database.
- **Interface in Polish and English**, switched with `PL | EN` in the top right corner
  (Polish at the first start).

## Requirements

- PHP 8.1 or newer with the `pdo_sqlite`, `curl` and `mbstring` extensions
- Internet access: video details and thumbnails come from YouTube, Bootstrap from a CDN

On Ubuntu or Debian:

```bash
sudo apt install php-cli php-sqlite3 php-curl php-mbstring
```

The app is developed and used on Linux. It has not been tested on Windows or macOS.

## Run

In the project folder:

```bash
php -S 127.0.0.1:7538 index.php
```

Then open <http://localhost:7538>. The database is created at the first start.

> **Important:** always keep `index.php` at the end of the command. It decides which files the
> browser may read; without it your database could be downloaded. The app has no login, so keep
> it on `127.0.0.1` and do not put it on a public server.

To see how it works with some content, paste the whole of
[`examples/videos.txt`](examples/videos.txt) into the field at the top of the page.

## Button for the bookmarks bar

Drag `🎬` or `+ To watch` from the page to the bookmarks bar. You can also click it, which copies
its address, and paste that address into a new bookmark.

Clicked on a YouTube video page, the button opens a small window, adds the video and lets you set
the ratings, category and note right away. The app has to be running.

<img src="screenshots/add-window.png" alt="The small window after adding a video" width="380">

## Categories

The `Categories` tab opens the list of categories. Deleting a category does not delete its videos.

![Editing categories](screenshots/categories.png)

## Your data

- Everything is in one file, `data/yt-watchlist.db`. The app sends YouTube only the video IDs.
- Before the first change in every hour the database is copied to `data/backups/`. The app keeps
  the 10 newest copies and the oldest one of each of the last 10 days with copies.
- To restore a copy, stop the app, copy the chosen file over `data/yt-watchlist.db` and start the
  app again.
- To move the list to another computer, stop the app and copy `data/yt-watchlist.db`.
- To use another database file, set `YT_DB`:

  ```bash
  YT_DB=/tmp/test.db php -S 127.0.0.1:7538 index.php
  ```

## Files

```
index.php      page and router
api.php        JSON API: videos and categories
db.php         database, backups, language
js/app.js      the whole front end, no build step
css/app.css    look, on top of Bootstrap 5
lang/          interface texts, Polish and English
examples/      example videos
```

## License

[MIT](LICENSE). The thumbnails in the screenshots belong to the authors of the videos.
