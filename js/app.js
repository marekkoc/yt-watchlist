/*
 * Adding links, the video list, ratings, categories, notes and the watched state.
 *
 * Created: 2026.12.29
 * Updated: 2026.12.30
 */
'use strict';

const texts = JSON.parse(document.body.dataset.texts);
const form = document.getElementById('add');
const links = document.getElementById('links');
const message = document.getElementById('message');
const tabs = document.querySelectorAll('#tabs [data-tab]');
const categoryMessage = document.getElementById('category-message');
const search = document.getElementById('search');
const categoryFilter = document.getElementById('category-filter');
const sort = document.getElementById('sort');
let videos = [];
let categories = [];
let tab = 'to_watch';

// Window opened by the bookmarks bar button: adds the given link and shows only that video.
const linkToAdd = new URLSearchParams(location.search).get('add');
let onlyVideo = null;

// Tells the other open windows of the app that something has changed.
const channel = new BroadcastChannel('yt_watchlist');
let lastSave = Promise.resolve();
let saveCount = 0;
let refreshWaiting = false;

function element(tag, className, text) {
  const e = document.createElement(tag);
  e.className = className;
  if (text !== undefined) e.textContent = text;
  return e;
}

/** Label with three stars; clicking the current star clears the rating. */
function stars(video, field) {
  const row = element('div', 'd-flex justify-content-between align-items-center');
  row.append(element('span', 'small', texts[field]));
  const group = element('div', 'text-nowrap');
  group.setAttribute('role', 'group');
  group.setAttribute('aria-label', texts[field]);
  for (const level of [1, 2, 3]) {
    const on = level <= (video[field] || 0);
    const star = element('button', 'btn btn-sm border-0 p-0 px-1 fs-5 lh-1 ' + (on ? 'text-warning' : 'text-secondary'), on ? '★' : '☆');
    star.type = 'button';
    star.title = texts[field + '_' + level];
    star.setAttribute('aria-label', level + ': ' + star.title);
    star.setAttribute('aria-pressed', String(level === video[field]));
    star.addEventListener('click', () => {
      change(video, field, level === video[field] ? null : level);
      render();
    });
    group.append(star);
  }
  row.append(group);
  return row;
}

function categorySelect(video) {
  const select = element('select', 'form-select form-select-sm');
  select.setAttribute('aria-label', texts.category);
  select.append(new Option(texts.no_category, ''), ...categories.map(c => new Option(categoryLabel(c), c.id)));
  select.value = video.category_id ?? '';
  select.addEventListener('change', () => change(video, 'category_id', select.value ? Number(select.value) : null));
  return select;
}

/** The same choice as buttons, for the small window: nothing has to open; clicking the current one clears it. */
function categoryButtons(video) {
  const group = element('div', 'category-buttons');
  group.setAttribute('role', 'group');
  group.setAttribute('aria-label', texts.category);
  for (const category of categories) {
    const on = category.id === video.category_id;
    const button = element('button', 'btn btn-sm' + (on ? ' active' : ''), categoryLabel(category));
    button.type = 'button';
    button.setAttribute('aria-pressed', String(on));
    button.addEventListener('click', () => {
      change(video, 'category_id', on ? null : category.id);
      render();
    });
    group.append(button);
  }
  return group;
}

/** Saved shortly after typing stops, and at once when the field loses focus. */
function noteField(video) {
  const note = element('textarea', 'form-control form-control-sm');
  note.rows = 1;
  note.maxLength = 10000;
  note.placeholder = texts.note;
  note.setAttribute('aria-label', texts.note);
  note.value = video.note || '';
  let timer;
  const save = () => {
    clearTimeout(timer);
    if (note.value !== (video.note || '')) change(video, 'note', note.value);
  };
  note.addEventListener('input', () => {
    clearTimeout(timer);
    timer = setTimeout(save, 700);
  });
  note.addEventListener('change', save);
  return note;
}

/** Seconds as on YouTube: 9:05 or 1:09:05. */
function clock(seconds) {
  const two = n => String(n).padStart(2, '0');
  const hours = Math.floor(seconds / 3600);
  const minutes = Math.floor(seconds / 60) % 60;
  return (hours ? hours + ':' + two(minutes) : minutes) + ':' + two(seconds % 60);
}

function videoCard(video) {
  const link = className => {
    const a = element('a', className);
    a.href = 'https://www.youtube.com/watch?v=' + video.youtube_id;
    a.target = '_blank';
    a.rel = 'noopener';
    return a;
  };
  const column = element('div', 'col-sm-6 col-lg-4 col-xl-3');
  const card = element('div', 'card h-100');
  const image = element('img', 'card-img-top object-fit-cover');
  image.src = video.thumbnail || 'https://i.ytimg.com/vi/' + video.youtube_id + '/hqdefault.jpg';
  image.alt = '';
  image.loading = 'lazy';
  image.style.aspectRatio = '16 / 9';
  const imageLink = link('position-relative');
  imageLink.tabIndex = -1;
  imageLink.append(image);
  if (video.duration) {
    const length = element('span', 'length');
    length.append(element('span', 'visually-hidden', texts.duration + ': '), clock(video.duration));
    imageLink.append(length);
  }
  const title = link('title fw-semibold text-body text-decoration-none');
  title.textContent = video.title || texts.no_title + ' (' + video.youtube_id + ')';

  const watched = element('button', 'btn btn-sm btn-outline-success', video.watched_at ? texts.mark_to_watch : '✓ ' + texts.mark_watched);
  watched.type = 'button';
  watched.addEventListener('click', () => {
    change(video, 'watched', !video.watched_at);
    render();
  });
  const remove = element('button', 'btn btn-sm btn-outline-danger', texts.delete);
  remove.type = 'button';
  remove.addEventListener('click', () => {
    if (!confirm(texts.confirm_delete + '\n\n' + title.textContent)) return;
    videos = videos.filter(v => v !== video);
    render();
    send('DELETE', { id: video.id }).catch(saveFailed);
  });

  const heading = element('div', 'mb-auto');
  heading.append(title, element('div', 'small text-body-secondary', video.channel || ''));
  const buttons = element('div', 'd-flex justify-content-between');
  buttons.append(watched, remove);
  const body = element('div', 'card-body d-flex flex-column gap-2');
  const ratings = element('div', 'ratings');
  ratings.append(stars(video, 'urgency'), stars(video, 'usefulness'));
  body.append(heading, ratings, linkToAdd === null ? categorySelect(video) : categoryButtons(video), noteField(video), buttons);
  card.append(imageLink, body);
  column.append(card);
  return column;
}

const newestFirst = (a, b) => b.id - a.id;

/** Videos without a rating, length or title go last; equal ones are sorted from the newest. */
const orders = {
  newest: newestFirst,
  urgency: (a, b) => (b.urgency || 0) - (a.urgency || 0) || newestFirst(a, b),
  usefulness: (a, b) => (b.usefulness || 0) - (a.usefulness || 0) || newestFirst(a, b),
  oldest: (a, b) => a.id - b.id,
  shortest: (a, b) => (a.duration ?? Infinity) - (b.duration ?? Infinity) || newestFirst(a, b),
  longest: (a, b) => (b.duration || 0) - (a.duration || 0) || newestFirst(a, b),
  title: (a, b) => !a.title - !b.title
    || (a.title || '').localeCompare(b.title || '', 'pl', { numeric: true, ignorePunctuation: true }) || newestFirst(a, b),
};

/** Shows the active tab in the chosen order. */
function render() {
  for (const button of tabs) {
    const active = button.dataset.tab === tab;
    button.classList.toggle('active', active);
    button.setAttribute('aria-pressed', String(active));
    button.querySelector('.badge').textContent = inTab(button.dataset.tab).length;
  }
  if (linkToAdd !== null) {
    document.getElementById('videos').replaceChildren(
      ...videos.filter(v => v.youtube_id === onlyVideo).map(video => {
        const column = videoCard(video);
        column.className = 'col-12';
        return column;
      }));
    return;
  }
  const shown = inTab(tab).filter(matchesFilters).sort(orders[sort.value]);
  const emptyText = inTab(tab).length ? texts.no_match : tab === 'watched' ? texts.empty_watched : texts.empty;
  const empty = element('p', 'text-body-secondary', emptyText);
  document.getElementById('videos').replaceChildren(...(shown.length ? shown.map(videoCard) : [empty]));
}

/** Lower case without accents, so "zolw" finds "Żółw". */
function plain(text) {
  return text.toLowerCase().replaceAll('ł', 'l').normalize('NFD').replace(/\p{M}/gu, '');
}

/** Chosen category and every searched word, looked for in the title, channel and note. */
function matchesFilters(video) {
  const category = categoryFilter.value;
  if (category && String(video.category_id ?? 'none') !== category) return false;
  const content = plain([video.title, video.channel, video.note].join(' '));
  return plain(search.value).split(/\s+/).every(word => content.includes(word));
}

function renderCategoryFilter() {
  const chosen = categoryFilter.value;
  categoryFilter.replaceChildren(new Option(texts.all_categories, ''),
    ...categories.map(c => new Option(categoryLabel(c), c.id)), new Option(texts.no_category, 'none'));
  categoryFilter.value = chosen;
  if (categoryFilter.selectedIndex < 0) categoryFilter.value = ''; // the chosen category was deleted
}

function inTab(name) {
  return videos.filter(v => (name === 'watched') === Boolean(v.watched_at));
}

/** Updates the page data at once and saves in the background; on failure the list is reloaded. */
function change(video, field, value) {
  if (field === 'watched') video.watched_at = value ? 'now' : null;
  else video[field] = value;
  send('PATCH', { id: video.id, field, value }).catch(saveFailed);
}

function saveFailed(error) {
  showError(error);
  loadVideos().catch(() => {});
}

async function request(options) {
  const response = await fetch('/api.php', options);
  const data = await response.json();
  if (!response.ok) throw new Error(data.error);
  return data;
}

function send(method, data) {
  const save = request({
    method,
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(data),
    keepalive: method === 'PATCH', // lets a note finish saving when the window is closed
  }).then(result => {
    channel.postMessage('changed');
    return result;
  });
  saveCount++;
  lastSave = save.catch(() => {});
  return save;
}

function isTyping() {
  return document.hasFocus() && document.activeElement.matches('#videos textarea, #category-list input');
}

/** Saves a note that is still being typed, without waiting for the field to lose focus. */
function saveOpenNote() {
  const field = document.activeElement;
  if (field?.matches('#videos textarea')) field.dispatchEvent(new Event('change'));
}

/** Reloads the list after a change in another window; waits while a note or a category name is being typed here. */
async function refresh() {
  refreshWaiting = isTyping();
  if (refreshWaiting) return;
  saveOpenNote();
  await lastSave;
  const count = saveCount;
  const data = await request();
  if (count !== saveCount || isTyping()) return refresh();
  ({ videos, categories } = data);
  renderCategories();
  render();
}

async function loadVideos() {
  ({ videos, categories } = await request());
  renderCategories();
  render();
}

function categoryFailed(error) {
  categoryMessage.textContent = error.message === 'duplicate' ? texts.category_exists : errorText(error);
}

/** Name in the interface language; the Polish one when there is no English name. */
function categoryLabel(category) {
  return (document.documentElement.lang === 'en' && category.name_en) || category.name;
}

/** Field with the Polish or English name of a category, saved when it loses focus. */
function categoryNameField(category, lang) {
  const key = lang === 'en' ? 'name_en' : 'name';
  const field = element('input', 'form-control');
  field.value = category[key] ?? '';
  field.maxLength = 60;
  field.lang = lang;
  field.setAttribute('aria-label', texts['category_' + lang]);
  field.addEventListener('keydown', event => {
    if (event.key === 'Enter') field.blur();
    if (event.key === 'Escape') field.value = category[key] ?? '';
  });
  field.addEventListener('change', async () => {
    categoryMessage.textContent = '';
    if (lang === 'en' || field.value.trim()) {
      try {
        category[key] = (await send('PATCH', { category_id: category.id, lang, name: field.value })).name;
        // Only the option texts change, so a field that has the focus by now is left alone.
        document.querySelectorAll('#videos option[value="' + category.id + '"], #category-filter option[value="' + category.id + '"]').forEach(o => { o.text = categoryLabel(category); });
      } catch (error) {
        categoryFailed(error);
      }
    }
    field.value = category[key] ?? '';
  });
  return field;
}

function renderCategories() {
  renderCategoryFilter();
  document.getElementById('category-list').replaceChildren(...categories.map(category => {
    const remove = element('button', 'btn btn-sm btn-outline-danger', texts.delete);
    remove.type = 'button';
    remove.addEventListener('click', async () => {
      const count = videos.filter(v => v.category_id === category.id).length;
      if (!confirm(texts.confirm_delete_category + '\n\n' + categoryLabel(category) + '\n' + texts.videos_in_category + ': ' + count)) return;
      categoryMessage.textContent = '';
      try {
        await send('DELETE', { category_id: category.id });
        await loadVideos();
      } catch (error) {
        categoryFailed(error);
      }
    });

    const group = element('div', 'input-group input-group-sm');
    group.append(element('span', 'input-group-text', 'PL'), categoryNameField(category, 'pl'),
      element('span', 'input-group-text', 'EN'), categoryNameField(category, 'en'), remove);
    const column = element('div', 'col-lg-6');
    column.append(group);
    return column;
  }));
}

function showMessage(text, isError) {
  message.className = isError ? 'text-danger' : 'text-success';
  message.textContent = text;
}

function errorText(error) {
  return { too_many: texts.too_many, backup: texts.backup_failed }[error.message] ?? texts.error;
}

function showError(error) {
  showMessage(errorText(error), true);
}

form.addEventListener('submit', async event => {
  event.preventDefault();
  const button = form.querySelector('button');
  button.disabled = true;
  showMessage(texts.adding, false);
  try {
    const result = await send('POST', { text: links.value });
    onlyVideo = result.on_list[0] ?? null;
    const parts = [texts.added + ': ' + result.added];
    if (result.duplicates) parts.push(texts.duplicates + ': ' + result.duplicates);
    if (result.without_title) parts.push(texts.without_title + ': ' + result.without_title);
    if (result.not_found.length) parts.push(texts.not_found + ': ' + result.not_found.join(', '));
    if (result.invalid.length) parts.push(texts.invalid + ': ' + result.invalid.join(', '));
    const failed = result.not_found.length + result.invalid.length > 0;
    if (result.added + result.duplicates === 0 && !failed) showMessage(texts.no_links, true);
    else showMessage(parts.join(' · '), failed);
    if (!failed && result.added + result.duplicates > 0) links.value = '';
    if (result.added > 0) search.value = categoryFilter.value = ''; // a new video must not be hidden
    await loadVideos();
  } catch (error) {
    showError(error);
  } finally {
    button.disabled = false;
  }
});

search.addEventListener('input', render);
categoryFilter.addEventListener('change', render);

if (localStorage.getItem('sort') in orders) sort.value = localStorage.getItem('sort');
sort.addEventListener('change', () => {
  localStorage.setItem('sort', sort.value);
  render();
});

for (const button of tabs) {
  button.addEventListener('click', () => {
    tab = button.dataset.tab;
    render();
  });
}

document.getElementById('categories-toggle').addEventListener('click', event => {
  const hidden = document.getElementById('categories').classList.toggle('d-none');
  event.currentTarget.setAttribute('aria-expanded', String(!hidden));
});

document.getElementById('category-add').addEventListener('submit', async event => {
  event.preventDefault();
  categoryMessage.textContent = '';
  try {
    await send('POST', Object.fromEntries(new FormData(event.target)));
    event.target.reset();
    await loadVideos();
  } catch (error) {
    categoryFailed(error);
  }
});

window.addEventListener('pagehide', saveOpenNote);

channel.addEventListener('message', () => refresh().catch(() => {}));
document.addEventListener('focusout', () => {
  // The timeout lets the focus move first and the note's own save start.
  if (refreshWaiting) setTimeout(() => refresh().catch(() => {}));
});

const bookmarkletCode = "javascript:void window.open('" + location.origin
  + "/?add='+encodeURIComponent(location.href),'yt_watchlist','popup,width=480,height=860')";
// Two versions, with an icon only and with text; the link text becomes the name on the bookmarks bar.
for (const bookmarklet of document.querySelectorAll('.bookmarklet')) {
  bookmarklet.href = bookmarkletCode;
  bookmarklet.addEventListener('click', async event => {
    event.preventDefault();
    try {
      await navigator.clipboard.writeText(bookmarkletCode);
      showMessage(texts.bookmarklet_copied, false);
    } catch {
      showMessage(texts.bookmarklet_copy_failed + ' ' + bookmarkletCode, true);
    }
  });
}

if (linkToAdd !== null) {
  history.replaceState(null, '', '/'); // refreshing shows the whole list instead of adding again
  document.querySelectorAll('[data-full]').forEach(e => e.classList.add('d-none'));
  document.getElementById('show-all').classList.remove('d-none');
  links.value = linkToAdd;
  form.requestSubmit();
} else {
  loadVideos().catch(showError);
}
