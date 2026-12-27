const CATEGORIES = (window.KOSTAA_CATEGORIES && Object.keys(window.KOSTAA_CATEGORIES).length)
  ? window.KOSTAA_CATEGORIES
  : {
      seeking: 'Търся',
      lost: 'Загубено',
      warning: 'Внимание',
      free: 'Безплатно',
      other: 'Друго',
    };

function categoryLabel(id) {
  return CATEGORIES[id] || '';
}
const REVEAL_DELTA = 0.012;
const LINK_DELTA = 0.005;
const CITIES = [
  { name: 'София', find: 'sofia sofiq', latitude: 42.6977, longitude: 23.3219 },
  { name: 'Пловдив', find: 'plovdiv', latitude: 42.1354, longitude: 24.7453 },
  { name: 'Варна', find: 'varna', latitude: 43.2141, longitude: 27.9147 },
  { name: 'Бургас', find: 'burgas', latitude: 42.5048, longitude: 27.4626 },
  { name: 'Стара Загора', find: 'stara zagora', latitude: 42.4258, longitude: 25.6345 },
  { name: 'Русе', find: 'ruse', latitude: 43.8356, longitude: 25.9657 },
  { name: 'Плевен', find: 'pleven', latitude: 43.417, longitude: 24.6067 },
  { name: 'Сливен', find: 'sliven', latitude: 42.6816, longitude: 26.3292 },
  { name: 'Добрич', find: 'dobrich dobric', latitude: 43.5726, longitude: 27.8273 },
  { name: 'Шумен', find: 'shumen sumen', latitude: 43.2712, longitude: 26.9361 },
  { name: 'Перник', find: 'pernik', latitude: 42.6052, longitude: 23.0378 },
  { name: 'Хасково', find: 'haskovo', latitude: 41.9344, longitude: 25.5554 },
  { name: 'Ямбол', find: 'yambol iambol jambol', latitude: 42.4842, longitude: 26.5035 },
  { name: 'Пазарджик', find: 'pazardzhik pazardjik', latitude: 42.1928, longitude: 24.3336 },
  { name: 'Благоевград', find: 'blagoevgrad', latitude: 42.0119, longitude: 23.09 },
  { name: 'Велико Търново', find: 'veliko tarnovo turnovo', latitude: 43.0757, longitude: 25.6172 },
  { name: 'Враца', find: 'vratsa vraca', latitude: 43.2102, longitude: 23.5529 },
  { name: 'Габрово', find: 'gabrovo', latitude: 42.8742, longitude: 25.3187 },
  { name: 'Видин', find: 'vidin', latitude: 43.9916, longitude: 22.8824 },
  { name: 'Монтана', find: 'montana', latitude: 43.4125, longitude: 23.225 },
  { name: 'Ловеч', find: 'lovech', latitude: 43.137, longitude: 24.7142 },
  { name: 'Кърджали', find: 'kardzhali kurdzhali kardjali', latitude: 41.6338, longitude: 25.3777 },
  { name: 'Кюстендил', find: 'kyustendil kustendil', latitude: 42.2839, longitude: 22.6911 },
  { name: 'Разград', find: 'razgrad', latitude: 43.5332, longitude: 26.5242 },
  { name: 'Силистра', find: 'silistra', latitude: 44.1147, longitude: 27.2672 },
  { name: 'Търговище', find: 'targovishte turgovishte', latitude: 43.2494, longitude: 26.5727 },
  { name: 'Смолян', find: 'smolyan', latitude: 41.5774, longitude: 24.7129 },
  { name: 'Казанлък', find: 'kazanlak kazanluk', latitude: 42.6194, longitude: 25.393 },
];

// Without WebGL, or when the map library is missing, the page shows city links instead of a blank screen.
function showMapFallback() {
  const boot = document.getElementById('boot');
  if (boot) {
    boot.hidden = true;
  }
  const box = document.getElementById('map-fallback');
  if (box) {
    box.hidden = false;
  }
}

function createMap(options) {
  try {
    return new maplibregl.Map(options);
  } catch (error) {
    showMapFallback();
    throw error;
  }
}

const map = createMap({
  container: 'map',
  style: 'https://tiles.openfreemap.org/styles/positron',
  center: [25.6345, 42.4258],
  zoom: 12.2,
  pitch: 0,
  bearing: 0,
  maxPitch: 0,
  minZoom: 3,
  maxZoom: 19,
  attributionControl: true,
});
map.addControl(new maplibregl.NavigationControl({ visualizePitch: false }), 'bottom-left');

function softenGreyMap() {
  const paint = (id, prop, value) => {
    if (map.getLayer(id)) {
      map.setPaintProperty(id, prop, value);
    }
  };
  paint('background', 'background-color', 'rgb(222, 223, 220)');
  paint('park', 'fill-color', 'rgb(176, 204, 168)');
  paint('park', 'fill-opacity', 0.85);
  paint('water', 'fill-color', 'rgb(176, 186, 190)');
  paint('landuse_residential', 'fill-color', 'rgb(214, 214, 210)');
  paint('landcover_wood', 'fill-color', 'rgb(186, 200, 178)');
  paint('building', 'fill-color', 'rgb(208, 208, 204)');
  paint('building', 'fill-outline-color', 'rgb(190, 190, 186)');
  paint('road_area_pier', 'fill-color', 'rgb(222, 223, 220)');
  paint('road_pier', 'line-color', 'rgb(222, 223, 220)');

  if (!map.getLayer('landcover_grass')) {
    map.addLayer({
      id: 'landcover_grass',
      type: 'fill',
      source: 'openmaptiles',
      'source-layer': 'landcover',
      filter: ['==', ['get', 'class'], 'grass'],
      paint: {
        'fill-color': 'rgb(186, 206, 174)',
        'fill-opacity': 0.55,
      },
    }, map.getLayer('building') ? 'building' : undefined);
  }

  const place = {
    'icon-image': ['match', ['get', 'subclass'], ['florist', 'furniture'], ['get', 'subclass'], ['get', 'class']],
    'text-anchor': 'top',
    'text-field': ['coalesce', ['get', 'name'], ['get', 'name:latin'], ['get', 'name_en']],
    'text-font': ['Noto Sans Regular'],
    'text-max-width': 9,
    'text-offset': [0, 0.6],
    'text-size': 12,
    'icon-size': 0.85,
  };
  const placePaint = {
    'text-color': '#4a4a46',
    'text-halo-color': '#f4f4f0',
    'text-halo-width': 1.2,
  };
  [
    ['poi_r1', 14, 1, 7],
    ['poi_r7', 15, 7, 20],
    ['poi_r20', 16, 20, 100],
  ].forEach(([id, zoom, from, to]) => {
    if (map.getLayer(id)) {
      return;
    }
    map.addLayer({
      id,
      type: 'symbol',
      source: 'openmaptiles',
      'source-layer': 'poi',
      minzoom: zoom,
      filter: ['all',
        ['match', ['geometry-type'], ['MultiPoint', 'Point'], true, false],
        ['>=', ['get', 'rank'], from],
        ['<', ['get', 'rank'], to],
      ],
      layout: place,
      paint: placePaint,
    });
  });
}
map.on('style.load', softenGreyMap);
let viewTouched = false;
let placed = false;
map.on('dragstart', () => {
  viewTouched = true;
});
map.getContainer().addEventListener('wheel', () => {
  viewTouched = true;
}, { passive: true });
map.on('zoomstart', (event) => {
  if (event.originalEvent) {
    viewTouched = true;
  }
});
map.on('rotatestart', (event) => {
  if (event.originalEvent) {
    viewTouched = true;
  }
});
map.on('pitchstart', (event) => {
  if (event.originalEvent) {
    viewTouched = true;
  }
});

const panel = document.getElementById('panel');
const nearbyEl = document.getElementById('nearby');
const banner = document.getElementById('banner');
const empty = document.getElementById('empty');
const replyText = document.getElementById('reply-text');

let pins = [];
let markers = [];
let pinSpot = new Map();
let slideGen = 0;
const SLIDE_MS = 220;
let selected = null;
const phoneLayout = window.matchMedia('(max-width: 800px)').matches;
// Clubs stay off until the Клубове buttons are back. The saved choice was:
// const savedClubs = localStorage.getItem('kostaa-clubs');
// let clubsOn = savedClubs === null ? !phoneLayout : savedClubs !== '0';
let clubsOn = false;
let venues = [];
let venueMarkers = [];
let selectedVenue = null;
let venueRequest = 0;
const pageParams = new URLSearchParams(window.location.search);
let period = pageParams.get('period') === 'today' ? 'today' : '';
let desktopAhead = '10';
let listCity = '';
let phoneAhead = '10';
if (!window.matchMedia('(min-width: 801px)').matches) {
  const asked = pageParams.get('ahead');
  if (asked === '4' || asked === '10' || asked === 'all') {
    phoneAhead = asked;
  }
}
let replies = [];
let replyError = '';
let listCenter = null;
let requestId = 0;
let nearbyRequest = 0;
let nearbyRows = [];
let listCategory = '';
let loadTimer = 0;
let picking = false;
let relocating = false;
let relocateMode = 'pin';
let placingId = null;
let unassignedRows = [];
let draftMarker = null;

let memoryDeviceId = '';

function newDeviceId() {
  if (crypto.randomUUID) {
    return crypto.randomUUID();
  }
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

function deviceId() {
  const key = 'kostaa-device-id';
  try {
    let id = localStorage.getItem(key) || localStorage.getItem('blip-device-id');
    if (!id) {
      id = memoryDeviceId || newDeviceId();
      localStorage.setItem(key, id);
    }
    return id;
  } catch {
    // A browser that blocks storage still gets a map. The id lasts as long as this page.
    memoryDeviceId = memoryDeviceId || newDeviceId();
    return memoryDeviceId;
  }
}

function headers() {
  return {
    Accept: 'application/json',
    'X-Device-Id': deviceId(),
  };
}

function sofiaClock(utcMs) {
  const fmt = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Europe/Sofia',
    hourCycle: 'h23',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
  });
  const parts = {};
  fmt.formatToParts(new Date(utcMs)).forEach((part) => {
    parts[part.type] = part.value;
  });
  return Date.UTC(+parts.year, +parts.month - 1, +parts.day, +parts.hour, +parts.minute, +parts.second);
}

function sofiaDayRange(now = new Date()) {
  const fmt = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Europe/Sofia',
    hourCycle: 'h23',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  });
  const parts = {};
  fmt.formatToParts(now).forEach((part) => {
    parts[part.type] = part.value;
  });
  const midnight = Date.UTC(+parts.year, +parts.month - 1, +parts.day, 0, 0, 0);
  const nextMidnight = Date.UTC(+parts.year, +parts.month - 1, +parts.day + 1, 0, 0, 0);
  const start = midnight - (sofiaClock(midnight) - midnight);
  const end = nextMidnight - (sofiaClock(nextMidnight) - nextMidnight);
  return { start, end: end - 1 };
}

function occursToday(pin) {
  const startAt = Date.parse(pin.starts_at || pin.created_at);
  const endAt = Date.parse(pin.expires_at);
  if (!Number.isFinite(startAt) || !Number.isFinite(endAt)) {
    return false;
  }
  const day = sofiaDayRange();
  return startAt <= day.end && endAt > day.start;
}

function desktopMap() {
  return window.matchMedia('(min-width: 801px)').matches;
}

function startsWithinDays(pin, days, now = Date.now()) {
  if (!pin.starts_at) {
    return true;
  }
  const start = Date.parse(pin.starts_at);
  if (!Number.isFinite(start) || start <= now) {
    return true;
  }
  return start <= now + days * 24 * 60 * 60 * 1000;
}

const CITY_RADIUS_KM = 18;

function relocateCityName(pin) {
  if (!pin || !Number.isFinite(Number(pin.latitude)) || !Number.isFinite(Number(pin.longitude))) {
    return 'Стара Загора';
  }
  let best = '';
  let bestKm = 40;
  CITIES.forEach((city) => {
    const km = kmBetween(Number(pin.latitude), Number(pin.longitude), city.latitude, city.longitude);
    if (km <= bestKm) {
      bestKm = km;
      best = city.name;
    }
  });
  return best || 'Стара Загора';
}

function cityNameFor(pin) {
  let best = '';
  let bestKm = CITY_RADIUS_KM;
  CITIES.forEach((city) => {
    const km = kmBetween(pin.latitude, pin.longitude, city.latitude, city.longitude);
    if (km <= bestKm) {
      bestKm = km;
      best = city.name;
    }
  });
  return best;
}

function matchesDesktopFilters(pin) {
  if (!desktopMap()) {
    return true;
  }
  if (listCategory && pin.category !== listCategory) {
    return false;
  }
  if (listCity && cityNameFor(pin) !== listCity) {
    return false;
  }
  return true;
}

function phoneWindowMs() {
  if (phoneAhead === 'all') {
    return null;
  }
  return Number(phoneAhead) * 24 * 60 * 60 * 1000;
}

function pinInWindow(pin, now = Date.now()) {
  if (selected && pin.id === selected.id) {
    return true;
  }
  if (desktopMap()) {
    if (!matchesDesktopFilters(pin)) {
      return false;
    }
    if (period === 'today') {
      return occursToday(pin);
    }
    if (desktopAhead === 'all') {
      return true;
    }
    return pin.id === selected?.id || startsWithinDays(pin, Number(desktopAhead), now);
  }
  if (period === 'today') {
    return occursToday(pin);
  }
  const limit = phoneWindowMs();
  if (limit == null || pin.id === selected?.id || !pin.starts_at) {
    return true;
  }
  const start = Date.parse(pin.starts_at);
  if (!Number.isFinite(start) || start <= now) {
    return true;
  }
  return start <= now + limit;
}

function shownPins() {
  const now = Date.now();
  return pins.filter((pin) => pinInWindow(pin, now));
}

function cityBySlug(slug) {
  const table = window.KOSTAA_CITY_SLUGS || {};
  return CITIES.find((city) => table[city.name] === slug) || null;
}

function withPeriod(params) {
  if (period === 'today') {
    params.set('period', 'today');
    return params;
  }
  if (desktopMap()) {
    if (desktopAhead !== 'all') {
      params.set('ahead', String(desktopAhead));
    }
    return params;
  }
  if (phoneAhead !== 'all') {
    params.set('ahead', phoneAhead);
  }
  return params;
}

function placeFilterTools() {
  const tools = document.getElementById('nearby-tools');
  if (!tools) {
    return;
  }
  if (desktopMap()) {
    document.getElementById('filter-mount').append(tools);
    return;
  }
  const status = document.getElementById('nearby-status');
  status.parentElement.insertBefore(tools, status);
}

function setPinsOpen(open) {
  placeFilterTools();
  nearbyEl.hidden = !open;
  const filters = document.getElementById('map-filters');
  const split = open && desktopMap();
  filters.hidden = !split;
  nearbyEl.classList.toggle('split', split);
}

window.matchMedia('(min-width: 801px)').addEventListener('change', () => {
  placeFilterTools();
  if (!nearbyEl.hidden) {
    setPinsOpen(true);
  } else {
    document.getElementById('map-filters').hidden = true;
    nearbyEl.classList.remove('split');
  }
  loadPins();
  loadVenues();
  const radius = document.getElementById('radius');
  if (radius && listCenter) {
    loadNearby(Number(radius.value));
  }
});

function paintPhoneAhead() {
  document.querySelectorAll('#phone-time button').forEach((button) => {
    const on = period !== 'today' && button.dataset.ahead === phoneAhead;
    button.classList.toggle('on', on);
    button.setAttribute('aria-pressed', on ? 'true' : 'false');
  });
}

// A lost connection arrives as an English browser message. People get the Bulgarian one.
function errorText(error, fallback) {
  if (error instanceof TypeError) {
    return 'Няма връзка. Провери интернета и опитай пак.';
  }
  return (error && error.message) || fallback;
}

async function readError(response) {
  try {
    const body = await response.json();
    const errors = body.errors || {};
    const first = Object.values(errors)[0];
    if (Array.isArray(first) && first[0]) {
      return first[0];
    }
    return body.message || 'Нещо се обърка.';
  } catch {
    return 'Нещо се обърка.';
  }
}

function currentRegion() {
  const center = map.getCenter();
  const zoom = map.getZoom();
  const canvas = map.getCanvas();
  const height = Math.max(canvas.clientHeight, 1);
  const width = Math.max(canvas.clientWidth, 1);
  const cos = Math.cos(center.lat * Math.PI / 180);
  const metersPerPixel = 156543.03392 * Math.max(cos, 0.01) / (2 ** zoom);
  const latitudeDelta = (height * metersPerPixel) / 111320;
  const longitudeDelta = (width * metersPerPixel) / (111320 * Math.max(Math.abs(cos), 0.2));
  return {
    latitude: center.lat,
    longitude: center.lng,
    latitudeDelta,
    longitudeDelta,
  };
}

function timeLeft(expiresAt, now = Date.now()) {
  const ms = new Date(expiresAt).getTime() - now;
  if (!Number.isFinite(ms) || ms <= 0) {
    return 'Изтече';
  }
  const minutes = Math.max(1, Math.ceil(ms / 60000));
  const days = Math.floor(minutes / 1440);
  const hours = Math.floor((minutes % 1440) / 60);
  const rest = minutes % 60;
  if (days === 0) {
    if (hours === 0) {
      return `още ${rest} мин`;
    }
    return rest === 0 ? `още ${hours} ч` : `още ${hours} ч ${rest} мин`;
  }
  const dayLabel = days === 1 ? '1 ден' : `${days} дни`;
  if (hours === 0 && rest === 0) {
    return `още ${dayLabel}`;
  }
  if (hours === 0) {
    return `още ${dayLabel} и ${rest} мин`;
  }
  const hourLabel = hours === 1 ? '1 час' : `${hours} часа`;
  return `още ${dayLabel} и ${hourLabel}`;
}

function sofiaParts(date) {
  return new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Europe/Sofia',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  }).formatToParts(date);
}

function sofiaPart(parts, type) {
  const value = parts.find((part) => part.type === type)?.value || '';
  return type === 'hour' && value === '24' ? '00' : value;
}

function clockInSofia(date) {
  const parts = sofiaParts(date);
  const hour = sofiaPart(parts, 'hour');
  const minute = sofiaPart(parts, 'minute');
  if (hour === '' || minute === '') {
    return '';
  }
  return `${hour}:${minute}`;
}

function sofiaDayKey(date) {
  const parts = sofiaParts(date);
  const year = sofiaPart(parts, 'year');
  const month = sofiaPart(parts, 'month');
  const day = sofiaPart(parts, 'day');
  if (year === '' || month === '' || day === '') {
    return '';
  }
  return `${year}-${month}-${day}`;
}

function relativeWhen(iso, now = Date.now()) {
  const date = new Date(iso);
  const ms = date.getTime() - now;
  if (!Number.isFinite(ms) || ms <= 0) {
    return '';
  }
  const startKey = sofiaDayKey(date);
  const nowKey = sofiaDayKey(new Date(now));
  if (startKey === '' || nowKey === '') {
    return '';
  }
  if (startKey === nowKey) {
    const minutes = Math.max(1, Math.round(ms / 60000));
    if (minutes < 60) {
      return `след ${minutes} мин`;
    }
    const hours = Math.max(1, Math.round(minutes / 60));
    return `след ${hours} ${hours === 1 ? 'час' : 'часа'}`;
  }
  const clock = clockInSofia(date);
  if (!clock) {
    return '';
  }
  const days = Math.round((Date.parse(`${startKey}T00:00:00Z`) - Date.parse(`${nowKey}T00:00:00Z`)) / 86400000);
  if (days <= 1) {
    return `утре в ${clock}`;
  }
  return `след ${days} дни в ${clock}`;
}

function upcomingSoon(pin, now = Date.now()) {
  if (!pin || pin.kind !== 'upcoming' || !pin.starts_at) {
    return false;
  }
  const ms = new Date(pin.starts_at).getTime() - now;
  return ms > 0 && ms < 24 * 60 * 60 * 1000;
}

function eventStarted(pin, now = Date.now()) {
  if (!pin || !pin.starts_at) {
    return false;
  }
  const start = new Date(pin.starts_at).getTime();
  return Number.isFinite(start) && start <= now;
}

function formatWhen(iso) {
  const date = new Date(iso);
  if (!Number.isFinite(date.getTime())) {
    return '';
  }
  return new Intl.DateTimeFormat('bg-BG', {
    timeZone: 'Europe/Sofia',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);
}

function panelWhen(pin) {
  return upcomingLabel(pin) || timeLeft(pin.expires_at);
}

function bubbleWhen(pin, now = Date.now()) {
  const upcoming = upcomingLabel(pin);
  if (upcoming) {
    return upcoming;
  }
  if (!eventStarted(pin, now)) {
    return '';
  }
  const left = timeLeft(pin.expires_at, now);
  return left === 'Изтече' ? '' : left;
}

function timeHot(pin, now = Date.now()) {
  return upcomingSoon(pin, now) || (eventStarted(pin, now) && bubbleWhen(pin, now) !== '');
}

function pinStackHeight(pin) {
  const text = 34 + (categoryLabel(pin.category) ? 14 : 0) + (bubbleWhen(pin) ? 14 : 0);

  return text + 28;
}

const STACK_SIDE_BY_SIDE = 4;
const STACK_SHIFT = 124;
const STACK_FETCH_PAD_PX = 360;

function tailFor(index, count) {
  if (count < 2) {
    return 'center';
  }
  return index % 2 === 0 ? 'right' : 'left';
}

function placeGroup(group) {
  if (group.length < STACK_SIDE_BY_SIDE) {
    let y = 0;
    return group.map((pin, index) => {
      const placed = { ...pin, stackX: 0, stackY: y, tail: tailFor(index, group.length) };
      y += pinStackHeight(pin);
      return placed;
    });
  }

  const placed = [];
  let y = 0;
  for (let index = 0; index < group.length; index += 2) {
    const left = group[index];
    const right = group[index + 1];
    const rowHeight = Math.max(pinStackHeight(left), right ? pinStackHeight(right) : 0);
    if (!right) {
      placed.push({ ...left, stackX: 0, stackY: y, tail: tailFor(index, group.length) });
    } else {
      placed.push({ ...left, stackX: -STACK_SHIFT, stackY: y, tail: tailFor(index, group.length) });
      placed.push({ ...right, stackX: STACK_SHIFT, stackY: y, tail: tailFor(index + 1, group.length) });
    }
    y += rowHeight;
  }

  return placed;
}

function upcomingLabel(pin) {
  if (!pin || pin.kind !== 'upcoming' || !pin.starts_at) {
    return '';
  }
  if (new Date(pin.starts_at).getTime() <= Date.now()) {
    return '';
  }
  return relativeWhen(pin.starts_at);
}

function durationText(minutes) {
  if (minutes === 5) {
    return '5 мин';
  }
  if (minutes === 60) {
    return '1 час';
  }
  if (minutes === 1440) {
    return '24 часа';
  }
  return '';
}

function timeAgo(createdAt, now = Date.now()) {
  const ms = now - new Date(createdAt).getTime();
  if (!Number.isFinite(ms) || ms < 45000) {
    return 'Току-що';
  }
  const minutes = Math.floor(ms / 60000);
  if (minutes < 60) {
    return minutes === 1 ? 'преди 1 мин' : `преди ${minutes} мин`;
  }
  const hours = Math.floor(minutes / 60);
  if (hours < 24) {
    return hours === 1 ? 'преди 1 час' : `преди ${hours} часа`;
  }
  const days = Math.floor(hours / 24);
  return days === 1 ? 'преди 1 ден' : `преди ${days} дни`;
}

function escapeHtml(value) {
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function safeUrl(url) {
  return typeof url === 'string' && /^https?:\/\//i.test(url) ? escapeHtml(url) : '';
}

function kmBetween(fromLat, fromLng, toLat, toLng) {
  const latDelta = (toLat - fromLat) * Math.PI / 180;
  const lngDelta = (toLng - fromLng) * Math.PI / 180;
  const from = fromLat * Math.PI / 180;
  const to = toLat * Math.PI / 180;
  const haversine = Math.sin(latDelta / 2) ** 2
    + Math.cos(from) * Math.cos(to) * Math.sin(lngDelta / 2) ** 2;
  return 2 * 6371 * Math.asin(Math.min(1, Math.sqrt(haversine)));
}

function formatDistance(kilometers) {
  if (kilometers < 1) {
    return `${Math.max(1, Math.round(kilometers * 1000))} м`;
  }
  if (kilometers < 10) {
    return `${Math.round(kilometers * 10) / 10} км`;
  }
  return `${Math.round(kilometers)} км`;
}

function boxForRadius(latitude, longitude, kilometers) {
  const latitudeDelta = (kilometers * 2) / 111.32;
  const cosine = Math.cos(latitude * Math.PI / 180);
  return {
    latitude,
    longitude,
    latitudeDelta,
    longitudeDelta: latitudeDelta / Math.max(0.2, Math.abs(cosine)),
  };
}

function sameSpot(a, b) {
  return Math.abs(a.latitude - b.latitude) < 0.00015
    && Math.abs(a.longitude - b.longitude) < 0.00015;
}

const BUBBLE_W = 240;
const OVERLAP_PAD = 8;

function screenPoint(pin, region) {
  const ready = map && typeof map.project === 'function' && (!map.isStyleLoaded || map.isStyleLoaded());
  if (ready) {
    const point = map.project([pin.longitude, pin.latitude]);
    if (point && Number.isFinite(point.x) && Number.isFinite(point.y)) {
      return point;
    }
  }
  const canvas = map && map.getCanvas ? map.getCanvas() : null;
  const width = canvas ? canvas.clientWidth : 800;
  const height = canvas ? canvas.clientHeight : 600;
  const lngDelta = region.longitudeDelta || region.latitudeDelta;
  return {
    x: ((pin.longitude - region.longitude) / lngDelta) * width,
    y: ((region.latitude - pin.latitude) / region.latitudeDelta) * height,
  };
}

function bubbleRect(pin, point) {
  const height = Math.max(pinStackHeight(pin), 64);
  return {
    left: point.x - BUBBLE_W / 2,
    right: point.x + BUBBLE_W / 2,
    top: point.y - height,
    bottom: point.y,
  };
}

function rectsOverlap(left, right) {
  return left.left - OVERLAP_PAD < right.right
    && left.right + OVERLAP_PAD > right.left
    && left.top - OVERLAP_PAD < right.bottom
    && left.bottom + OVERLAP_PAD > right.top;
}

function overlapGroups(entries) {
  const cell = 240;
  const buckets = new Map();
  entries.forEach((entry, index) => {
    const key = `${Math.floor(entry.rect.left / cell)}:${Math.floor(entry.rect.top / cell)}`;
    const list = buckets.get(key);
    if (list) {
      list.push(index);
    } else {
      buckets.set(key, [index]);
    }
  });

  const parent = entries.map((_, index) => index);
  const find = (index) => {
    let root = index;
    while (parent[root] !== root) {
      root = parent[root];
    }
    while (parent[index] !== root) {
      const next = parent[index];
      parent[index] = root;
      index = next;
    }
    return root;
  };
  const unite = (left, right) => {
    const a = find(left);
    const b = find(right);
    if (a !== b) {
      parent[b] = a;
    }
  };

  entries.forEach((entry, index) => {
    const cx = Math.floor(entry.rect.left / cell);
    const cy = Math.floor(entry.rect.top / cell);
    for (let x = cx - 1; x <= cx + 1; x += 1) {
      for (let y = cy - 1; y <= cy + 1; y += 1) {
        const list = buckets.get(`${x}:${y}`);
        if (!list) {
          continue;
        }
        list.forEach((other) => {
          if (other <= index) {
            return;
          }
          if (rectsOverlap(entry.rect, entries[other].rect)) {
            unite(index, other);
          }
        });
      }
    }
  });

  const groups = new Map();
  entries.forEach((entry, index) => {
    const root = find(index);
    const group = groups.get(root);
    if (group) {
      group.push(entry.pin);
    } else {
      groups.set(root, [entry.pin]);
    }
  });
  return [...groups.values()];
}

function groupPins(rows, region, openId) {
  if (!rows.length || !region || !region.latitudeDelta) {
    return { clusters: [], singles: [] };
  }
  if (openId === undefined) {
    openId = selected && selected.id ? selected.id : 0;
  }
  if (region.latitudeDelta <= REVEAL_DELTA) {
    const sorted = [...rows].sort((a, b) => a.id - b.id);
    const groups = [];
    sorted.forEach((pin) => {
      let group = groups.find((item) => sameSpot(item, pin));
      if (!group) {
        group = { latitude: pin.latitude, longitude: pin.longitude, pins: [] };
        groups.push(group);
      }
      group.pins.push(pin);
    });
    return { clusters: [], singles: groups.flatMap((group) => placeGroup(group.pins)) };
  }

  // Screen overlap depends on zoom, not on where the map was dragged.
  // Panning shifts every card by the same pixels, so the groups stay put.
  const groups = overlapGroups(rows.map((pin) => ({
    pin,
    rect: bubbleRect(pin, screenPoint(pin, region)),
  })));
  const clusters = [];
  const singles = [];
  groups.forEach((group) => {
    let members = group;
    if (openId) {
      const open = group.find((pin) => pin.id === openId);
      if (open && group.length > 1) {
        singles.push({ ...open, stackX: 0, stackY: 0, tail: 'center' });
        members = group.filter((pin) => pin.id !== openId);
      }
    }
    if (members.length === 0) {
      return;
    }
    if (members.length === 1) {
      singles.push({ ...members[0], stackX: 0, stackY: 0, tail: 'center' });
      return;
    }
    const lats = members.map((pin) => pin.latitude);
    const lngs = members.map((pin) => pin.longitude);
    clusters.push({
      id: members.map((pin) => pin.id).sort((a, b) => a - b).join('-'),
      count: members.length,
      latitude: lats.reduce((sum, value) => sum + value, 0) / members.length,
      longitude: lngs.reduce((sum, value) => sum + value, 0) / members.length,
      latitudeSpan: Math.max(...lats) - Math.min(...lats),
      longitudeSpan: Math.max(...lngs) - Math.min(...lngs),
      pins: members,
    });
  });
  return { clusters, singles };
}

function fanTitle(pin) {
  return String(pin.message || pin.name || '').trim() || '·';
}

function fanHtml(pins, arriving) {
  const rows = Array.isArray(pins) ? pins : [];
  const photos = rows.filter((pin) => safeUrl(pin.image_url));
  const plain = rows.filter((pin) => !safeUrl(pin.image_url));
  const chosen = [...photos, ...plain].slice(0, 3);
  const cards = chosen.map((pin) => {
    const url = safeUrl(pin.image_url);
    if (url) {
      return `<span class="card"><img src="${url}" alt=""></span>`;
    }
    const letter = escapeHtml(Array.from(fanTitle(pin))[0] || '·');
    return `<span class="card"><span class="blank">${letter}</span></span>`;
  }).join('');
  const names = chosen.slice(0, 2).map((pin) => `<span class="fan-name">${escapeHtml(fanTitle(pin))}</span>`).join('');
  const hidden = rows.length - chosen.length;
  const more = hidden > 0 ? `<small class="fan-more">покажи още ${hidden}</small>` : '';
  const count = Math.max(1, Math.min(chosen.length, 3));
  const arrive = arriving ? ' is-arriving' : '';
  return `<div class="fan-stack${arrive}"><div class="fan fan-${count}">${cards}</div><div class="fan-caption"><div class="fan-names">${names}</div>${more}</div></div>`;
}

function pinBubbleHtml(pin) {
  const kind = categoryLabel(pin.category);
  const when = bubbleWhen(pin);
  const image = safeUrl(pin.image_url)
    ? `<img src="${safeUrl(pin.image_url)}" alt="">`
    : '';
  const kindHtml = kind ? `<i class="kind">${escapeHtml(kind)}</i>` : '';
  const whenHtml = when ? `<i class="when${timeHot(pin) ? ' soon' : ''}">${escapeHtml(when)}</i>` : '';
  const tailClass = pin.tail === 'right' || pin.tail === 'left' ? ` tail-${pin.tail}` : '';
  const selectedClass = selected && selected.id === pin.id ? ' is-selected' : '';
  return `<div class="bubble-wrap"><div class="bubble-card${tailClass}${selectedClass}"><div class="bubble">${image}<div class="meta"><span>${escapeHtml(pin.message)}</span>${kindHtml || whenHtml ? `<small class="pair">${kindHtml}${whenHtml}</small>` : ''}</div></div><div class="tail"></div></div></div>`;
}

function rememberPinSpots(items) {
  const next = new Map();
  items.singles.forEach((pin) => {
    next.set(pin.id, [pin.longitude, pin.latitude]);
  });
  items.clusters.forEach((cluster) => {
    const spot = [cluster.longitude, cluster.latitude];
    cluster.pins.forEach((pin) => next.set(pin.id, spot));
  });
  return next;
}

function spotMoved(from, to) {
  return Math.abs(from[0] - to[0]) > 0.00002 || Math.abs(from[1] - to[1]) > 0.00002;
}

function spotNear(from, to) {
  const region = currentRegion();
  const limit = Math.max(region && region.latitudeDelta ? region.latitudeDelta : 0, region && region.longitudeDelta ? region.longitudeDelta : 0, 0.02);
  return Math.abs(from[0] - to[0]) < limit && Math.abs(from[1] - to[1]) < limit;
}

function runSlides(gen, jobs) {
  const start = performance.now();
  const step = (now) => {
    if (gen !== slideGen) {
      return;
    }
    const t = Math.min(1, (now - start) / SLIDE_MS);
    const eased = 1 - (1 - t) ** 3;
    jobs.forEach((job) => {
      const element = job.marker.getElement();
      if (!element || !element.isConnected) {
        return;
      }
      job.marker.setLngLat([
        job.from[0] + (job.to[0] - job.from[0]) * eased,
        job.from[1] + (job.to[1] - job.from[1]) * eased,
      ]);
    });
    if (t < 1) {
      requestAnimationFrame(step);
      return;
    }
    const fans = new Set();
    jobs.forEach((job) => {
      if (!job.ghost) {
        return;
      }
      job.marker.remove();
      markers = markers.filter((marker) => marker !== job.marker);
      if (job.fan) {
        fans.add(job.fan);
      }
    });
    fans.forEach((fan) => {
      const stack = fan.querySelector('.is-arriving');
      if (stack) {
        stack.classList.remove('is-arriving');
      }
      fan.style.pointerEvents = '';
    });
  };
  requestAnimationFrame(step);
}

function zoomRegion(region, cluster) {
  const span = Math.max(cluster.latitudeSpan || 0, cluster.longitudeSpan || 0);
  const latitudeDelta = Math.min(Math.max(span * 2.4, 0.004), REVEAL_DELTA - 0.001);
  const ratio = region && region.longitudeDelta && region.latitudeDelta
    ? region.longitudeDelta / region.latitudeDelta
    : 1;
  return {
    latitude: cluster.latitude,
    longitude: cluster.longitude,
    latitudeDelta,
    longitudeDelta: latitudeDelta * ratio,
  };
}

function zoomForDelta(latitude, latitudeDelta) {
  const height = Math.max(map.getCanvas().clientHeight, 1);
  const metersPerPixel = (latitudeDelta * 111320) / height;
  const cos = Math.cos(latitude * Math.PI / 180);
  const zoom = Math.log2((156543.03392 * Math.max(cos, 0.01)) / metersPerPixel);
  return Math.max(0, Math.min(18, zoom));
}

function frameMap(west, south, east, north, duration, padding) {
  placed = true;
  map.fitBounds([[west, south], [east, north]], {
    pitch: 0,
    bearing: map.getBearing(),
    maxZoom: 17,
    duration: duration ?? 700,
    padding: padding || 0,
  });
}

function showBounds(region) {
  placed = true;
  map.easeTo({
    center: [region.longitude, region.latitude],
    zoom: zoomForDelta(region.latitude, region.latitudeDelta),
    pitch: map.getPitch(),
    bearing: map.getBearing(),
    duration: 700,
  });
}

function markerElement(html, onClick) {
  const element = document.createElement('div');
  element.className = 'kostaa-icon';
  element.innerHTML = html;
  element.addEventListener('click', (event) => {
    event.stopPropagation();
    if (picking || placingId || relocating) {
      return;
    }
    onClick();
  });
  return element;
}

function fitBubblePhoto(element) {
  const image = element.querySelector('.bubble img');
  const meta = element.querySelector('.bubble .meta');
  if (!image || !meta) {
    return;
  }
  const apply = () => {
    const height = meta.offsetHeight;
    if (height > 0) {
      image.style.width = `${height}px`;
      image.style.height = `${height}px`;
    }
  };
  apply();
  if (document.fonts && document.fonts.status !== 'loaded') {
    document.fonts.ready.then(apply).catch(() => {});
  }
}

let pinSparkFrame = 0;
let pinSparkTime = 0;
let pinSparkStamp = 0;

function stopPinSpark() {
  if (pinSparkFrame) {
    cancelAnimationFrame(pinSparkFrame);
    pinSparkFrame = 0;
  }
  pinSparkStamp = 0;
}

function pinSparkPerimeter(width, height, radius) {
  const curve = Math.min(radius, width / 2, height / 2);
  const straightX = Math.max(0, width - curve * 2);
  const straightY = Math.max(0, height - curve * 2);
  const corner = (Math.PI * curve) / 2;
  return {
    curve,
    straightX,
    straightY,
    corner,
    length: straightX * 2 + straightY * 2 + corner * 4,
  };
}

function pinSparkPoint(spec, distance, originX, originY, width, height) {
  const { curve, straightX, straightY, corner, length } = spec;
  let rest = distance % length;
  if (rest < 0) {
    rest += length;
  }
  const right = originX + width;
  const bottom = originY + height;
  if (rest <= straightX) {
    return { x: originX + curve + rest, y: originY, nx: 0, ny: -1 };
  }
  rest -= straightX;
  if (rest <= corner) {
    const angle = -Math.PI / 2 + (curve ? rest / curve : 0);
    return {
      x: right - curve + Math.cos(angle) * curve,
      y: originY + curve + Math.sin(angle) * curve,
      nx: Math.cos(angle),
      ny: Math.sin(angle),
    };
  }
  rest -= corner;
  if (rest <= straightY) {
    return { x: right, y: originY + curve + rest, nx: 1, ny: 0 };
  }
  rest -= straightY;
  if (rest <= corner) {
    const angle = curve ? rest / curve : 0;
    return {
      x: right - curve + Math.cos(angle) * curve,
      y: bottom - curve + Math.sin(angle) * curve,
      nx: Math.cos(angle),
      ny: Math.sin(angle),
    };
  }
  rest -= corner;
  if (rest <= straightX) {
    return { x: right - curve - rest, y: bottom, nx: 0, ny: 1 };
  }
  rest -= straightX;
  if (rest <= corner) {
    const angle = Math.PI / 2 + (curve ? rest / curve : 0);
    return {
      x: originX + curve + Math.cos(angle) * curve,
      y: bottom - curve + Math.sin(angle) * curve,
      nx: Math.cos(angle),
      ny: Math.sin(angle),
    };
  }
  rest -= corner;
  if (rest <= straightY) {
    return { x: originX, y: bottom - curve - rest, nx: -1, ny: 0 };
  }
  rest -= straightY;
  const angle = Math.PI + (curve ? rest / curve : 0);
  return {
    x: originX + curve + Math.cos(angle) * curve,
    y: originY + curve + Math.sin(angle) * curve,
    nx: Math.cos(angle),
    ny: Math.sin(angle),
  };
}

function pinSparkWave(distance, time) {
  const along = distance * 0.28;
  return Math.sin(along * 2.2 + time * 3.2) * 0.5
    + Math.sin(along * 5.4 - time * 4.6) * 0.32
    + Math.sin(along * 11 + time * 6.4) * 0.18;
}

function pinSparkHeat(distance, time) {
  const spot = Math.sin(distance * 0.23 + 1.4) * Math.sin(distance * 0.41 + 2.8);
  const pulse = 0.5 + 0.5 * Math.sin(time * 6 + Math.round(distance / 28) * 2.3);
  return Math.max(0, spot) * pulse;
}

function paintPinSpark(canvas, time) {
  const pad = 14;
  const bubble = canvas.parentElement;
  if (!bubble) {
    return;
  }
  const width = bubble.clientWidth;
  const height = bubble.clientHeight;
  if (width < 2 || height < 2) {
    return;
  }
  const ratio = Math.min(window.devicePixelRatio || 1, 2);
  const pixelWidth = Math.round((width + pad * 2) * ratio);
  const pixelHeight = Math.round((height + pad * 2) * ratio);
  if (canvas.width !== pixelWidth || canvas.height !== pixelHeight) {
    canvas.width = pixelWidth;
    canvas.height = pixelHeight;
    canvas.style.width = `${width + pad * 2}px`;
    canvas.style.height = `${height + pad * 2}px`;
    canvas.style.left = `${-pad}px`;
    canvas.style.top = `${-pad}px`;
  }
  const context = canvas.getContext('2d');
  context.setTransform(ratio, 0, 0, ratio, 0, 0);
  context.clearRect(0, 0, width + pad * 2, height + pad * 2);
  const spec = pinSparkPerimeter(width, height, 14);
  const steps = Math.max(72, Math.round(spec.length / 2.2));
  const place = (distance, amount) => {
    const point = pinSparkPoint(spec, distance, pad, pad, width, height);
    const offset = pinSparkWave(distance, time) * amount;
    return {
      x: point.x + point.nx * offset,
      y: point.y + point.ny * offset,
    };
  };
  const trace = (amount, lineWidth, color, blur, hotOnly) => {
    context.save();
    context.lineCap = 'round';
    context.lineJoin = 'round';
    context.lineWidth = lineWidth;
    context.strokeStyle = color;
    context.shadowColor = color;
    context.shadowBlur = blur;
    context.beginPath();
    let drawing = false;
    for (let index = 0; index <= steps; index += 1) {
      const distance = (index / steps) * spec.length;
      if (hotOnly && pinSparkHeat(distance, time) < 0.22) {
        drawing = false;
        continue;
      }
      const point = place(distance, amount);
      if (!drawing) {
        context.moveTo(point.x, point.y);
        drawing = true;
      } else {
        context.lineTo(point.x, point.y);
      }
    }
    if (!hotOnly) {
      context.closePath();
    }
    context.stroke();
    context.restore();
  };
  trace(1.05, 2.3, 'rgba(255, 106, 24, 0.95)', 6, false);
  trace(1.35, 1.5, 'rgba(255, 186, 96, 0.95)', 3, true);
}

function startPinSpark(bubble) {
  stopPinSpark();
  if (!bubble || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    return;
  }
  const canvas = document.createElement('canvas');
  canvas.className = 'pin-spark';
  canvas.setAttribute('aria-hidden', 'true');
  bubble.appendChild(canvas);
  const tick = (now) => {
    if (!canvas.isConnected) {
      pinSparkFrame = 0;
      return;
    }
    if (document.hidden) {
      pinSparkStamp = now;
      pinSparkFrame = requestAnimationFrame(tick);
      return;
    }
    const elapsed = pinSparkStamp ? Math.min(0.05, (now - pinSparkStamp) / 1000) : 0.016;
    pinSparkStamp = now;
    pinSparkTime += elapsed;
    paintPinSpark(canvas, pinSparkTime);
    pinSparkFrame = requestAnimationFrame(tick);
  };
  pinSparkFrame = requestAnimationFrame(tick);
}

function drawMarkers() {
  stopPinSpark();
  slideGen += 1;
  const gen = slideGen;
  markers.forEach((marker) => marker.remove());
  markers = [];
  const previous = pinSpot;
  const items = groupPins(shownPins(), currentRegion());
  const canSlide = previous.size > 0 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const jobs = [];

  items.clusters.forEach((cluster) => {
    const center = [cluster.longitude, cluster.latitude];
    const incoming = canSlide && cluster.pins.some((pin) => {
      const from = previous.get(pin.id);
      return from && spotMoved(from, center) && spotNear(from, center);
    });
    const element = markerElement(
      fanHtml(cluster.pins, incoming),
      () => showBounds(zoomRegion(currentRegion(), cluster)),
    );
    if (incoming) {
      element.style.pointerEvents = 'none';
    }
    const marker = new maplibregl.Marker({ element, anchor: 'center' })
      .setLngLat(center)
      .addTo(map);
    marker.getElement().style.zIndex = '700';
    markers.push(marker);
    if (!incoming) {
      return;
    }
    cluster.pins.forEach((pin) => {
      const from = previous.get(pin.id);
      if (!from || !spotMoved(from, center) || !spotNear(from, center)) {
        return;
      }
      const ghost = markerElement(pinBubbleHtml(pin), () => {});
      ghost.style.pointerEvents = 'none';
      const ghostMarker = new maplibregl.Marker({ element: ghost, anchor: 'bottom' })
        .setLngLat(from)
        .addTo(map);
      ghostMarker.getElement().style.zIndex = '900';
      fitBubblePhoto(ghost);
      markers.push(ghostMarker);
      jobs.push({ marker: ghostMarker, from, to: center, ghost: true, fan: element });
    });
  });

  items.singles.forEach((pin) => {
    const to = [pin.longitude, pin.latitude];
    const from = previous.get(pin.id);
    const slide = canSlide && from && spotMoved(from, to) && spotNear(from, to);
    const element = markerElement(
      pinBubbleHtml(pin),
      () => {
        const region = currentRegion();
        const close = region && region.latitudeDelta <= REVEAL_DELTA;
        if (!close || items.singles.length < 2) {
          focusPin(pin, { padPanel: true });
        }
        openPin(pin);
      },
    );
    const marker = new maplibregl.Marker({
      element,
      anchor: 'bottom',
      offset: [pin.stackX || 0, -(pin.stackY || 0)],
    })
      .setLngLat(slide ? from : to)
      .addTo(map);
    fitBubblePhoto(element);
    const sparked = selected && selected.id === pin.id;
    marker.getElement().style.zIndex = String((sparked ? 4000 : 0) + 1000 + (pin.stackY || 0) + (pin.stackX > 0 ? 1 : 0));
    if (sparked) {
      startPinSpark(element.querySelector('.bubble'));
    }
    markers.push(marker);
    if (slide) {
      jobs.push({ marker, from, to, ghost: false });
    }
  });
  pinSpot = rememberPinSpots(items);
  if (jobs.length) {
    runSlides(gen, jobs);
  }
  drawEdges();
  syncTour();
}

function spreadEdges(chips) {
  const sorted = [...chips].sort((a, b) => a.angle - b.angle);
  for (let pass = 0; pass < 4; pass += 1) {
    for (let index = 1; index < sorted.length; index += 1) {
      const prev = sorted[index - 1];
      const item = sorted[index];
      const dx = item.left - prev.left;
      const dy = item.top - prev.top;
      const dist = Math.hypot(dx, dy);
      if (dist >= 46 || dist === 0) {
        continue;
      }
      const push = (46 - dist) / 2;
      const nx = dx / dist;
      const ny = dy / dist;
      prev.left -= nx * push;
      prev.top -= ny * push;
      item.left += nx * push;
      item.top += ny * push;
    }
  }
  return sorted;
}

function drawEdges() {
  const root = document.getElementById('edges');
  if (!root) {
    return;
  }
  root.replaceChildren();
  const region = currentRegion();
  if (!placed || !region || region.latitudeDelta <= REVEAL_DELTA || region.latitudeDelta > 0.16) {
    return;
  }
  const canvas = map.getCanvas();
  const width = canvas.clientWidth;
  const height = canvas.clientHeight;
  if (width < 20 || height < 20) {
    return;
  }
  const pad = desktopMap()
    ? { top: 72, right: 72, bottom: 110, left: 72 }
    : { top: 64, right: 36, bottom: 190, left: 36 };
  const chips = [];
  groupPins(pins, region).clusters.forEach((cluster) => {
    const point = map.project([cluster.longitude, cluster.latitude]);
    if (!point || !Number.isFinite(point.x) || !Number.isFinite(point.y)) {
      return;
    }
    const inside = point.x >= pad.left && point.x <= width - pad.right
      && point.y >= pad.top && point.y <= height - pad.bottom;
    if (inside) {
      return;
    }
    const dx = point.x - width / 2;
    const dy = point.y - height / 2;
    if (Math.abs(dx) > width * 1.45 || Math.abs(dy) > height * 1.45) {
      return;
    }
    const cx = width / 2;
    const cy = height / 2;
    const scaleX = dx === 0 ? Infinity : ((dx > 0 ? width - pad.right : pad.left) - cx) / dx;
    const scaleY = dy === 0 ? Infinity : ((dy > 0 ? height - pad.bottom : pad.top) - cy) / dy;
    const scale = Math.min(scaleX, scaleY);
    if (!Number.isFinite(scale) || scale <= 0 || scale >= 1) {
      return;
    }
    chips.push({
      cluster,
      left: cx + dx * scale,
      top: cy + dy * scale,
      angle: Math.atan2(dy, dx),
    });
  });
  spreadEdges(chips).forEach((chip) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'edge-chip';
    button.style.left = `${chip.left}px`;
    button.style.top = `${chip.top}px`;
    const arrow = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    arrow.setAttribute('viewBox', '0 0 18 14');
    arrow.setAttribute('aria-hidden', 'true');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', 'M1 7h10M7 2l7 5-7 5');
    path.setAttribute('fill', 'none');
    path.setAttribute('stroke', 'currentColor');
    path.setAttribute('stroke-width', '2');
    path.setAttribute('stroke-linecap', 'round');
    path.setAttribute('stroke-linejoin', 'round');
    arrow.append(path);
    arrow.style.transform = `rotate(${chip.angle}rad)`;
    const label = document.createElement('span');
    label.textContent = `(${chip.cluster.count})`;
    if (Math.cos(chip.angle) > 0.35) {
      button.append(label, arrow);
    } else {
      button.append(arrow, label);
    }
    button.addEventListener('click', () => {
      showBounds(zoomRegion(currentRegion(), chip.cluster));
    });
    root.append(button);
  });
}

map.on('move', () => {
  if (placed) {
    drawEdges();
  }
});

function covers(pin, box) {
  return pin.latitude <= box.north
    && pin.latitude >= box.south
    && pin.longitude <= box.east
    && pin.longitude >= box.west;
}

function mergePins(existing, incoming, box, now) {
  const ids = new Set(incoming.map((pin) => pin.id));
  const byId = new Map();

  existing.forEach((pin) => {
    if (pin.latitude == null || pin.longitude == null) {
      return;
    }
    if (new Date(pin.expires_at).getTime() <= now) {
      return;
    }
    if (covers(pin, box) && !ids.has(pin.id)) {
      return;
    }
    byId.set(pin.id, pin);
  });

  incoming.forEach((pin) => {
    byId.set(pin.id, { ...byId.get(pin.id), ...pin });
  });

  return [...byId.values()];
}

// A map dragged past the date line reports numbers the server refuses.
function onEarth(box) {
  const clamp = (value, limit) => Math.max(-limit, Math.min(limit, value));
  return {
    north: clamp(box.north, 90),
    south: clamp(box.south, 90),
    east: clamp(box.east, 180),
    west: clamp(box.west, 180),
  };
}

async function loadPins() {
  if (!placed) {
    return;
  }
  const id = ++requestId;
  const bounds = map.getBounds();
  const region = currentRegion();
  let north = bounds.getNorth();
  let south = bounds.getSouth();
  let east = bounds.getEast();
  let west = bounds.getWest();
  if (region.latitudeDelta <= REVEAL_DELTA) {
    const height = map.getCanvas().clientHeight || 800;
    north += (north - south) * (STACK_FETCH_PAD_PX / height);
  } else if (region.latitudeDelta <= 0.16) {
    const latPad = Math.min((north - south) * 0.8, 0.045);
    const lngPad = Math.min((east - west) * 0.8, 0.045);
    north += latPad;
    south -= latPad;
    east += lngPad;
    west -= lngPad;
  }
  const box = onEarth({ north, south, east, west });
  const params = withPeriod(new URLSearchParams({
    north: String(box.north),
    south: String(box.south),
    east: String(box.east),
    west: String(box.west),
  }));

  try {
    const response = await fetch(`/api/pins?${params}`, { headers: headers() });
    if (!response.ok) {
      throw new Error(await readError(response));
    }
    const body = await response.json();
    if (id !== requestId) {
      return;
    }
    const now = Date.now();
    const incoming = (body.pins || []).filter((pin) => (
      pin.latitude != null
      && pin.longitude != null
      && pin.kind !== 'unassigned'
      && new Date(pin.expires_at).getTime() > now
    ));
    pins = mergePins(pins, incoming, box, now);
    if (
      selected
      && new Date(selected.expires_at).getTime() > now
      && covers(selected, box)
      && !pins.some((pin) => pin.id === selected.id)
    ) {
      pins.push(selected);
    }
    banner.hidden = true;
    const view = {
      north: bounds.getNorth(),
      south: bounds.getSouth(),
      east: bounds.getEast(),
      west: bounds.getWest(),
    };
    empty.hidden = viewHasPlaces(view);
    if (selected) {
      const fresh = pins.find((pin) => pin.id === selected.id);
      if (fresh) {
        selected = { ...selected, ...fresh };
        renderPanel();
      } else if (covers(selected, box)) {
        closePanel();
      }
    }
    drawMarkers();
    scheduleTour();
  } catch {
    if (id === requestId) {
      banner.hidden = false;
      empty.hidden = true;
    }
  }
}

function scheduleLoad() {
  clearTimeout(loadTimer);
  loadTimer = setTimeout(() => {
    loadPins();
    loadVenues();
  }, 400);
}

function viewHasPlaces(view) {
  if (shownPins().some((pin) => covers(pin, view))) {
    return true;
  }
  return clubsOn && venues.some((venue) => covers(venue, view));
}

function paintClubsToggle() {
  document.querySelectorAll('#clubs-toggle, #clubs-toggle-phone').forEach((button) => {
    button.classList.toggle('on', clubsOn);
    button.setAttribute('aria-pressed', clubsOn ? 'true' : 'false');
  });
}

function syncSheetScrim() {
  const scrim = document.getElementById('sheet-scrim');
  if (!scrim) {
    return;
  }
  const venuePanel = document.getElementById('venue-panel');
  scrim.hidden = panel.hidden && (!venuePanel || venuePanel.hidden);
}

function setClubs(on) {
  clubsOn = on;
  try {
    localStorage.setItem('kostaa-clubs', on ? '1' : '0');
  } catch {
    // The choice lasts as long as this page.
  }
  paintClubsToggle();
  if (!on) {
    venues = [];
    closeVenue();
    drawVenueMarkers();
    if (banner.hidden && placed) {
      const bounds = map.getBounds();
      empty.hidden = viewHasPlaces({
        north: bounds.getNorth(),
        south: bounds.getSouth(),
        east: bounds.getEast(),
        west: bounds.getWest(),
      });
    }
    return;
  }
  loadVenues();
}

function drawVenueMarkers() {
  venueMarkers.forEach((marker) => marker.remove());
  venueMarkers = [];
  if (!clubsOn) {
    return;
  }
  const items = groupPins(venues, currentRegion(), selectedVenue ? selectedVenue.id : 0);
  items.clusters.forEach((cluster) => {
    const width = Math.max(46, 16 + String(cluster.count).length * 12);
    const element = markerElement(
      `<div class="count club" style="width:${width}px">(${cluster.count})</div>`,
      () => showBounds(zoomRegion(currentRegion(), cluster)),
    );
    const marker = new maplibregl.Marker({ element, anchor: 'center' })
      .setLngLat([cluster.longitude, cluster.latitude])
      .addTo(map);
    marker.getElement().style.zIndex = '500';
    venueMarkers.push(marker);
  });
  items.singles.forEach((venue) => {
    const kind = venue.category ? `<i class="kind">${escapeHtml(venue.category)}</i>` : '';
    const openClass = venue.open && String(venue.open).startsWith('Отворено') ? 'open' : 'later';
    const when = venue.open ? `<i class="when ${openClass}">${escapeHtml(venue.open)}</i>` : '';
    const image = photoUrl(venue.photo) ? `<img src="${escapeHtml(venue.photo)}" alt="">` : '';
    const selectedClass = selectedVenue && selectedVenue.id === venue.id ? ' is-selected' : '';
    const element = markerElement(
      `<div class="bubble-wrap"><div class="bubble-card club-card${selectedClass}"><div class="bubble club-bubble">${image}<div class="meta"><span>${escapeHtml(venue.name)}</span>${when || kind ? `<small class="pair">${when}${kind}</small>` : ''}</div></div><div class="tail"></div></div></div>`,
      () => openVenue(venue),
    );
    const marker = new maplibregl.Marker({ element, anchor: 'bottom' })
      .setLngLat([venue.longitude, venue.latitude])
      .addTo(map);
    fitBubblePhoto(element);
    const sparked = selectedVenue && selectedVenue.id === venue.id;
    marker.getElement().style.zIndex = String(sparked ? 2500 : 500);
    venueMarkers.push(marker);
  });
}

async function loadVenues() {
  if (!placed || !clubsOn) {
    return;
  }
  const id = ++venueRequest;
  const bounds = map.getBounds();
  const asked = onEarth({
    north: bounds.getNorth(),
    south: bounds.getSouth(),
    east: bounds.getEast(),
    west: bounds.getWest(),
  });
  const params = new URLSearchParams(Object.entries(asked).map(([key, value]) => [key, String(value)]));
  try {
    const response = await fetch(`/api/venues?${params}`, { headers: headers() });
    if (!response.ok) {
      return;
    }
    const body = await response.json();
    if (id !== venueRequest || !clubsOn) {
      return;
    }
    venues = (body.venues || []).filter((venue) => (
      Number.isFinite(Number(venue.latitude)) && Number.isFinite(Number(venue.longitude))
    )).map((venue) => ({
      ...venue,
      latitude: Number(venue.latitude),
      longitude: Number(venue.longitude),
    }));
    const box = {
      north: bounds.getNorth(),
      south: bounds.getSouth(),
      east: bounds.getEast(),
      west: bounds.getWest(),
    };
    if (selectedVenue && !venues.some((venue) => venue.id === selectedVenue.id) && covers(selectedVenue, box)) {
      closeVenue();
    }
    drawVenueMarkers();
    const view = box;
    if (banner.hidden) {
      empty.hidden = viewHasPlaces(view);
    }
  } catch {
    // Keep the clubs already on the map.
  }
}

let venuePhotos = [];
let venuePhotoIndex = 0;
let venuePhotoFor = 0;

function photoUrl(url) {
  return typeof url === 'string' && /^https:\/\//i.test(url) ? url : '';
}

function showVenuePhoto(index) {
  if (!venuePhotos.length) {
    return;
  }
  venuePhotoIndex = (index + venuePhotos.length) % venuePhotos.length;
  const current = venuePhotos[venuePhotoIndex];
  document.getElementById('venue-photo').src = current;
  const light = document.getElementById('venue-lightbox-photo');
  if (!document.getElementById('venue-lightbox').hidden) {
    light.src = current;
  }
  document.getElementById('venue-lightbox-count').textContent = `${venuePhotoIndex + 1} / ${venuePhotos.length}`;
  document.querySelectorAll('#venue-thumbs button').forEach((button, thumb) => {
    button.classList.toggle('on', thumb === venuePhotoIndex);
  });
  const many = venuePhotos.length > 1;
  document.getElementById('venue-prev').hidden = !many;
  document.getElementById('venue-next').hidden = !many;
  document.getElementById('venue-lightbox-prev').hidden = !many;
  document.getElementById('venue-lightbox-next').hidden = !many;
}

function openVenueLightbox(index) {
  showVenuePhoto(index);
  document.getElementById('venue-lightbox-photo').src = venuePhotos[venuePhotoIndex];
  document.getElementById('venue-lightbox').hidden = false;
}

function closeVenueLightbox() {
  document.getElementById('venue-lightbox').hidden = true;
}

function renderVenue(venue) {
  document.getElementById('venue-name').textContent = venue.name || '';
  const category = document.getElementById('venue-category');
  category.textContent = venue.category || '';
  category.hidden = !venue.category;
  const open = document.getElementById('venue-open');
  open.textContent = venue.open || '';
  open.hidden = !venue.open;
  open.classList.toggle('open', Boolean(venue.open && String(venue.open).startsWith('Отворено')));
  open.classList.toggle('later', Boolean(venue.open) && !String(venue.open).startsWith('Отворено'));
  const photos = [];
  (Array.isArray(venue.photos) ? venue.photos : []).forEach((url) => {
    if (photoUrl(url)) {
      photos.push(url);
    }
  });
  if (!photos.length && photoUrl(venue.photo)) {
    photos.push(venue.photo);
  }
  if (venue.id !== venuePhotoFor) {
    venuePhotoIndex = 0;
    venuePhotoFor = venue.id;
  }
  venuePhotos = photos;
  const block = document.getElementById('venue-photos');
  block.hidden = photos.length === 0;
  const thumbs = document.getElementById('venue-thumbs');
  thumbs.replaceChildren();
  photos.forEach((url, index) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.addEventListener('click', () => openVenueLightbox(index));
    const image = document.createElement('img');
    image.src = url;
    image.alt = '';
    button.append(image);
    thumbs.append(button);
  });
  if (photos.length) {
    showVenuePhoto(venuePhotoIndex);
  }
  const story = document.getElementById('venue-description');
  story.hidden = !venue.description;
  story.textContent = venue.description || '';
}

async function openVenue(venue) {
  closeRelocate();
  if (!panel.hidden) {
    closePanel();
  }
  selectedVenue = venue;
  setPinsOpen(false);
  const copyStatus = document.getElementById('venue-copy-status');
  if (copyStatus) {
    copyStatus.hidden = true;
  }
  const venuePanel = document.getElementById('venue-panel');
  venuePanel.hidden = false;
  syncSheetScrim();
  const scroller = venuePanel.querySelector('.pin-scroll');
  if (scroller) {
    scroller.scrollTop = 0;
  }
  renderVenue(venue);
  drawVenueMarkers();
  try {
    const response = await fetch(`/api/venues/${venue.id}`, { headers: headers() });
    if (!response.ok) {
      return;
    }
    const body = await response.json();
    if (!selectedVenue || selectedVenue.id !== venue.id || !body.venue) {
      return;
    }
    selectedVenue = { ...selectedVenue, ...body.venue };
    renderVenue(selectedVenue);
  } catch {
    // The name and category from the map pin stay on screen.
  }
}

function closeVenue() {
  if (relocateMode === 'venue') {
    closeRelocate();
  }
  selectedVenue = null;
  closeVenueLightbox();
  const venuePanel = document.getElementById('venue-panel');
  if (venuePanel) {
    venuePanel.hidden = true;
  }
  syncSheetScrim();
  if (map.isStyleLoaded()) {
    drawVenueMarkers();
  }
}

document.querySelectorAll('#clubs-toggle, #clubs-toggle-phone').forEach((button) => {
  button.addEventListener('click', () => setClubs(!clubsOn));
});
paintClubsToggle();
document.getElementById('venue-close').addEventListener('click', closeVenue);

function venueUrl(venue) {
  const url = new URL('/map', window.location.origin);
  url.searchParams.set('venue', String(venue.id));
  return url.toString();
}

async function copyVenueLink(venue) {
  const copied = await copyText(venueUrl(venue));
  const status = document.getElementById('venue-copy-status');
  status.hidden = false;
  status.textContent = copied ? 'Връзката е копирана.' : venueUrl(venue);
}

async function shareVenue(venue) {
  const url = venueUrl(venue);
  if (navigator.share) {
    try {
      await navigator.share({ title: venue.name, text: venue.name, url });
      return;
    } catch (error) {
      if (error && error.name === 'AbortError') {
        return;
      }
    }
  }
  await copyVenueLink(venue);
}

document.getElementById('venue-copy').addEventListener('click', () => {
  if (selectedVenue) {
    copyVenueLink(selectedVenue);
  }
});
document.getElementById('venue-share').addEventListener('click', () => {
  if (selectedVenue) {
    shareVenue(selectedVenue);
  }
});
document.getElementById('venue-prev').addEventListener('click', () => showVenuePhoto(venuePhotoIndex - 1));
document.getElementById('venue-next').addEventListener('click', () => showVenuePhoto(venuePhotoIndex + 1));
document.getElementById('venue-main').addEventListener('click', () => {
  if (venuePhotos.length) {
    openVenueLightbox(venuePhotoIndex);
  }
});
document.getElementById('venue-lightbox-prev').addEventListener('click', () => showVenuePhoto(venuePhotoIndex - 1));
document.getElementById('venue-lightbox-next').addEventListener('click', () => showVenuePhoto(venuePhotoIndex + 1));
document.getElementById('venue-lightbox-close').addEventListener('click', closeVenueLightbox);
document.getElementById('venue-lightbox-x').addEventListener('click', closeVenueLightbox);
document.addEventListener('keydown', (event) => {
  const lightbox = document.getElementById('venue-lightbox');
  if (!lightbox || lightbox.hidden) {
    return;
  }
  if (event.key === 'Escape') {
    closeVenueLightbox();
  } else if (event.key === 'ArrowLeft') {
    showVenuePhoto(venuePhotoIndex - 1);
  } else if (event.key === 'ArrowRight') {
    showVenuePhoto(venuePhotoIndex + 1);
  }
});

function renderPanel() {
  if (!selected) {
    return;
  }
  document.getElementById('panel-message').textContent = selected.message;
  const category = document.getElementById('panel-category');
  const label = categoryLabel(selected.category);
  category.hidden = !label;
  category.textContent = label;
  const when = document.getElementById('panel-time');
  const whenText = panelWhen(selected);
  when.hidden = !whenText;
  when.textContent = whenText;
  when.classList.toggle('soon', timeHot(selected));
  const photo = document.getElementById('panel-photo');
  photo.hidden = !safeUrl(selected.image_url);
  photo.src = photo.hidden ? '' : selected.image_url;
  const story = document.getElementById('panel-description');
  story.hidden = !selected.description;
  story.textContent = selected.description || '';

  const replyBox = document.getElementById('panel-replies');
  replyBox.replaceChildren();
  const error = document.getElementById('panel-reply-error');
  error.hidden = !replyError;
  error.textContent = replyError;

  replies.forEach((reply) => {
    const block = document.createElement('div');
    block.className = reply.mine ? 'reply mine' : 'reply';
    const message = document.createElement('p');
    message.textContent = reply.message;
    const when = document.createElement('time');
    when.textContent = timeAgo(reply.created_at);
    block.append(message, when);
    if (reply.mine || reply.author_only) {
      const only = document.createElement('span');
      only.className = 'only';
      only.textContent = reply.mine
        ? (reply.author_only ? 'Ти · само за автора' : 'Ти')
        : 'Само за теб';
      block.append(only);
    }
    replyBox.append(block);
  });

  const imported = Boolean(selected.imported);
  const ban = document.getElementById('ban-device');
  if (ban) {
    ban.hidden = imported;
  }
  document.getElementById('panel-sent').hidden = imported || selected.mine || !selected.replied;
  document.getElementById('reply-form').hidden = imported || selected.mine || selected.replied;
  document.getElementById('report').hidden = selected.mine || selected.reported;
  document.getElementById('reported').hidden = selected.mine || !selected.reported;
  if (reportTarget && reportTarget.id === selected.id && (selected.mine || selected.reported)) {
    closeReport();
  }
  document.getElementById('remove').hidden = !selected.mine || imported;
}

function stopRelocatePick() {
  relocating = false;
  const button = document.getElementById('relocate-pick');
  if (button) {
    button.textContent = 'Избери на картата';
  }
  if (!picking && !placingId) {
    map.getCanvas().style.cursor = '';
  }
}

function closeRelocate() {
  stopRelocatePick();
  const box = document.getElementById('relocate');
  if (box) {
    box.hidden = true;
  }
}

function replaceMapUrl(mutate) {
  const url = new URL(window.location.href);
  mutate(url.searchParams);
  const next = `${url.pathname}${url.search}${url.hash}`;
  if (next !== `${window.location.pathname}${window.location.search}${window.location.hash}`) {
    history.replaceState(null, '', url);
  }
}

function showPinInUrl(pin) {
  replaceMapUrl((params) => {
    params.set('pin', String(pin.id));
    params.delete('venue');
  });
}

function clearPinFromUrl() {
  replaceMapUrl((params) => {
    params.delete('pin');
  });
}

async function openPin(pin) {
  closeVenue();
  closeRelocate();
  selected = pin;
  showPinInUrl(pin);
  replies = [];
  replyError = '';
  replyText.value = '';
  document.getElementById('reply-private').checked = false;
  document.getElementById('reply-count').textContent = '0/200';
  document.getElementById('reply-form-error').hidden = true;
  document.getElementById('copy-status').hidden = true;
  setPinsOpen(false);
  panel.hidden = false;
  syncSheetScrim();
  const scroller = panel.querySelector('.pin-scroll');
  if (scroller) {
    scroller.scrollTop = 0;
  }
  renderPanel();
  if (map.isStyleLoaded()) {
    drawMarkers();
  }

  if (pin.imported) {
    return;
  }

  try {
    const response = await fetch(`/api/pins/${pin.id}/replies`, { headers: headers() });
    if (!response.ok) {
      throw new Error(await readError(response));
    }
    const body = await response.json();
    if (!selected || selected.id !== pin.id) {
      return;
    }
    replies = body.replies || [];
    renderPanel();
  } catch {
    if (selected && selected.id === pin.id) {
      replyError = 'Отговорите не се заредиха.';
      renderPanel();
    }
  }
}

function closePanel() {
  closeRelocate();
  const wasOpen = !panel.hidden;
  selected = null;
  clearPinFromUrl();
  replies = [];
  panel.hidden = true;
  syncSheetScrim();
  if (map.isStyleLoaded()) {
    drawMarkers();
  }
  if (wasOpen) {
    if (viewBeforePin) {
      restoreView();
    } else {
      map.setPadding({ top: 0, right: 0, bottom: 0, left: 0 });
    }
  }
}

// Closes the open pin and keeps the map where it is.
function leavePin() {
  forgetView();
  closePanel();
}

function dropPinFromMap(id) {
  pins = pins.filter((pin) => pin.id !== id);
  empty.hidden = pins.length !== 0 || (clubsOn && venues.length !== 0);
  if (!selected || selected.id === id) {
    closePanel();
  }
  drawMarkers();
}

function pinUrl(pin) {
  const url = new URL('/map', window.location.origin);
  url.searchParams.set('pin', String(pin.id));
  return url.toString();
}

async function copyText(value) {
  try {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(value);
      return true;
    }
  } catch {
    // The textarea fallback covers a page that is not a secure context.
  }
  try {
    const area = document.createElement('textarea');
    area.value = value;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.left = '-9999px';
    document.body.append(area);
    area.select();
    const copied = document.execCommand('copy');
    area.remove();
    return copied;
  } catch {
    return false;
  }
}

async function copyPinLink(pin, button) {
  const url = pinUrl(pin);
  const copied = await copyText(url);
  if (button) {
    const label = button.dataset.label;
    button.textContent = copied ? 'Копирано' : 'Не се копира';
    setTimeout(() => {
      button.textContent = label;
    }, 1600);
    return;
  }
  const status = document.getElementById('copy-status');
  status.hidden = false;
  status.textContent = copied ? 'Връзката е копирана.' : url;
}

async function sharePin(pin, button) {
  const url = pinUrl(pin);
  if (navigator.share) {
    try {
      await navigator.share({ title: pin.message, text: pin.message, url });
      return;
    } catch (error) {
      if (error && error.name === 'AbortError') {
        return;
      }
    }
  }
  await copyPinLink(pin, button);
}

document.getElementById('panel-close').addEventListener('click', closePanel);
document.getElementById('copy-link').addEventListener('click', () => {
  if (selected) {
    copyPinLink(selected);
  }
});
document.getElementById('share-link').addEventListener('click', () => {
  if (selected) {
    sharePin(selected);
  }
});

replyText.addEventListener('input', () => {
  document.getElementById('reply-count').textContent = `${replyText.value.trim().length}/200`;
});

document.getElementById('reply-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const text = replyText.value.trim();
  const error = document.getElementById('reply-form-error');
  if (!text || !selected) {
    return;
  }
  const send = document.getElementById('reply-send');
  const pinId = selected.id;
  send.disabled = true;
  try {
    const response = await fetch(`/api/pins/${pinId}/replies`, {
      method: 'POST',
      headers: { ...headers(), 'Content-Type': 'application/json' },
      body: JSON.stringify({
        message: text,
        author_only: document.getElementById('reply-private').checked,
      }),
    });
    if (!response.ok) {
      throw new Error(await readError(response));
    }
    const created = await response.json();
    markPin(pinId, { replied: true });
    if (!selected || selected.id !== pinId) {
      return;
    }
    replies = [...replies.filter((item) => item.id !== created.id), { ...created, mine: true }];
    replyText.value = '';
    document.getElementById('reply-private').checked = false;
    error.hidden = true;
    renderPanel();
  } catch (err) {
    if (selected && selected.id === pinId) {
      error.hidden = false;
      error.textContent = errorText(err, 'Отговорът не е изпратен.');
    }
  } finally {
    send.disabled = false;
  }
});

// Keeps the open pin, the map, and the list in agreement.
function markPin(id, patch) {
  const change = (pin) => (pin.id === id ? { ...pin, ...patch } : pin);
  pins = pins.map(change);
  nearbyRows = nearbyRows.map(change);
  searchHits = searchHits.map(change);
  if (selected && selected.id === id) {
    selected = { ...selected, ...patch };
  }
}

const reportReasons = {
  duplicate: 'Дубликат',
  offensive: 'Обидно',
  abusive: 'Злоупотреба',
  wrong_location: 'Грешно място',
  wrong_info: 'Грешна информация',
};

let reportTarget = null;

function openReport(pin) {
  if (!pin || pin.mine || pin.reported) {
    return;
  }
  reportTarget = pin;
  document.getElementById('report-modal').hidden = false;
}

function closeReport() {
  reportTarget = null;
  document.getElementById('report-modal').hidden = true;
}

let reportNoticeTimer = 0;

function showReportNotice(text) {
  const notice = document.getElementById('report-notice');
  notice.textContent = text;
  notice.hidden = false;
  clearTimeout(reportNoticeTimer);
  reportNoticeTimer = setTimeout(() => {
    notice.hidden = true;
  }, 4000);
}

async function reportPin(pin, reason) {
  if (!pin || pin.mine || pin.reported || !reportReasons[reason]) {
    return;
  }
  try {
    const response = await fetch(`/api/pins/${pin.id}/report`, {
      method: 'POST',
      headers: { ...headers(), 'Content-Type': 'application/json' },
      body: JSON.stringify({ reason }),
    });
    if (!response.ok) {
      throw new Error(await readError(response));
    }
    const body = await response.json();
    showReportNotice(body.deleted ? 'Докладът е изпратен. Пинът е махнат.' : 'Докладът е изпратен.');
    if (body.deleted) {
      nearbyRows = nearbyRows.filter((row) => row.id !== pin.id);
      dropPinFromMap(pin.id);
      renderNearbyList();
      return;
    }
    markPin(pin.id, { reported: true });
    renderPanel();
    renderNearbyList();
  } catch (err) {
    window.alert(errorText(err, 'Пинът не можа да бъде докладван.'));
  }
}

document.getElementById('report').addEventListener('click', () => {
  openReport(selected);
});

document.getElementById('report-cancel').addEventListener('click', closeReport);
document.getElementById('report-scrim').addEventListener('click', closeReport);
document.getElementById('report-options').addEventListener('click', (event) => {
  const button = event.target.closest('button');
  const pin = reportTarget;
  if (!button || !pin) {
    return;
  }
  closeReport();
  reportPin(pin, button.dataset.reason);
});
document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape' && !document.getElementById('report-modal').hidden) {
    closeReport();
  }
});

document.getElementById('remove').addEventListener('click', async () => {
  if (!selected || !window.confirm('Махаш ли този пин?')) {
    return;
  }
  const id = selected.id;
  try {
    const response = await fetch(`/api/pins/${id}`, {
      method: 'DELETE',
      headers: headers(),
    });
    if (!response.ok) {
      throw new Error(await readError(response));
    }
    nearbyRows = nearbyRows.filter((row) => row.id !== id);
    searchHits = searchHits.filter((row) => row.id !== id);
    dropPinFromMap(id);
  } catch (err) {
    window.alert(errorText(err, 'Пинът не можа да бъде махнат.'));
  }
});

async function loadNearby(kilometers) {
  if (!listCenter) {
    return;
  }
  const id = ++nearbyRequest;
  const status = document.getElementById('nearby-status');
  const list = document.getElementById('nearby-list');
  status.textContent = 'Зарежда се...';
  const region = boxForRadius(listCenter.lat, listCenter.lng, kilometers);
  const params = withPeriod(new URLSearchParams({
    north: String(region.latitude + region.latitudeDelta / 2),
    south: String(region.latitude - region.latitudeDelta / 2),
    east: String(region.longitude + region.longitudeDelta / 2),
    west: String(region.longitude - region.longitudeDelta / 2),
  }));

  try {
    const response = await fetch(`/api/pins?${params}`, { headers: headers() });
    if (!response.ok) {
      throw new Error(await readError(response));
    }
    const body = await response.json();
    if (id !== nearbyRequest) {
      return;
    }
    nearbyRows = (body.pins || [])
      .map((pin) => ({
        ...pin,
        km: kmBetween(listCenter.lat, listCenter.lng, pin.latitude, pin.longitude),
      }))
      .filter((pin) => pin.km <= kilometers + 0.05)
      .sort((a, b) => a.km - b.km);
    renderNearbyList();
  } catch (err) {
    if (id === nearbyRequest) {
      nearbyRows = [];
      list.replaceChildren();
      status.textContent = errorText(err, 'Списъкът не се зареди.');
    }
  }
}

let listMenuPin = null;

function closeListMenu() {
  document.getElementById('list-menu').hidden = true;
  listMenuPin = null;
}

function toggleListMenu(anchor, pin) {
  const menu = document.getElementById('list-menu');
  if (listMenuPin && listMenuPin.id === pin.id && !menu.hidden) {
    closeListMenu();
    return;
  }
  listMenuPin = pin;
  const canReport = !pin.mine;
  menu.querySelector('[data-act="report"]').hidden = !canReport || Boolean(pin.reported);
  menu.querySelector('[data-act="reported"]').hidden = !canReport || !pin.reported;
  menu.hidden = false;
  const rect = anchor.getBoundingClientRect();
  const height = menu.offsetHeight;
  const top = rect.bottom + 6 + height > window.innerHeight - 8
    ? Math.max(8, rect.top - height - 6)
    : rect.bottom + 6;
  menu.style.top = `${top}px`;
  menu.style.left = `${Math.max(8, rect.right - menu.offsetWidth)}px`;
}

function renderNearbyList() {
  closeListMenu();
  const status = document.getElementById('nearby-status');
  const list = document.getElementById('nearby-list');
  const kilometers = Number(document.getElementById('radius').value);
  const now = Date.now();
  const rows = nearbyRows.filter((pin) => (
    (!listCategory || pin.category === listCategory)
    && pinInWindow(pin, now)
  ));
  list.replaceChildren();
  rows.forEach((pin) => {
      const item = document.createElement('li');
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'pin-open';
      if (safeUrl(pin.image_url)) {
        const image = document.createElement('img');
        image.src = pin.image_url;
        image.alt = '';
        button.append(image);
      }
      const copy = document.createElement('span');
      const message = document.createElement('strong');
      message.textContent = pin.message;
      copy.append(message);
      const label = categoryLabel(pin.category);
      if (label) {
        const kind = document.createElement('span');
        kind.className = 'pin-category';
        kind.textContent = label;
        copy.append(kind);
      }
      const meta = document.createElement('small');
      const whenText = bubbleWhen(pin);
      meta.append(`${formatDistance(pin.km)} · `);
      if (whenText) {
        const time = document.createElement('span');
        time.textContent = whenText;
        if (timeHot(pin)) {
          time.className = 'soon';
        }
        meta.append(time);
      } else {
        meta.append(timeLeft(pin.expires_at));
      }
      copy.append(meta);
      button.append(copy);
      button.addEventListener('click', () => {
        closeListMenu();
        setPinsOpen(false);
        if (focusPin(pin)) {
          openPin(pin);
          return;
        }
        showPinInUrl(pin);
        map.panTo([pin.longitude, pin.latitude]);
      });
      const more = document.createElement('button');
      more.type = 'button';
      more.className = 'more-dots';
      more.textContent = '⋯';
      more.setAttribute('aria-label', 'Още');
      more.addEventListener('click', (event) => {
        event.stopPropagation();
        toggleListMenu(more, pin);
      });
      item.append(button, more);
      list.append(item);
    });
  if (!rows.length && period === 'today') {
    status.textContent = 'Няма събития за днес.';
  } else if (!nearbyRows.length) {
    status.textContent = `Няма нищо в радиус от ${kilometers} км.`;
  } else if (!rows.length) {
    status.textContent = 'Няма нищо в тази категория.';
  } else {
    status.textContent = '';
  }
}

document.getElementById('list-menu').addEventListener('click', (event) => {
  const button = event.target.closest('button');
  const pin = listMenuPin;
  if (!button || !pin) {
    return;
  }
  if (button.dataset.act === 'copy') {
    button.dataset.label = button.dataset.label || 'Копирай адреса';
    copyPinLink(pin, button);
    return;
  }
  closeListMenu();
  if (button.dataset.act === 'share') {
    sharePin(pin);
  } else if (button.dataset.act === 'report') {
    openReport(pin);
  }
});

document.getElementById('nearby-list').addEventListener('scroll', closeListMenu);

document.addEventListener('click', (event) => {
  const menu = document.getElementById('list-menu');
  if (menu.hidden || menu.contains(event.target) || event.target.closest('.more-dots')) {
    return;
  }
  closeListMenu();
});

document.getElementById('category-filters').addEventListener('click', (event) => {
  const button = event.target.closest('button');
  if (!button || !document.getElementById('category-filters').contains(button)) {
    return;
  }
  listCategory = button.dataset.category || '';
  document.querySelectorAll('#category-filters button').forEach((item) => {
    item.classList.toggle('on', item === button);
  });
  if (desktopMap()) {
    drawMarkers();
  }
  renderNearbyList();
});

function reloadForWindow() {
  pins = [];
  loadPins();
  if (!nearbyEl.hidden && listCenter) {
    loadNearby(Number(document.getElementById('radius').value));
  }
}

function paintDesktopTime() {
  document.querySelectorAll('#desktop-time button').forEach((button) => {
    const on = period !== 'today' && button.dataset.ahead === String(desktopAhead);
    button.classList.toggle('on', on);
    button.setAttribute('aria-pressed', on ? 'true' : 'false');
  });
}

document.getElementById('desktop-time').addEventListener('click', (event) => {
  const button = event.target.closest('button');
  if (!button || !document.getElementById('desktop-time').contains(button)) {
    return;
  }
  period = '';
  desktopAhead = button.dataset.ahead;
  const url = new URL(window.location.href);
  url.searchParams.delete('period');
  if (desktopAhead === '10') {
    url.searchParams.delete('ahead');
  } else {
    url.searchParams.set('ahead', desktopAhead);
  }
  history.replaceState(null, '', url);
  paintDesktopTime();
  reloadForWindow();
});

function paintCityFilter() {
  document.querySelectorAll('#city-filters button').forEach((button) => {
    button.classList.toggle('on', (button.dataset.city || '') === listCity);
  });
}

// A city chosen in the filters must not keep hiding pins after the map goes somewhere else.
function clearCityFilter() {
  if (listCity) {
    listCity = '';
    paintCityFilter();
  }
}

function renderCityFilters() {
  const root = document.getElementById('city-filters');
  const all = root.querySelector('[data-city=""]');
  const buttons = CITIES.map((city) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.dataset.city = city.name;
    button.textContent = city.name;
    return button;
  });
  root.replaceChildren(all, ...buttons);
  paintCityFilter();
}

document.getElementById('city-filters').addEventListener('click', (event) => {
  const button = event.target.closest('button');
  if (!button || !document.getElementById('city-filters').contains(button)) {
    return;
  }
  listCity = button.dataset.city || '';
  paintCityFilter();
  drawMarkers();
  const city = CITIES.find((item) => item.name === listCity);
  // The list follows the chosen city. It used to stay around the place where it was opened.
  listCenter = city ? { lat: city.latitude, lng: city.longitude } : map.getCenter();
  loadNearby(Number(document.getElementById('radius').value));
  if (!city) {
    return;
  }
  viewTouched = true;
  showCity(city.latitude, city.longitude);
});

document.getElementById('phone-time').addEventListener('click', (event) => {
  const button = event.target.closest('button');
  if (!button || !document.getElementById('phone-time').contains(button)) {
    return;
  }
  period = '';
  phoneAhead = button.dataset.ahead;
  const url = new URL(window.location.href);
  url.searchParams.delete('period');
  if (phoneAhead === '10') {
    url.searchParams.delete('ahead');
  } else {
    url.searchParams.set('ahead', phoneAhead);
  }
  history.replaceState(null, '', url);
  paintPhoneAhead();
  reloadForWindow();
});

function openNearby() {
  listCenter = map.getCenter();
  setAdminMenu(false);
  closePanel();
  closeUnassigned();
  document.getElementById('cities-modal').hidden = true;
  setPinsOpen(true);
  loadNearby(Number(document.getElementById('radius').value));
}

document.getElementById('open-pins').addEventListener('click', openNearby);
document.getElementById('open-list').addEventListener('click', openNearby);

document.getElementById('nearby-close').addEventListener('click', () => {
  setPinsOpen(false);
});

document.getElementById('filters-close').addEventListener('click', () => {
  setPinsOpen(false);
});

document.getElementById('radius').addEventListener('input', (event) => {
  document.getElementById('radius-label').innerHTML = `<b>${event.target.value} км</b>`;
});

document.getElementById('radius').addEventListener('change', (event) => {
  loadNearby(Number(event.target.value));
});

document.getElementById('locate').addEventListener('click', () => {
  if (!navigator.geolocation) {
    window.alert('Местоположението не е достъпно в този браузър.');
    return;
  }
  navigator.geolocation.getCurrentPosition(
    (position) => {
      geoState = 'granted';
      forgetView();
      map.panTo([position.coords.longitude, position.coords.latitude]);
    },
    () => window.alert('Kostaa не успя да прочете къде си.'),
  );
});

banner.addEventListener('click', loadPins);

function setAdminMenu(open) {
  const dock = document.getElementById('admin-dock');
  if (!dock) {
    return;
  }
  document.getElementById('admin-cog').setAttribute('aria-expanded', open ? 'true' : 'false');
  const menu = document.getElementById('admin-menu');
  menu.setAttribute('aria-hidden', open ? 'false' : 'true');
  menu.inert = !open;
  document.getElementById('admin-scrim').hidden = !open;
  dock.classList.toggle('is-open', open);
}

const adminCog = document.getElementById('admin-cog');
if (adminCog) {
  adminCog.addEventListener('click', () => {
    setAdminMenu(!document.getElementById('admin-dock').classList.contains('is-open'));
  });
  document.getElementById('admin-scrim').addEventListener('click', () => setAdminMenu(false));
}

document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape') {
    const tour = document.getElementById('tour');
    if (tour && !tour.hidden) {
      return;
    }
    const search = document.getElementById('pin-search');
    if (search && !search.hidden) {
      closePinSearch();
      return;
    }
    closeListMenu();
    setAdminMenu(false);
    closePanel();
    setPinsOpen(false);
    closeUnassigned();
    document.getElementById('cities-modal').hidden = true;
  }
});

const FEATURED = ['София', 'Пловдив', 'Варна', 'Бургас', 'Стара Загора'];
let cityCounts = new Map();

function paintCityButton(button, city) {
  button.replaceChildren();
  const name = document.createElement('span');
  name.textContent = city.name;
  button.append(name);
  if (cityCounts.has(city.name)) {
    const badge = document.createElement('span');
    badge.className = 'city-count';
    badge.textContent = `(${cityCounts.get(city.name)})`;
    button.append(badge);
  }
}

function cityButton(city, className) {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = className;
  paintCityButton(button, city);
  button.addEventListener('click', () => goToCity(city));
  return button;
}

function renderCityChoices() {
  const list = document.getElementById('city-list');
  const needle = document.getElementById('city-search').value.trim().toLowerCase();
  const rows = CITIES.filter((city) => {
    if (!needle) {
      return true;
    }
    return city.name.toLowerCase().includes(needle) || (city.find || '').includes(needle);
  });
  list.replaceChildren(...rows.map((city) => cityButton(city, 'city-choice')));
  document.getElementById('city-empty').hidden = rows.length > 0;
}

const moreCities = document.getElementById('open-cities');
const pillButtons = [];
FEATURED.forEach((name) => {
  const city = CITIES.find((item) => item.name === name);
  const button = cityButton(city, 'city-pill');
  pillButtons.push({ button, city });
  moreCities.before(button);
});

function refreshCityButtons() {
  pillButtons.forEach(({ button, city }) => paintCityButton(button, city));
  if (!document.getElementById('cities-modal').hidden) {
    renderCityChoices();
  }
}

async function loadCityCounts() {
  try {
    const response = await fetch('/api/cities', { headers: headers() });
    if (!response.ok) {
      return;
    }
    const body = await response.json();
    cityCounts = new Map((body.cities || []).map((city) => [city.name, Number(city.count) || 0]));
    refreshCityButtons();
  } catch {
    // The city names still work without a number.
  }
}

function openCities() {
  setAdminMenu(false);
  closePanel();
  setPinsOpen(false);
  closeUnassigned();
  document.getElementById('city-search').value = '';
  renderCityChoices();
  document.getElementById('cities-modal').hidden = false;
  document.getElementById('city-search').focus();
  loadCityCounts();
}

loadCityCounts();

document.getElementById('open-cities').addEventListener('click', openCities);
document.getElementById('open-cities-mobile').addEventListener('click', openCities);

document.getElementById('city-search').addEventListener('input', renderCityChoices);

document.getElementById('cities-close').addEventListener('click', () => {
  document.getElementById('cities-modal').hidden = true;
});

const pinSearch = document.getElementById('pin-search');
const pinQuery = document.getElementById('pin-query');
const pinHits = document.getElementById('pin-hits');
let searchHits = [];
let searchToken = 0;

const CYRILLIC_GROUPS = [
  ['sht', 'щ'],
  ['iya', 'ия'],
  ['zh', 'ж'],
  ['ts', 'ц'],
  ['ch', 'ч'],
  ['sh', 'ш'],
  ['yu', 'ю'],
  ['ya', 'я'],
];

const CYRILLIC_LETTERS = {
  a: 'а', b: 'б', c: 'ц', d: 'д', e: 'е', f: 'ф', g: 'г', h: 'х', i: 'и',
  j: 'й', k: 'к', l: 'л', m: 'м', n: 'н', o: 'о', p: 'п', q: 'я', r: 'р', s: 'с',
  t: 'т', u: 'у', v: 'в', w: 'в', x: 'х', y: 'й', z: 'з',
};

function toCyrillic(text) {
  const chars = [...String(text).toLowerCase()];
  let result = '';
  for (let index = 0; index < chars.length;) {
    const three = chars.slice(index, index + 3).join('');
    const two = chars.slice(index, index + 2).join('');
    const long = CYRILLIC_GROUPS.find(([latin]) => latin.length === 3 && latin === three);
    if (long) {
      result += long[1];
      index += 3;
      continue;
    }
    if (two === 'ia' && !/\p{L}/u.test(chars[index + 2] || '')) {
      result += 'ия';
      index += 2;
      continue;
    }
    const short = CYRILLIC_GROUPS.find(([latin]) => latin.length === 2 && latin === two);
    if (short) {
      result += short[1];
      index += 2;
      continue;
    }
    result += CYRILLIC_LETTERS[chars[index]] || chars[index];
    index += 1;
  }
  return result;
}

function queryForms(text) {
  const value = String(text || '').trim();
  if (!value) {
    return [];
  }
  const cyrillic = toCyrillic(value);
  if (cyrillic.toLowerCase() === value.toLowerCase()) {
    return [value];
  }
  return [value, cyrillic];
}

function highlightHtml(text, query) {
  const value = String(text || '');
  const full = query.trim();
  const needles = [];
  queryForms(full).forEach((form) => {
    if (!needles.some((needle) => needle.toLowerCase() === form.toLowerCase())) {
      needles.push(form);
    }
  });
  full.split(/\s+/).forEach((word) => {
    queryForms(word).forEach((form) => {
      if (form && !needles.some((needle) => needle.toLowerCase() === form.toLowerCase())) {
        needles.push(form);
      }
    });
  });
  needles.sort((a, b) => b.length - a.length);
  const lower = value.toLowerCase();
  const marks = [];
  needles.forEach((needle) => {
    const token = needle.toLowerCase();
    let from = 0;
    while (token && from < value.length) {
      const at = lower.indexOf(token, from);
      if (at < 0) {
        break;
      }
      const end = at + token.length;
      if (!marks.some((mark) => at < mark.end && end > mark.start)) {
        marks.push({ start: at, end });
      }
      from = end;
    }
  });
  marks.sort((a, b) => a.start - b.start);
  let html = '';
  let cursor = 0;
  marks.forEach((mark) => {
    html += escapeHtml(value.slice(cursor, mark.start));
    html += `<mark class="hit">${escapeHtml(value.slice(mark.start, mark.end))}</mark>`;
    cursor = mark.end;
  });
  html += escapeHtml(value.slice(cursor));
  return html;
}

function searchSnippet(text, query) {
  const value = String(text || '').replace(/\s+/g, ' ').trim();
  if (!value) {
    return '';
  }
  const lower = value.toLowerCase();
  const parts = query.trim().toLowerCase().split(/\s+/).filter(Boolean).flatMap((part) => {
    const cyrillic = toCyrillic(part);
    return cyrillic === part ? [part] : [part, cyrillic];
  });
  let at = parts.length ? lower.indexOf(parts[0]) : 0;
  parts.forEach((part) => {
    const found = lower.indexOf(part);
    if (found >= 0 && (at < 0 || found < at)) {
      at = found;
    }
  });
  if (at < 0) {
    at = 0;
  }
  const start = Math.max(0, at - 48);
  const slice = value.slice(start, start + 160);
  return `${start > 0 ? '…' : ''}${slice}${start + 160 < value.length ? '…' : ''}`;
}

let searchHints = [];

function currentCityName() {
  if (!map || typeof map.getCenter !== 'function') {
    return 'Стара Загора';
  }
  const center = map.getCenter();
  let best = '';
  let bestKm = CITY_RADIUS_KM;
  CITIES.forEach((city) => {
    const km = kmBetween(center.lat, center.lng, city.latitude, city.longitude);
    if (km <= bestKm) {
      bestKm = km;
      best = city.name;
    }
  });
  return best || 'Стара Загора';
}

function eventCount(count) {
  return `${count} ${count === 1 ? 'събитие' : 'събития'}`;
}

function hintTitle(hint) {
  if (hint.kind === 'city') {
    return hint.city;
  }
  if (hint.kind === 'tomorrow') {
    return 'Утре';
  }
  if (hint.kind === 'soon') {
    return 'Тия дни';
  }
  return 'Днес';
}

function hintDetail(hint) {
  if (hint.kind === 'city') {
    return `Днес ${eventCount(hint.today)}, утре ${hint.tomorrow}, общо за ${hint.span} дни ${eventCount(hint.days)}`;
  }
  if (hint.kind === 'soon') {
    return `${eventCount(hint.count)} за ${hint.span} дни`;
  }
  return eventCount(hint.count);
}

function hintButton(hint) {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'pin-hit';
  const title = document.createElement('strong');
  title.textContent = hintTitle(hint);
  if (hint.kind !== 'city' && hint.city) {
    title.append(' ');
    if (hint.suggested) {
      const place = document.createElement('span');
      place.className = 'hint-place';
      place.textContent = hint.city;
      title.append(place);
    } else {
      title.append(`в ${hint.city}`);
    }
  }
  button.append(title);
  const detail = document.createElement('em');
  detail.textContent = hintDetail(hint);
  button.append(detail);
  button.addEventListener('click', () => openSearchHint(hint));
  return button;
}

function openSearchHint(hint) {
  closePinSearch();
  viewTouched = true;
  forgetView();
  placed = true;
  clearCityFilter();
  const url = new URL(window.location.href);
  if (hint.kind === 'today') {
    period = 'today';
    url.searchParams.set('period', 'today');
    url.searchParams.delete('ahead');
  } else if (hint.kind === 'soon') {
    period = '';
    url.searchParams.delete('period');
    if (desktopMap()) {
      desktopAhead = '4';
      url.searchParams.set('ahead', '4');
    } else {
      phoneAhead = '4';
      url.searchParams.set('ahead', '4');
    }
  } else if (period === 'today') {
    const ahead = desktopMap() ? desktopAhead : phoneAhead;
    period = '';
    url.searchParams.delete('period');
    if (ahead === '10') {
      url.searchParams.delete('ahead');
    } else {
      url.searchParams.set('ahead', ahead);
    }
  }
  history.replaceState(null, '', url);
  paintDesktopTime();
  paintPhoneAhead();
  showCity(Number(hint.latitude), Number(hint.longitude), { span: hint.kind === 'today' ? 0.12 : 0.08 });
  reloadForWindow();
}

function renderSearchHits(settled, problem = '') {
  const query = pinQuery.value;
  if (!query.trim()) {
    searchHints = [];
    pinHits.replaceChildren();
    pinSearch.classList.remove('has-rows');
    return;
  }
  if (searchHits.length === 0 && searchHints.length === 0) {
    pinHits.replaceChildren();
    if (!settled) {
      pinSearch.classList.remove('has-rows');
      return;
    }
    const empty = document.createElement('p');
    empty.className = 'pin-search-empty';
    empty.textContent = problem || 'Няма такова събитие.';
    pinHits.append(empty);
    pinSearch.classList.add('has-rows');
    return;
  }
  const queryParts = query.trim().toLowerCase().split(/\s+/).filter(Boolean).flatMap((part) => {
    const cyrillic = toCyrillic(part);
    return cyrillic === part ? [part] : [part, cyrillic];
  });
  const events = searchHits.map((pin) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'pin-hit';
    const title = document.createElement('strong');
    title.innerHTML = highlightHtml(pin.message, query);
    button.append(title);
    const aboutText = String(pin.description || '');
    const matched = queryParts.some((part) => aboutText.toLowerCase().includes(part));
    if (matched) {
      const about = document.createElement('em');
      about.innerHTML = highlightHtml(searchSnippet(aboutText, query), query);
      button.append(about);
    }
    const where = cityNameFor(pin);
    const when = bubbleWhen(pin);
    const meta = [where, when].filter(Boolean).join(' · ');
    if (meta) {
      const line = document.createElement('small');
      line.textContent = meta;
      button.append(line);
    }
    button.addEventListener('click', () => showFoundPin(pin));
    return button;
  });
  pinHits.replaceChildren(...searchHints.map(hintButton), ...events);
  pinSearch.classList.add('has-rows');
}

function openPinSearch() {
  setAdminMenu(false);
  setPinsOpen(false);
  closeUnassigned();
  document.getElementById('cities-modal').hidden = true;
  pinSearch.hidden = false;
  pinQuery.focus();
}

function closePinSearch() {
  pinSearch.hidden = true;
}

function showFoundPin(pin) {
  closePinSearch();
  document.getElementById('cities-modal').hidden = true;
  setPinsOpen(false);
  closeUnassigned();
  pins = [pin, ...pins.filter((item) => item.id !== pin.id)];
  openPin(pin);
  if (!focusPin(pin, { padPanel: true })) {
    const latitude = Number(pin.latitude);
    const longitude = Number(pin.longitude);
    if (Number.isFinite(latitude) && Number.isFinite(longitude)) {
      viewTouched = true;
      forgetView();
      placed = true;
      map.easeTo({
        center: [longitude, latitude],
        zoom: zoomForDelta(latitude, LINK_DELTA),
        pitch: 0,
        duration: 700,
      });
    }
  }
}

async function runPinSearch() {
  const query = pinQuery.value.trim();
  const token = ++searchToken;
  if (!query) {
    searchHits = [];
    searchHints = [];
    renderSearchHits(true);
    return;
  }
  searchHints = [];
  renderSearchHits(false);
  try {
    const params = new URLSearchParams({ q: query, here: currentCityName() });
    const response = await fetch(`/api/pins/search?${params}`, { headers: headers() });
    if (token !== searchToken) {
      return;
    }
    if (!response.ok) {
      throw new Error(await readError(response));
    }
    const body = await response.json();
    if (token !== searchToken) {
      return;
    }
    searchHits = body.pins || [];
    searchHints = body.hints || [];
    renderSearchHits(true);
  } catch (error) {
    if (token === searchToken) {
      searchHits = [];
      searchHints = [];
      renderSearchHits(true, errorText(error, 'Търсенето не успя. Опитай пак.'));
    }
  }
}

document.getElementById('open-search').addEventListener('click', openPinSearch);
document.getElementById('open-search-mobile').addEventListener('click', openPinSearch);
document.getElementById('pin-search-scrim').addEventListener('click', closePinSearch);
document.getElementById('pin-search-form').addEventListener('submit', (event) => {
  event.preventDefault();
});
let searchTimer = 0;
pinQuery.addEventListener('input', () => {
  // One request when the typing pauses, not one for every letter.
  clearTimeout(searchTimer);
  searchTimer = setTimeout(runPinSearch, pinQuery.value.trim() ? 180 : 0);
});

const tour = document.getElementById('tour');
const tourHole = document.getElementById('tour-hole');
const tourCard = document.getElementById('tour-card');
const tourTitle = document.getElementById('tour-title');
const tourText = document.getElementById('tour-text');
const tourCount = document.getElementById('tour-count');
const tourNext = document.getElementById('tour-next');
const TOUR_KEY = 'kostaa-map-tour';
let tourStarted = false;
let tourTimer = 0;
let tourToken = 0;
let tourIndex = -1;
let tourPlaced = false;
let tourSteps = [];

function tourSeen() {
  try {
    return localStorage.getItem(TOUR_KEY) === '1';
  } catch {
    return false;
  }
}

function rememberTour() {
  try {
    localStorage.setItem(TOUR_KEY, '1');
  } catch {
    // A private browser still gets the tour once in this tab.
  }
}

function tourTargets() {
  const desktop = desktopMap();
  return [
    {
      id: 'cities',
      title: 'Още градове',
      text: 'Тук отваряш останалите градове и търсиш град по име.',
      target: () => document.getElementById(desktop ? 'open-cities' : 'open-cities-mobile'),
    },
    {
      id: 'pins',
      title: 'Пинове',
      text: 'Пинове показва събитията в града и филтрите за време, вид и място.',
      target: () => document.getElementById(desktop ? 'open-pins' : 'open-list'),
    },
    {
      id: 'pin',
      title: 'Пин',
      text: 'Натисни пин и се отваря изглед с подробности за събитието.',
      target: () => document.querySelector('.bubble-card.is-selected')
        || document.getElementById('panel'),
      prepare: () => showTourPin(),
    },
    {
      id: 'search',
      title: 'Търсене',
      text: 'Тук търсиш по дума из всички събития, без град и без филтър.',
      target: () => document.getElementById(desktop ? 'open-search' : 'open-search-mobile'),
      prepare: () => {
        closePanel();
      },
    },
  ];
}

function visibleTourPin() {
  if (!map || !placed) {
    return null;
  }
  const bounds = map.getBounds();
  const box = {
    north: bounds.getNorth(),
    south: bounds.getSouth(),
    east: bounds.getEast(),
    west: bounds.getWest(),
  };
  const center = map.getCenter();
  const rows = shownPins().filter((pin) => covers(pin, box));
  rows.sort((a, b) => (
    kmBetween(center.lat, center.lng, a.latitude, a.longitude)
    - kmBetween(center.lat, center.lng, b.latitude, b.longitude)
  ));
  return rows[0] || null;
}

function waitForMapMove(limit) {
  return new Promise((resolve) => {
    let settled = false;
    const finish = () => {
      if (settled) {
        return;
      }
      settled = true;
      map.off('moveend', finish);
      resolve();
    };
    map.once('moveend', finish);
    window.setTimeout(finish, limit);
  });
}

async function showTourPin() {
  const pin = visibleTourPin();
  if (!pin) {
    return false;
  }
  if (desktopMap()) {
    openPin(pin);
    focusPin(pin, { padPanel: true });
  } else {
    selected = pin;
    panel.hidden = true;
    const latitude = Number(pin.latitude);
    const longitude = Number(pin.longitude);
    placed = true;
    viewTouched = true;
    map.easeTo({
      center: [longitude, latitude],
      zoom: zoomForDelta(latitude, 0.008),
      padding: { top: 72, right: 16, bottom: 200, left: 16 },
      duration: 700,
    });
    if (map.isStyleLoaded()) {
      drawMarkers();
    }
  }
  await waitForMapMove(1200);
  if (map.isStyleLoaded()) {
    drawMarkers();
  }
  return true;
}

function placeTour(rect) {
  const pad = 8;
  tourHole.style.left = `${Math.round(rect.left - pad)}px`;
  tourHole.style.top = `${Math.round(rect.top - pad)}px`;
  tourHole.style.width = `${Math.round(rect.width + pad * 2)}px`;
  tourHole.style.height = `${Math.round(rect.height + pad * 2)}px`;
  const margin = 12;
  const gap = 16;
  const width = Math.min(300, window.innerWidth - margin * 2);
  tourCard.style.width = `${width}px`;
  const height = tourCard.offsetHeight || 160;
  const spots = [
    { left: rect.left, top: rect.bottom + gap },
    { left: rect.right - width, top: rect.bottom + gap },
    { left: rect.left - gap - width, top: rect.top },
    { left: rect.right + gap, top: rect.top },
    { left: rect.left, top: rect.top - gap - height },
  ];
  const fits = (spot) => spot.left >= margin
    && spot.top >= margin
    && spot.left + width <= window.innerWidth - margin
    && spot.top + height <= window.innerHeight - margin;
  const spot = spots.find(fits) || {
    left: Math.max(margin, Math.min(rect.left, window.innerWidth - width - margin)),
    top: Math.max(margin, Math.min(rect.bottom + gap, window.innerHeight - height - margin)),
  };
  tourCard.style.left = `${Math.round(spot.left)}px`;
  tourCard.style.top = `${Math.round(spot.top)}px`;
}

function tourTargetElement() {
  const step = tourSteps[tourIndex];
  if (!step) {
    return null;
  }
  if (step.id !== 'pin') {
    return step.target();
  }
  const bubble = document.querySelector('.bubble-card.is-selected');
  if (bubble) {
    const rect = bubble.getBoundingClientRect();
    if (rect.width > 2 && rect.bottom > 0 && rect.top < window.innerHeight && rect.right > 0 && rect.left < window.innerWidth) {
      return bubble;
    }
  }
  const sheet = document.getElementById('panel');
  if (sheet && !sheet.hidden) {
    return sheet;
  }
  return bubble || null;
}

function tourRect() {
  const target = tourTargetElement();
  if (!target) {
    return null;
  }
  const rect = target.getBoundingClientRect();
  if (rect.width < 2 || rect.height < 2) {
    return null;
  }
  if (rect.bottom < 0 || rect.top > window.innerHeight || rect.right < 0 || rect.left > window.innerWidth) {
    return null;
  }
  return rect;
}

function syncTour() {
  if (!tourPlaced) {
    return;
  }
  const rect = tourRect();
  if (rect) {
    placeTour(rect);
  }
}

function setTourBlocked(blocked) {
  Array.from(document.body.children).forEach((node) => {
    if (node.id !== 'tour') {
      node.inert = blocked;
    }
  });
}

function endTour() {
  tourToken += 1;
  tourPlaced = false;
  tourIndex = -1;
  tour.hidden = true;
  setTourBlocked(false);
  rememberTour();
}

async function goTour(index) {
  const token = ++tourToken;
  tourPlaced = false;
  if (index >= tourSteps.length) {
    endTour();
    return;
  }
  tourIndex = index;
  tour.hidden = false;
  tourCard.hidden = true;
  const step = tourSteps[index];
  if (step.prepare) {
    const ready = await step.prepare();
    if (token !== tourToken) {
      return;
    }
    if (ready === false) {
      goTour(index + 1);
      return;
    }
  }
  const target = tourTargetElement();
  if (target && target.scrollIntoView) {
    target.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  }
  const rect = tourRect();
  if (!rect) {
    goTour(index + 1);
    return;
  }
  tourCount.textContent = `${index + 1} от ${tourSteps.length}`;
  tourTitle.textContent = step.title;
  tourText.textContent = step.text;
  tourNext.textContent = index === tourSteps.length - 1 ? 'Готово' : 'Напред';
  tourCard.hidden = false;
  placeTour(rect);
  tourPlaced = true;
  tourNext.focus();
}

function startTour() {
  if (tourStarted || tourSeen() || holdLink) {
    return;
  }
  if (!placed || map.isMoving()) {
    scheduleTour();
    return;
  }
  tourStarted = true;
  closePinSearch();
  document.getElementById('cities-modal').hidden = true;
  setPinsOpen(false);
  closeUnassigned();
  setAdminMenu(false);
  setTourBlocked(true);
  tourSteps = tourTargets();
  goTour(0);
}

function scheduleTour() {
  if (tourStarted || tourSeen() || holdLink) {
    return;
  }
  window.clearTimeout(tourTimer);
  tourTimer = window.setTimeout(startTour, 800);
}

tourNext.addEventListener('click', () => {
  if (tour.hidden) {
    return;
  }
  goTour(tourIndex + 1);
});

window.addEventListener('resize', syncTour);

document.getElementById('sheet-scrim').addEventListener('click', () => {
  if (!panel.hidden) {
    closePanel();
  }
  const venuePanel = document.getElementById('venue-panel');
  if (venuePanel && !venuePanel.hidden) {
    closeVenue();
  }
});

/*
Phone app suggestion is off for now. Uncomment with the #install banner.
const installEl = document.getElementById('install');
const installGo = document.getElementById('install-go');
const installHint = document.getElementById('install-hint');
const phoneScreen = window.matchMedia('(max-width: 800px)').matches;
const installed = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone;
const ios = /iPhone|iPad|iPod/.test(navigator.userAgent);
let installEvent = null;

function showInstall() {
  if (!phoneScreen || installed || localStorage.getItem('kostaa-install-dismissed') === '1') {
    return;
  }
  installHint.hidden = !ios;
  installGo.hidden = ios || !installEvent;
  installEl.hidden = false;
}

window.addEventListener('beforeinstallprompt', (event) => {
  event.preventDefault();
  installEvent = event;
  showInstall();
});

installGo.addEventListener('click', async () => {
  if (!installEvent) {
    return;
  }
  installEvent.prompt();
  installEvent = null;
  installEl.hidden = true;
});

document.getElementById('install-close').addEventListener('click', () => {
  localStorage.setItem('kostaa-install-dismissed', '1');
  installEl.hidden = true;
});

if (phoneScreen && ios) {
  showInstall();
}
*/

if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('/sw.js').catch(() => {});
}

map.on('moveend', () => {
  drawMarkers();
  drawVenueMarkers();
  scheduleLoad();
});

setInterval(() => {
  const now = Date.now();
  pins = pins.filter((pin) => new Date(pin.expires_at).getTime() > now);
  if (selected && new Date(selected.expires_at).getTime() <= now) {
    closePanel();
  }
  if (placed) {
    const bounds = map.getBounds();
    empty.hidden = !banner.hidden || viewHasPlaces({
      north: bounds.getNorth(),
      south: bounds.getSouth(),
      east: bounds.getEast(),
      west: bounds.getWest(),
    });
  }
  drawMarkers();
  if (selected) {
    renderPanel();
  }
}, 30000);

const NEAR_KM = 2;
const FRESH_MS = 45000;
const toast = document.getElementById('toast');
let watchArmed = false;
let seenIds = new Set();
let toastPin = null;
let toastTimer = 0;
let geoState = 'idle';
let noteAsked = false;

function showToast(body, pin) {
  toastPin = pin;
  toast.replaceChildren();
  const title = document.createElement('b');
  title.textContent = 'Нов пин наблизо';
  const text = document.createElement('span');
  text.textContent = body;
  toast.append(title, text);
  toast.hidden = false;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => {
    toast.hidden = true;
  }, 8000);
  systemNote(body, pin);
}

async function systemNote(body, pin) {
  if (!('Notification' in window)) {
    return;
  }
  if (!noteAsked && Notification.permission === 'default') {
    noteAsked = true;
    try {
      await Notification.requestPermission();
    } catch {
      return;
    }
  }
  if (Notification.permission !== 'granted') {
    return;
  }
  let note;
  try {
    note = new Notification('Нов пин наблизо', { body });
  } catch {
    // Chrome on Android refuses this call. The notice on the page is already shown.
    return;
  }
  note.onclick = () => {
    window.focus();
    map.panTo([pin.longitude, pin.latitude]);
    note.close();
  };
}

toast.addEventListener('click', () => {
  if (toastPin) {
    map.panTo([toastPin.longitude, toastPin.latitude]);
  }
  toast.hidden = true;
});

async function scanNear(point) {
  const region = boxForRadius(point.lat, point.lng, NEAR_KM);
  const params = withPeriod(new URLSearchParams({
    north: String(region.latitude + region.latitudeDelta / 2),
    south: String(region.latitude - region.latitudeDelta / 2),
    east: String(region.longitude + region.longitudeDelta / 2),
    west: String(region.longitude - region.longitudeDelta / 2),
  }));
  const response = await fetch(`/api/pins?${params}`, { headers: headers() });
  if (!response.ok) {
    return;
  }
  const body = await response.json();
  const rows = (body.pins || []).filter((pin) => (
    kmBetween(point.lat, point.lng, pin.latitude, pin.longitude) <= NEAR_KM + 0.05
  ));
  if (!watchArmed) {
    rows.forEach((pin) => seenIds.add(pin.id));
    watchArmed = true;
    return;
  }
  const now = Date.now();
  const fresh = rows.filter((pin) => {
    if (pin.mine || seenIds.has(pin.id)) {
      return false;
    }
    const created = new Date(pin.created_at).getTime();
    return Number.isFinite(created) && now - created <= FRESH_MS;
  }).sort((a, b) => (
    kmBetween(point.lat, point.lng, a.latitude, a.longitude)
    - kmBetween(point.lat, point.lng, b.latitude, b.longitude)
  ));
  fresh.forEach((pin) => seenIds.add(pin.id));
  if (!fresh.length) {
    return;
  }
  const extra = fresh.length - 1;
  const text = extra > 0 ? `${fresh[0].message} и още ${extra}` : fresh[0].message;
  showToast(text, fresh[0]);
}

// Opening the map never asks for a location. The locate button asks, and a visitor
// who has already allowed it keeps getting notices about new pins nearby.
async function locationAllowed() {
  if (geoState === 'granted') {
    return true;
  }
  if (!navigator.permissions || !navigator.permissions.query) {
    return false;
  }
  try {
    const status = await navigator.permissions.query({ name: 'geolocation' });
    return status.state === 'granted';
  } catch {
    return false;
  }
}

async function watchNearby() {
  if (!navigator.geolocation || geoState === 'denied' || geoState === 'asking') {
    return;
  }
  if (!(await locationAllowed()) || geoState === 'asking') {
    return;
  }
  geoState = 'asking';
  navigator.geolocation.getCurrentPosition(
    (position) => {
      geoState = 'granted';
      scanNear({ lat: position.coords.latitude, lng: position.coords.longitude }).catch(() => {});
    },
    (error) => {
      geoState = error && error.code === 1 ? 'denied' : 'idle';
    },
    { enableHighAccuracy: false, maximumAge: 20000, timeout: 8000 },
  );
}

const desktopBoot = window.matchMedia('(min-width: 801px)').matches;
let introPlayed = false;
let introToken = 0;

function hideBoot() {
  const boot = document.getElementById('boot');
  if (!boot || boot.hidden || boot.classList.contains('is-done')) {
    return;
  }
  boot.classList.add('is-done');
  window.setTimeout(() => {
    boot.hidden = true;
  }, 450);
}

function showCity(latitude, longitude, options = {}) {
  const span = options.span || 0.08;
  const frame = (size, duration) => frameMap(
    longitude - size / 2,
    latitude - size / 2,
    longitude + size / 2,
    latitude + size / 2,
    duration,
  );
  if (desktopBoot && !introPlayed) {
    introPlayed = true;
    const token = ++introToken;
    const zoomIn = () => {
      if (token !== introToken) {
        return;
      }
      introToken += 1;
      hideBoot();
      frame(span, 1100);
    };
    const arm = () => {
      frame(Math.min(0.13, span * 1.8), 0);
      map.once('moveend', zoomIn);
      window.setTimeout(zoomIn, 700);
    };
    if (map.isStyleLoaded()) {
      arm();
    } else {
      map.once('load', arm);
    }
    return;
  }
  introToken += 1;
  hideBoot();
  frame(span, 900);
}

let viewBeforePin = null;

function rememberView() {
  if (!desktopBoot || viewBeforePin) {
    return;
  }
  const center = map.getCenter();
  viewBeforePin = {
    center: [center.lng, center.lat],
    zoom: map.getZoom(),
    pitch: map.getPitch(),
    bearing: map.getBearing(),
    viewTouched,
  };
}

function forgetView() {
  viewBeforePin = null;
}

function restoreView() {
  if (!viewBeforePin) {
    return;
  }
  const previous = viewBeforePin;
  viewBeforePin = null;
  viewTouched = previous.viewTouched;
  map.setPadding({ top: 0, right: 0, bottom: 0, left: 0 });
  map.easeTo({
    center: previous.center,
    zoom: previous.zoom,
    pitch: previous.pitch,
    bearing: previous.bearing,
    duration: 700,
  });
}

function focusPin(pin, options = {}) {
  if (!desktopBoot) {
    return false;
  }
  const latitude = Number(pin.latitude);
  const longitude = Number(pin.longitude);
  if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
    return false;
  }
  rememberView();
  viewTouched = true;
  introToken += 1;
  const span = 0.006;
  const bounds = map.getBounds();
  const padding = options.padPanel
    ? { top: 48, right: 440, bottom: 48, left: 48 }
    : { top: 48, right: 48, bottom: 48, left: 48 };
  if (bounds.getNorth() - bounds.getSouth() <= span) {
    map.easeTo({
      center: [longitude, latitude],
      duration: 700,
      padding,
    });
    return true;
  }
  frameMap(
    longitude - span / 2,
    latitude - span / 2,
    longitude + span / 2,
    latitude + span / 2,
    850,
    padding,
  );
  return true;
}

function goToCity(city) {
  viewTouched = true;
  if (listCity !== city.name) {
    clearCityFilter();
  }
  forgetView();
  document.getElementById('cities-modal').hidden = true;
  setPinsOpen(false);
  closePanel();
  closeVenue();
  closeUnassigned();
  showCity(city.latitude, city.longitude);
}

let holdLink = /^\d+$/.test(pageParams.get('pin') || '') || /^\d+$/.test(pageParams.get('venue') || '');

function revealIfFar(point) {
  if (holdLink || !point) {
    return;
  }
  if (viewTouched && placed) {
    return;
  }
  if (placed) {
    const center = map.getCenter();
    if (kmBetween(center.lat, center.lng, point.lat, point.lng) <= 1) {
      return;
    }
  }
  showCity(point.lat, point.lng);
}

function cityPoint(latitude, longitude) {
  const lat = Number(latitude);
  const lng = Number(longitude);
  if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
    return null;
  }
  if (Math.abs(lat) > 90 || Math.abs(lng) > 180) {
    return null;
  }
  return { lat, lng };
}

async function lookupIpCity(url, read) {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 2500);
  try {
    const response = await fetch(url, { signal: controller.signal });
    if (!response.ok) {
      return null;
    }
    return read(await response.json());
  } catch {
    return null;
  } finally {
    clearTimeout(timer);
  }
}

function followCity() {
  return new Promise((resolve) => {
    if (!navigator.geolocation || geoState === 'denied') {
      resolve(null);
      return;
    }
    geoState = 'asking';
    let settled = false;
    const watchId = navigator.geolocation.watchPosition(
      (position) => {
        geoState = 'granted';
        const point = cityPoint(position.coords.latitude, position.coords.longitude);
        if (!point) {
          return;
        }
        revealIfFar(point);
        if (!settled) {
          settled = true;
          resolve(point);
          scanNear(point).catch(() => {});
        }
        const accuracy = Number(position.coords.accuracy);
        if (Number.isFinite(accuracy) && accuracy > 0 && accuracy <= 300) {
          navigator.geolocation.clearWatch(watchId);
        }
      },
      (error) => {
        geoState = error && error.code === 1 ? 'denied' : 'idle';
        navigator.geolocation.clearWatch(watchId);
        if (!settled) {
          settled = true;
          resolve(null);
        }
      },
      { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 },
    );
    setTimeout(() => navigator.geolocation.clearWatch(watchId), 25000);
  });
}

function linkedViewPadding() {
  if (window.matchMedia('(min-width: 801px)').matches) {
    return { top: 0, right: 0, bottom: 0, left: 0 };
  }
  const height = Math.max(map.getContainer().clientHeight, window.innerHeight, 1);
  const sheet = Math.round(height * 0.75);
  const top = Math.min(56, Math.max(0, height - sheet - 80));
  return { top, right: 16, bottom: sheet, left: 16 };
}

function placeLinkedPin(pin) {
  const latitude = Number(pin.latitude);
  const longitude = Number(pin.longitude);
  const zoom = zoomForDelta(latitude, LINK_DELTA);
  placed = true;
  viewTouched = true;
  introToken += 1;
  const move = () => {
    map.jumpTo({
      center: [longitude, latitude],
      zoom,
      pitch: 0,
      bearing: map.getBearing(),
      padding: linkedViewPadding(),
    });
    drawMarkers();
    drawVenueMarkers();
  };
  if (map.isStyleLoaded()) {
    move();
    return;
  }
  map.once('load', move);
}

async function openLinkedPin() {
  const id = new URLSearchParams(window.location.search).get('pin');
  if (!id || !/^\d+$/.test(id)) {
    return false;
  }
  try {
    const response = await fetch(`/api/pins/${id}`, { headers: headers() });
    if (!response.ok) {
      if (response.status === 404) {
        clearPinFromUrl();
        showReportNotice('Този пин вече го няма на картата.');
      }
      return false;
    }
    const body = await response.json();
    const pin = body.pin;
    if (!pin || !Number.isFinite(Number(pin.latitude)) || !Number.isFinite(Number(pin.longitude))) {
      return false;
    }
    pins = [pin, ...pins.filter((item) => item.id !== pin.id)];
    openPin(pin);
    placeLinkedPin(pin);
    hideBoot();
    return true;
  } catch {
    return false;
  }
}

function openTodayList(city) {
  listCenter = { lat: city.latitude, lng: city.longitude };
  const radius = document.getElementById('radius');
  radius.value = '18';
  document.getElementById('radius-label').innerHTML = '<b>18 км</b>';
  closePanel();
  document.getElementById('cities-modal').hidden = true;
  setPinsOpen(true);
  loadNearby(18);
}

async function openLinkedVenue() {
  const id = pageParams.get('venue');
  if (!id || !/^\d+$/.test(id)) {
    return false;
  }
  try {
    const response = await fetch(`/api/venues/${id}`, { headers: headers() });
    if (!response.ok) {
      return false;
    }
    const body = await response.json();
    const venue = body.venue;
    if (!venue || !Number.isFinite(Number(venue.latitude)) || !Number.isFinite(Number(venue.longitude))) {
      return false;
    }
    venue.latitude = Number(venue.latitude);
    venue.longitude = Number(venue.longitude);
    if (!clubsOn) {
      clubsOn = true;
      paintClubsToggle();
    }
    venues = [venue, ...venues.filter((item) => item.id !== venue.id)];
    openVenue(venue);
    placeLinkedPin(venue);
    hideBoot();
    return true;
  } catch {
    return false;
  }
}

async function openOnCity() {
  paintPhoneAhead();
  paintDesktopTime();
  if (holdLink) {
    const openedPin = await openLinkedPin();
    if (openedPin) {
      return;
    }
    const openedVenue = await openLinkedVenue();
    if (openedVenue) {
      return;
    }
    holdLink = false;
  }

  const linked = cityBySlug(pageParams.get('city') || '');
  if (linked) {
    viewTouched = true;
    showCity(linked.latitude, linked.longitude, { span: period === 'today' ? 0.32 : 0.08 });
    if (period === 'today') {
      openTodayList(linked);
    }
    return;
  }

  const staraZagora = CITIES.find((city) => city.name === 'Стара Загора');
  showCity(staraZagora.latitude, staraZagora.longitude, { span: 0.022 });
}

setInterval(() => {
  // A hidden tab keeps its pins and refreshes when it is opened again.
  if (document.hidden) {
    return;
  }
  loadPins();
  loadVenues();
}, 20000);
document.addEventListener('visibilitychange', () => {
  if (!document.hidden) {
    loadPins();
    loadVenues();
  }
});
setInterval(watchNearby, 20000);
placeFilterTools();
renderCityFilters();
openOnCity();
watchNearby();

function csrfToken() {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta ? meta.content : '';
}

function adminHeaders() {
  return {
    ...headers(),
    Accept: 'application/json',
    'X-CSRF-TOKEN': csrfToken(),
  };
}

const deletePinButton = document.getElementById('delete-pin');
if (deletePinButton) {
  deletePinButton.addEventListener('click', async () => {
    if (!selected || !window.confirm('Изтриваш ли този пин?')) {
      return;
    }
    const id = selected.id;
    deletePinButton.disabled = true;
    try {
      const response = await fetch(`/admin/pins/${id}`, {
        method: 'DELETE',
        headers: adminHeaders(),
      });
      if (response.status === 401 || response.status === 419) {
        window.alert('Влез пак като администратор.');
        return;
      }
      if (!response.ok) {
        throw new Error(await readError(response));
      }
      nearbyRows = nearbyRows.filter((row) => row.id !== id);
      searchHits = searchHits.filter((pin) => pin.id !== id);
      if (pinSearch && !pinSearch.hidden) {
        renderSearchHits(true);
      }
      renderNearbyList();
      dropPinFromMap(id);
    } catch (err) {
      window.alert(err.message || 'Пинът не можа да бъде изтрит.');
    } finally {
      deletePinButton.disabled = false;
    }
  });
}

const deleteVenueButton = document.getElementById('delete-venue');
if (deleteVenueButton) {
  deleteVenueButton.addEventListener('click', async () => {
    if (!selectedVenue || !window.confirm('Изтриваш ли този клуб?')) {
      return;
    }
    const id = selectedVenue.id;
    deleteVenueButton.disabled = true;
    try {
      const response = await fetch(`/admin/venues/${id}`, {
        method: 'DELETE',
        headers: adminHeaders(),
      });
      if (response.status === 401 || response.status === 419) {
        window.alert('Влез пак като администратор.');
        return;
      }
      if (!response.ok) {
        throw new Error(await readError(response));
      }
      venues = venues.filter((venue) => venue.id !== id);
      closeVenue();
      empty.hidden = pins.length !== 0 || (clubsOn && venues.length !== 0) || !banner.hidden;
    } catch (err) {
      window.alert(err.message || 'Клубът не можа да бъде изтрит.');
    } finally {
      deleteVenueButton.disabled = false;
    }
  });
}

const banButton = document.getElementById('ban-device');
if (banButton) {
  banButton.addEventListener('click', async () => {
    if (!selected || !window.confirm('Забраняваш ли това устройство? Активните му пинове изчезват от картата и то не може да пуска нови.')) {
      return;
    }
    try {
      const response = await fetch(`/admin/pins/${selected.id}/ban`, {
        method: 'POST',
        headers: adminHeaders(),
      });
      if (response.status === 401 || response.status === 419) {
        window.alert('Влез пак като администратор.');
        return;
      }
      if (!response.ok) {
        throw new Error(await readError(response));
      }
      const body = await response.json();
      const hidden = new Set(body.hidden_pin_ids || []);
      pins = pins.filter((pin) => !hidden.has(pin.id));
      empty.hidden = pins.length !== 0;
      closePanel();
      drawMarkers();
    } catch (err) {
      window.alert(err.message || 'Устройството не можа да бъде забранено.');
    }
  });
}

const relocateBox = document.getElementById('relocate');
const openRelocate = document.getElementById('open-relocate');
if (relocateBox && openRelocate) {
  const relocateAddress = document.getElementById('relocate-address');
  const relocateError = document.getElementById('relocate-error');
  const relocatePick = document.getElementById('relocate-pick');
  let relocateLock = false;
  let addressLanded = false;

  function showRelocateError(message) {
    relocateError.hidden = false;
    relocateError.textContent = message;
  }

  function relocateSheet() {
    return relocateMode === 'venue' ? document.getElementById('venue-panel') : panel;
  }

  function relocateTarget() {
    return relocateMode === 'venue' ? selectedVenue : selected;
  }

  function flyToMovedPin(moved) {
    const latitude = Number(moved.latitude);
    const longitude = Number(moved.longitude);
    if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
      return;
    }
    viewTouched = true;
    forgetView();
    introToken += 1;
    const sheet = relocateSheet();
    const desktop = window.matchMedia('(min-width: 801px)').matches;
    let padding;
    if (desktop) {
      const edges = [sheet ? sheet.getBoundingClientRect().left : 0];
      if (!relocateBox.hidden) {
        edges.push(relocateBox.getBoundingClientRect().left);
      }
      const leftEdge = Math.min(...edges.filter((value) => value > 0));
      const covered = Number.isFinite(leftEdge) ? window.innerWidth - leftEdge : 440;
      padding = {
        top: 80,
        right: Math.min(Math.round(covered + 20), window.innerWidth - 160),
        bottom: 48,
        left: 48,
      };
    } else {
      padding = {
        top: 72,
        right: 16,
        bottom: Math.round((relocateBox.hidden ? 0 : relocateBox.getBoundingClientRect().height) + 28),
        left: 16,
      };
    }
    map.easeTo({
      center: [longitude, latitude],
      zoom: 16,
      padding,
      pitch: 0,
      bearing: map.getBearing(),
      duration: 1100,
    });
  }

  async function moveSelected(body) {
    const target = relocateTarget();
    if (!target || relocateLock) {
      return;
    }
    const venueMove = relocateMode === 'venue';
    relocateLock = true;
    relocateError.hidden = true;
    try {
      const response = await fetch(venueMove ? `/admin/venues/${target.id}/move` : `/admin/pins/${target.id}/move`, {
        method: 'POST',
        headers: { ...adminHeaders(), 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
      });
      if (response.status === 401 || response.status === 419) {
        window.alert('Влез пак като администратор.');
        return;
      }
      if (!response.ok) {
        throw new Error(await readError(response));
      }
      const moved = await response.json();
      const sheet = relocateSheet();
      if (venueMove) {
        venues = venues.map((venue) => (venue.id === moved.id ? { ...venue, ...moved } : venue));
        if (!venues.some((venue) => venue.id === moved.id)) {
          venues.push(moved);
        }
        selectedVenue = { ...(selectedVenue || {}), ...moved };
        drawVenueMarkers();
      } else {
        pins = [moved, ...pins.filter((pin) => pin.id !== moved.id)];
        selected = moved;
        empty.hidden = pins.length !== 0;
        drawMarkers();
      }
      if (body.address != null) {
        if (!window.matchMedia('(min-width: 801px)').matches && sheet) {
          sheet.hidden = true;
        }
        if (venueMove) {
          renderVenue(selectedVenue);
        } else {
          renderPanel();
        }
        addressLanded = true;
        document.getElementById('relocate-city').textContent = `${relocateCityName(moved)},`;
        flyToMovedPin(moved);
        return;
      }
      addressLanded = false;
      closeRelocate();
      if (sheet) {
        sheet.hidden = false;
      }
      if (venueMove) {
        renderVenue(selectedVenue);
      } else {
        renderPanel();
      }
      flyToMovedPin(moved);
    } catch (err) {
      showRelocateError(err.message || 'Мястото не е записано.');
      const sheet = relocateSheet();
      if (relocateTarget() && sheet) {
        sheet.hidden = false;
      }
    } finally {
      relocateLock = false;
    }
  }

  function showRelocate(mode) {
    relocateMode = mode;
    const target = relocateTarget();
    if (!target) {
      return;
    }
    stopPicking();
    placingId = null;
    relocateAddress.value = '';
    relocateError.hidden = true;
    addressLanded = false;
    document.getElementById('relocate-city').textContent = `${relocateCityName(target)},`;
    relocateBox.hidden = false;
  }

  openRelocate.addEventListener('click', () => showRelocate('pin'));

  const openVenueRelocate = document.getElementById('open-venue-relocate');
  if (openVenueRelocate) {
    openVenueRelocate.addEventListener('click', () => showRelocate('venue'));
  }

  document.getElementById('relocate-close').addEventListener('click', () => {
    const target = relocateTarget();
    const sheet = relocateSheet();
    const landed = addressLanded;
    addressLanded = false;
    closeRelocate();
    if (!target || !sheet) {
      return;
    }
    sheet.hidden = false;
    if (landed) {
      flyToMovedPin(target);
    }
  });

  document.getElementById('relocate-form').addEventListener('submit', (event) => {
    event.preventDefault();
    const address = relocateAddress.value.trim();
    if (!address) {
      showRelocateError('Напиши адрес или избери място на картата.');
      return;
    }
    stopRelocatePick();
    moveSelected({ address });
  });

  relocatePick.addEventListener('click', () => {
    if (!relocateTarget()) {
      return;
    }
    stopPicking();
    placingId = null;
    relocating = true;
    map.getCanvas().style.cursor = 'crosshair';
    relocatePick.textContent = 'Кликни върху картата';
    relocateError.hidden = true;
    if (!window.matchMedia('(min-width: 801px)').matches) {
      const sheet = relocateSheet();
      if (sheet) {
        sheet.hidden = true;
      }
    }
  });

  map.on('click', (event) => {
    if (!relocating || !relocateTarget() || relocateLock) {
      return;
    }
    moveSelected({
      latitude: event.lngLat.lat,
      longitude: event.lngLat.lng,
    });
  });
}

function stopPicking() {
  picking = false;
  map.getCanvas().style.cursor = '';
  const button = document.getElementById('pick-spot');
  if (button) {
    button.textContent = 'Избери на картата';
  }
}

function closeUnassigned() {
  placingId = null;
  const box = document.getElementById('unassigned');
  if (box) {
    box.hidden = true;
  }
  if (!picking) {
    map.getCanvas().style.cursor = '';
  }
}

function chooseFilter(box, input, key) {
  box.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (!button || !button.dataset[key]) {
      return;
    }
    input.value = button.dataset[key];
    box.querySelectorAll('button').forEach((item) => {
      item.classList.toggle('on', item === button);
    });
  });
}

const composer = document.getElementById('composer');
const openComposer = document.getElementById('open-composer');
if (composer && openComposer) {
  const pinMessage = document.getElementById('pin-message');
  const pinError = document.getElementById('pin-error');

  openComposer.addEventListener('click', () => {
    leavePin();
    setPinsOpen(false);
    const cities = document.getElementById('cities-modal');
    if (cities) {
      cities.hidden = true;
    }
    composer.hidden = false;
    closeUnassigned();
  });

  document.getElementById('composer-close').addEventListener('click', () => {
    composer.hidden = true;
    stopPicking();
  });

  pinMessage.addEventListener('input', () => {
    document.getElementById('pin-count').textContent = `${pinMessage.value.trim().length}/80`;
  });

  chooseFilter(
    document.getElementById('composer-categories'),
    document.getElementById('pin-category'),
    'category',
  );
  chooseFilter(
    document.getElementById('composer-durations'),
    document.getElementById('pin-duration'),
    'duration',
  );
  chooseFilter(
    document.getElementById('composer-when'),
    document.getElementById('pin-kind'),
    'when',
  );
  document.getElementById('composer-when').addEventListener('click', () => {
    const upcoming = document.getElementById('pin-kind').value === 'upcoming';
    document.getElementById('pin-range').hidden = !upcoming;
    document.getElementById('composer-durations').hidden = upcoming;
  });

  document.getElementById('pick-spot').addEventListener('click', () => {
    closeRelocate();
    placingId = null;
    picking = true;
    map.getCanvas().style.cursor = 'crosshair';
    document.getElementById('pick-spot').textContent = 'Кликни върху картата';
  });

  map.on('click', (event) => {
    if (!picking) {
      return;
    }
    const latitude = event.lngLat.lat;
    const longitude = event.lngLat.lng;
    document.getElementById('pin-lat').value = latitude.toFixed(6);
    document.getElementById('pin-lng').value = longitude.toFixed(6);
    document.getElementById('pin-spot').textContent = `${latitude.toFixed(5)}, ${longitude.toFixed(5)}`;
    if (draftMarker) {
      draftMarker.remove();
    }
    draftMarker = new maplibregl.Marker({ color: '#c2410c' })
      .setLngLat([longitude, latitude])
      .addTo(map);
    stopPicking();
  });

  document.getElementById('admin-pin-form').addEventListener('submit', async (event) => {
    event.preventDefault();
    const message = pinMessage.value.trim();
    const latitude = document.getElementById('pin-lat').value;
    const longitude = document.getElementById('pin-lng').value;
    const kind = document.getElementById('pin-kind').value || 'normal';
    const startsAt = document.getElementById('pin-start').value;
    const endsAt = document.getElementById('pin-end').value;
    if (!message) {
      pinError.hidden = false;
      pinError.textContent = 'Напиши кратко съобщение.';
      return;
    }
    if (kind === 'upcoming' && (!startsAt || !endsAt)) {
      pinError.hidden = false;
      pinError.textContent = 'Избери от кога до кога.';
      return;
    }
    if (!latitude || !longitude) {
      pinError.hidden = false;
      pinError.textContent = 'Избери място на картата.';
      return;
    }
    const send = document.getElementById('pin-send');
    send.disabled = true;
    try {
      const payload = {
        message,
        latitude: Number(latitude),
        longitude: Number(longitude),
        category: document.getElementById('pin-category').value,
        kind,
      };
      if (kind === 'upcoming') {
        payload.starts_at = startsAt;
        payload.ends_at = endsAt;
      } else {
        payload.duration = document.getElementById('pin-duration').value;
      }
      const response = await fetch('/admin/pins', {
        method: 'POST',
        headers: { ...adminHeaders(), 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      if (response.status === 401 || response.status === 419) {
        window.alert('Влез пак като администратор.');
        return;
      }
      if (!response.ok) {
        throw new Error(await readError(response));
      }
      const created = await response.json();
      pins = [created, ...pins.filter((item) => item.id !== created.id)];
      empty.hidden = true;
      drawMarkers();
      if (draftMarker) {
        draftMarker.remove();
        draftMarker = null;
      }
      pinMessage.value = '';
      document.getElementById('pin-count').textContent = '0/80';
      document.getElementById('pin-lat').value = '';
      document.getElementById('pin-lng').value = '';
      document.getElementById('pin-start').value = '';
      document.getElementById('pin-end').value = '';
      document.getElementById('pin-spot').textContent = 'Няма избрано място.';
      pinError.hidden = true;
      composer.hidden = true;
      stopPicking();
    } catch (err) {
      pinError.hidden = false;
      pinError.textContent = err.message || 'Пинът не е пуснат.';
    } finally {
      send.disabled = false;
    }
  });
}

const unassignedEl = document.getElementById('unassigned');
const openUnassigned = document.getElementById('open-unassigned');
if (unassignedEl && openUnassigned) {
  const unassignedError = document.getElementById('unassigned-error');
  let placingLock = false;

  function renderUnassigned() {
    const list = document.getElementById('unassigned-list');
    const hint = document.getElementById('unassigned-hint');
    list.replaceChildren();
    hint.textContent = placingId
      ? 'Кликни върху картата, за да поставиш пина.'
      : 'Избери събитие, после кликни върху картата.';
    if (!unassignedRows.length) {
      const emptyRow = document.createElement('li');
      emptyRow.className = 'faint';
      emptyRow.textContent = 'Няма събития без място.';
      list.append(emptyRow);
      return;
    }
    unassignedRows.forEach((pin) => {
      const item = document.createElement('li');
      const button = document.createElement('button');
      button.type = 'button';
      if (placingId === pin.id) {
        button.className = 'on';
      }
      const message = document.createElement('strong');
      message.textContent = pin.message;
      const meta = document.createElement('small');
      meta.textContent = [
        categoryLabel(pin.category),
        pin.starts_at ? formatWhen(pin.starts_at) : '',
        durationText(pin.duration_minutes),
      ].filter(Boolean).join(' · ');
      button.append(message, meta);
      button.addEventListener('click', () => {
        closeRelocate();
        placingId = pin.id;
        stopPicking();
        map.getCanvas().style.cursor = 'crosshair';
        renderUnassigned();
      });
      item.append(button);
      list.append(item);
    });
  }

  async function loadUnassigned() {
    const response = await fetch('/admin/pins/unassigned', { headers: adminHeaders() });
    if (response.status === 401 || response.status === 419) {
      window.alert('Влез пак като администратор.');
      return;
    }
    if (!response.ok) {
      throw new Error(await readError(response));
    }
    const body = await response.json();
    unassignedRows = body.pins || [];
    renderUnassigned();
  }

  openUnassigned.addEventListener('click', () => {
    leavePin();
    setPinsOpen(false);
    document.getElementById('cities-modal').hidden = true;
    if (composer) {
      composer.hidden = true;
      stopPicking();
    }
    unassignedEl.hidden = false;
    loadUnassigned().catch((err) => {
      unassignedError.hidden = false;
      unassignedError.textContent = err.message || 'Списъкът не се зареди.';
    });
  });

  document.getElementById('unassigned-close').addEventListener('click', () => {
    closeUnassigned();
  });

  map.on('click', async (event) => {
    if (!placingId || picking || placingLock) {
      return;
    }
    const id = placingId;
    placingLock = true;
    try {
      const response = await fetch(`/admin/pins/${id}/place`, {
        method: 'POST',
        headers: { ...adminHeaders(), 'Content-Type': 'application/json' },
        body: JSON.stringify({
          latitude: event.lngLat.lat,
          longitude: event.lngLat.lng,
        }),
      });
      if (response.status === 401 || response.status === 419) {
        window.alert('Влез пак като администратор.');
        return;
      }
      if (!response.ok) {
        throw new Error(await readError(response));
      }
      const placed = await response.json();
      unassignedRows = unassignedRows.filter((pin) => pin.id !== id);
      pins = [placed, ...pins.filter((item) => item.id !== placed.id)];
      empty.hidden = pins.length !== 0;
      placingId = null;
      map.getCanvas().style.cursor = '';
      unassignedError.hidden = true;
      renderUnassigned();
      drawMarkers();
    } catch (err) {
      unassignedError.hidden = false;
      unassignedError.textContent = err.message || 'Мястото не е записано.';
    } finally {
      placingLock = false;
    }
  });
}
