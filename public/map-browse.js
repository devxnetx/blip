// The event drawer and the event list of the map. map.js loads after this file and calls into it.
const PHONE_BAR = 58;
const LIST_STEP = 40;

const CALENDAR_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="15" rx="3"/><path d="M4 10h16M8 3v4M16 3v4"/></svg>';
const PLACE_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 10.5c0 5-7 10.5-7 10.5s-7-5.5-7-10.5a7 7 0 0 1 14 0z"/><circle cx="12" cy="10.5" r="2.5"/></svg>';

const browseEl = document.getElementById('browse');
const browseList = document.getElementById('browse-list');
let browseGroup = null;
let browseCategory = '';
let browseLimit = LIST_STEP;
let browseLook = '';
let browseBefore = 'peek';
let desktopList = false;

const safeBottom = () => Number.parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--safe-bottom')) || 0;

const browseSheet = KostaaSheet.create(browseEl, {
  stops: (height) => ({
    peek: 74 + PHONE_BAR + safeBottom(),
    half: Math.round(height * 0.56),
    full: height - 84,
  }),
  scroller: '#browse-list',
  onRest(name) {
    if (name === 'peek' && browseGroup) {
      closeGroup();
    }
    renderBrowse();
  },
});

const panelSheet = KostaaSheet.create(document.getElementById('panel'), {
  stops: (height) => ({ half: Math.round(height * 0.64), full: height - 28 }),
  scroller: '.pin-scroll',
  onClose: () => closePanel(),
});

function sofiaText(iso, options) {
  return new Intl.DateTimeFormat('bg-BG', { timeZone: 'Europe/Sofia', ...options }).format(new Date(iso));
}

function dayDistance(iso, now = Date.now()) {
  const from = sofiaDayKey(new Date(now));
  const to = sofiaDayKey(new Date(iso));
  return Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86400000);
}

const capital = (text) => text.charAt(0).toUpperCase() + text.slice(1);

// "Днес", "Утре", or "Петък, 2 януари". Notes and running events belong to today.
function dayTitle(pin, now = Date.now()) {
  if (!pin.starts_at || Date.parse(pin.starts_at) <= now) {
    return 'Сега';
  }
  const days = dayDistance(pin.starts_at, now);
  if (days <= 0) {
    return 'Днес';
  }
  return days === 1 ? 'Утре' : capital(sofiaText(pin.starts_at, { weekday: 'long', day: 'numeric', month: 'long' }));
}

// Midnight means that the source gave no hour.
function hourOf(pin) {
  const hour = clockInSofia(new Date(pin.starts_at));
  return hour === '00:00' ? '' : hour;
}

// The short time in a row. The day already stands above the row.
function rowWhen(pin, now = Date.now()) {
  if (FEED && !pin.starts_at) {
    return pin.price;
  }
  if (pin.starts_at && Date.parse(pin.starts_at) > now) {
    return hourOf(pin) || 'часът не е обявен';
  }
  return timeLeft(pin.expires_at, now);
}

// The full time in the open event.
function fullWhen(pin, now = Date.now()) {
  if (!pin.starts_at || Date.parse(pin.starts_at) <= now) {
    return timeLeft(pin.expires_at, now);
  }
  const hour = hourOf(pin);
  return hour ? `${dayTitle(pin, now)}, ${hour}` : dayTitle(pin, now);
}

function fact(icon, text, hot = false) {
  const item = document.createElement('span');
  item.className = hot ? 'fact is-hot' : 'fact';
  item.innerHTML = icon;
  item.append(text);
  return item;
}

function eventRow(pin, now) {
  const row = document.createElement('button');
  row.type = 'button';
  row.className = 'event-row';
  const photo = safeUrl(pin.thumb_url || pin.image_url);
  const face = document.createElement('span');
  face.className = photo ? 'event-face' : 'event-face is-plain';
  if (photo) {
    const image = document.createElement('img');
    image.alt = '';
    image.loading = 'lazy';
    image.decoding = 'async';
    image.src = pin.thumb_url || pin.image_url;
    face.append(image);
  } else {
    face.textContent = Array.from(pin.message || '·')[0];
  }
  const copy = document.createElement('span');
  copy.className = 'event-copy';
  const title = document.createElement('strong');
  title.textContent = pin.message;
  const facts = document.createElement('span');
  facts.className = 'facts';
  const when = rowWhen(pin, now);
  if (when) {
    facts.append(fact(FEED && !pin.starts_at ? '' : CALENDAR_ICON, when, timeHot(pin, now)));
  }
  if (pin.dates > 1) {
    facts.append(fact('', `${pin.dates} дати`));
  }
  const kind = categoryLabel(pin.category);
  const place = listCity() ? '' : cityNameFor(pin);
  if (place) {
    facts.append(fact(PLACE_ICON, place));
  } else if (kind) {
    facts.append(fact('', kind));
  }
  copy.append(title, facts);
  row.append(face, copy);
  row.addEventListener('click', () => {
    openPin(pin);
    focusPin(pin);
  });
  return row;
}

function byStart(a, b) {
  const now = Date.now();
  const at = (pin) => Math.max(now, Date.parse(pin.starts_at || '') || 0);
  return at(a) - at(b) || a.id - b.id;
}

// The part of the map that no drawer covers.
function openView() {
  const box = viewBox();
  if (desktopMap()) {
    return box;
  }
  const canvas = map.getCanvas();
  const covered = (74 + PHONE_BAR + safeBottom()) / Math.max(canvas.clientHeight, 1);
  return { ...box, south: box.south + (box.north - box.south) * covered };
}

function browseRows() {
  if (browseGroup) {
    const ids = new Set(browseGroup);
    return shownPins().filter((pin) => ids.has(pin.id)).sort(byStart);
  }
  // Inside a city the list holds the whole city, so its number is the one in the list of cities.
  // Far from every city, or over several of them, it holds what the map shows.
  const city = listCity();
  if (city) {
    return shownPins().filter((pin) => cityNameFor(pin) === city).sort(byStart);
  }
  const view = openView();
  return shownPins().filter((pin) => covers(pin, view)).sort(byStart);
}

function listCity() {
  return map.getZoom() >= 9.5 ? currentCityName('') : '';
}

function paintCategories(rows) {
  const root = document.getElementById('browse-categories');
  const size = (id) => rows.filter((pin) => pin.category === id).length;
  const found = [...new Set(rows.map((pin) => pin.category).filter((id) => categoryLabel(id)))].sort((a, b) => size(b) - size(a));
  if (browseCategory && !found.includes(browseCategory)) {
    browseCategory = '';
  }
  root.hidden = found.length < 2;
  if (root.hidden) {
    return;
  }
  root.replaceChildren(...['', ...found].map((id) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = id === browseCategory ? 'chip on' : 'chip';
    button.textContent = id ? categoryLabel(id) : 'Всички';
    const count = document.createElement('small');
    count.textContent = String(id ? size(id) : rows.length);
    button.append(count);
    button.addEventListener('click', () => {
      browseCategory = id;
      browseLimit = LIST_STEP;
      browseList.scrollTop = 0;
      renderBrowse();
    });
    return button;
  }));
}

function renderBrowse() {
  if (browseEl.hidden) {
    return;
  }
  const all = browseRows();
  const title = document.getElementById('browse-title');
  const city = listCity();
  title.textContent = all.length ? eventCount(all.length) : (FEED ? 'Тук няма места' : 'Тук няма събития');
  document.getElementById('browse-place').textContent = browseGroup
    ? 'на това място'
    : (all.length ? (city ? `в ${city}` : 'в този изглед') : 'Премести картата или избери град');
  document.getElementById('browse-close').hidden = !browseGroup && !desktopMap();
  document.getElementById('open-pins').setAttribute('aria-expanded', String(!browseEl.hidden));

  // A resting drawer shows only its title, so its rows wait until it is opened.
  if (!desktopMap() && browseSheet.rest() === 'peek') {
    return;
  }
  const now = Date.now();
  paintCategories(all);
  const rows = browseCategory ? all.filter((pin) => pin.category === browseCategory) : all;
  const look = [browseCategory, browseLimit, ...rows.map((pin) => `${pin.id}:${pin.message}:${pin.dates || ''}:${rowWhen(pin, now)}:${pin.thumb_url || ''}`)].join('|');
  if (look === browseLook) {
    return;
  }
  browseLook = look;
  const parts = [];
  let day = '';
  rows.slice(0, browseLimit).forEach((pin) => {
    const next = dayTitle(pin, now);
    if (next !== day && !(FEED && !pin.starts_at)) {
      day = next;
      const heading = document.createElement('h3');
      heading.textContent = next;
      parts.push(heading);
    }
    parts.push(eventRow(pin, now));
  });
  if (rows.length > browseLimit) {
    const more = document.createElement('button');
    more.type = 'button';
    more.className = 'list-more';
    more.textContent = `Покажи още ${Math.min(LIST_STEP, rows.length - browseLimit)}`;
    more.addEventListener('click', () => {
      browseLimit += LIST_STEP;
      renderBrowse();
    });
    parts.push(more);
  }
  if (!rows.length) {
    const cities = document.createElement('button');
    cities.type = 'button';
    cities.className = 'list-more';
    cities.textContent = 'Избери град';
    cities.addEventListener('click', openCities);
    parts.push(cities);
  }
  browseList.replaceChildren(...parts);
}

function paintBar() {
  const asked = !document.getElementById('cities-modal').hidden ? 'open-cities-tab'
    : !document.getElementById('pin-search').hidden ? 'open-search-mobile'
      : browseSheet.rest() && browseSheet.rest() !== 'peek' ? 'open-list' : 'open-map-tab';
  document.querySelectorAll('.phone-bar button').forEach((button) => {
    const on = button.id === asked;
    button.classList.toggle('is-on', on);
    if (on) {
      button.setAttribute('aria-current', 'true');
    } else {
      button.removeAttribute('aria-current');
    }
  });
}

new MutationObserver(paintBar).observe(document.body, { attributes: true, attributeFilter: ['hidden', 'data-rest'], subtree: true });

function openGroup(node) {
  if (!panel.hidden) {
    closePanel();
  }
  browseGroup = node.pins.map((pin) => pin.id);
  browseCategory = '';
  browseLimit = LIST_STEP;
  const zoom = cards.openZoom(node);
  const closer = document.getElementById('browse-zoom');
  closer.hidden = zoom === null;
  closer.onclick = () => {
    closeGroup();
    browseSheet.show('peek');
    viewTouched = true;
    map.easeTo({ center: [node.longitude, node.latitude], zoom: zoom + 0.1, duration: 600 });
  };
  browseSheet.show('half');
  browseList.scrollTop = 0;
  renderBrowse();
}

function closeGroup() {
  if (!browseGroup) {
    return;
  }
  browseGroup = null;
  document.getElementById('browse-zoom').hidden = true;
  if (desktopMap()) {
    browseEl.hidden = !desktopList;
    renderBrowse();
  }
}

// On a wide screen the list opens and closes beside the map.
function toggleDesktopList() {
  desktopList = browseEl.hidden;
  browseEl.hidden = !desktopList;
  browseLook = '';
  renderBrowse();
}

function showBrowse(name) {
  if (desktopMap()) {
    browseEl.hidden = !browseGroup && !desktopList;
    renderBrowse();
    return;
  }
  browseSheet.show(name);
}

// An open event takes the drawer's place, and gives it back as it was.
function hideBrowse() {
  browseBefore = browseSheet.rest() || 'peek';
  browseSheet.hide();
}

document.getElementById('browse-close').addEventListener('click', () => {
  if (!browseGroup) {
    desktopList = false;
  }
  closeGroup();
  showBrowse('peek');
});

window.matchMedia('(min-width: 801px)').addEventListener('change', () => {
  browseGroup = null;
  showBrowse('peek');
});
