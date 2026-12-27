const root = document.getElementById('map');
const status = document.getElementById('embed-status');
const nearbyEl = document.getElementById('nearby');
const citiesModal = document.getElementById('cities-modal');

const mode = root.dataset.mode === 'clusters' ? 'clusters' : 'pins';
const VENDOR_METERS = 40;
const CLUSTER_REACH = 32;
const CITY_SPAN = 0.02;
const FAR_SPAN = 0.085;
const FAR_CELL = 1.3;
const REVEAL_DELTA = 0.012;
const BUBBLE_W = 240;
const OVERLAP_PAD = 8;
const SLIDE_MS = 220;
const STACK_SIDE_BY_SIDE = 4;
const STACK_SHIFT = 124;
const STACK_FETCH_PAD_PX = 360;
const CITY_RADIUS_KM = 18;
const FEATURED = ['София', 'Пловдив', 'Варна', 'Бургас', 'Стара Загора'];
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

const startCity = CITIES.find((city) => city.name === 'Стара Загора');
function createMap(options) {
  try {
    return new maplibregl.Map(options);
  } catch (error) {
    const box = document.getElementById('map');
    box.textContent = 'Този браузър не може да покаже картата.';
    box.style.cssText = 'display:grid;place-items:center;padding:24px;text-align:center';
    throw error;
  }
}

const map = createMap({
  container: 'map',
  style: 'https://tiles.openfreemap.org/styles/positron',
  center: [startCity.longitude, startCity.latitude],
  zoom: 14.2,
  pitch: 0,
  bearing: 0,
  maxPitch: 0,
  minZoom: 3,
  maxZoom: 19,
  attributionControl: true,
});
map.addControl(new maplibregl.NavigationControl({ visualizePitch: false, showCompass: false }), 'bottom-right');

function soften() {
  const paint = (id, prop, value) => {
    if (map.getLayer(id)) map.setPaintProperty(id, prop, value);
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
      paint: { 'fill-color': 'rgb(186, 206, 174)', 'fill-opacity': 0.55 },
    }, map.getLayer('building') ? 'building' : undefined);
  }
}

let pins = [];
let markers = [];
let pinSpot = new Map();
let slideGen = 0;
let selected = null;
let placed = false;
let framed = false;
let listCenter = null;
let nearbyRows = [];
let listMenuPin = null;
const cityCounts = new Map();

function say(message) {
  status.hidden = !message;
  status.textContent = message || '';
}

function https(value) {
  return typeof value === 'string' && value.startsWith('https://') ? value : '';
}

function escapeHtml(value) {
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function safeUrl(url) {
  return https(url) ? escapeHtml(url) : '';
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
  if (kilometers < 1) return `${Math.max(1, Math.round(kilometers * 1000))} м`;
  if (kilometers < 10) return `${Math.round(kilometers * 10) / 10} км`;
  return `${Math.round(kilometers)} км`;
}

function currentRegion() {
  const center = map.getCenter();
  const zoom = map.getZoom();
  const canvas = map.getCanvas();
  const height = Math.max(canvas.clientHeight, 1);
  const width = Math.max(canvas.clientWidth, 1);
  const cos = Math.cos(center.lat * Math.PI / 180);
  const metersPerPixel = 156543.03392 * Math.max(cos, 0.01) / (2 ** zoom);
  return {
    latitude: center.lat,
    longitude: center.lng,
    latitudeDelta: (height * metersPerPixel) / 111320,
    longitudeDelta: (width * metersPerPixel) / (111320 * Math.max(Math.abs(cos), 0.2)),
  };
}

function screenPoint(pin, region) {
  const ready = map && typeof map.project === 'function' && (!map.isStyleLoaded || map.isStyleLoaded());
  if (ready) {
    const point = map.project([pin.longitude, pin.latitude]);
    if (point && Number.isFinite(point.x) && Number.isFinite(point.y)) return point;
  }
  const canvas = map.getCanvas();
  const width = canvas ? canvas.clientWidth : 800;
  const height = canvas ? canvas.clientHeight : 600;
  const lngDelta = region.longitudeDelta || region.latitudeDelta;
  return {
    x: ((pin.longitude - region.longitude) / lngDelta) * width,
    y: ((region.latitude - pin.latitude) / region.latitudeDelta) * height,
  };
}

function pinStackHeight(pin) {
  return 34 + (pin.price ? 14 : 0) + 28;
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
    if (list) list.push(index);
    else buckets.set(key, [index]);
  });
  const parent = entries.map((_, index) => index);
  const find = (index) => {
    let root = index;
    while (parent[root] !== root) root = parent[root];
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
    if (a !== b) parent[b] = a;
  };
  entries.forEach((entry, index) => {
    const cx = Math.floor(entry.rect.left / cell);
    const cy = Math.floor(entry.rect.top / cell);
    for (let x = cx - 1; x <= cx + 1; x += 1) {
      for (let y = cy - 1; y <= cy + 1; y += 1) {
        const list = buckets.get(`${x}:${y}`);
        if (!list) continue;
        list.forEach((other) => {
          if (other <= index) return;
          if (rectsOverlap(entry.rect, entries[other].rect)) unite(index, other);
        });
      }
    }
  });
  const groups = new Map();
  entries.forEach((entry, index) => {
    const root = find(index);
    const group = groups.get(root);
    if (group) group.push(entry.pin);
    else groups.set(root, [entry.pin]);
  });
  return [...groups.values()];
}

function proximityGroups(entries, reach) {
  const buckets = new Map();
  entries.forEach((entry, index) => {
    const key = `${Math.floor(entry.point.x / reach)}:${Math.floor(entry.point.y / reach)}`;
    const list = buckets.get(key);
    if (list) list.push(index);
    else buckets.set(key, [index]);
  });
  const parent = entries.map((_, index) => index);
  const find = (index) => {
    let root = index;
    while (parent[root] !== root) root = parent[root];
    while (parent[index] !== root) {
      const next = parent[index];
      parent[index] = root;
      index = next;
    }
    return root;
  };
  entries.forEach((entry, index) => {
    const cx = Math.floor(entry.point.x / reach);
    const cy = Math.floor(entry.point.y / reach);
    for (let x = cx - 1; x <= cx + 1; x += 1) {
      for (let y = cy - 1; y <= cy + 1; y += 1) {
        const list = buckets.get(`${x}:${y}`);
        if (!list) continue;
        list.forEach((other) => {
          if (other <= index) return;
          const mate = entries[other].point;
          const dx = entry.point.x - mate.x;
          const dy = entry.point.y - mate.y;
          if (dx * dx + dy * dy <= reach * reach) parent[find(other)] = find(index);
        });
      }
    }
  });
  const groups = new Map();
  entries.forEach((entry, index) => {
    const root = find(index);
    const group = groups.get(root);
    if (group) group.push(entry.pin);
    else groups.set(root, [entry.pin]);
  });
  return [...groups.values()];
}

function farGroups(rows, region) {
  const canvas = map.getCanvas();
  const cell = Math.min(canvas.clientWidth, canvas.clientHeight) / FAR_CELL;
  const groups = new Map();
  rows.forEach((pin) => {
    const point = screenPoint(pin, region);
    const key = `${Math.floor(point.x / cell)}:${Math.floor(point.y / cell)}`;
    const list = groups.get(key);
    if (list) list.push(pin);
    else groups.set(key, [pin]);
  });
  return [...groups.values()];
}

function sameSpot(a, b) {
  return Math.abs(a.latitude - b.latitude) < 0.00015
    && Math.abs(a.longitude - b.longitude) < 0.00015;
}

function tailFor(index, count) {
  if (count < 2) return 'center';
  return index % 2 === 0 ? 'right' : 'left';
}

function placeGroup(group) {
  if (group.length < STACK_SIDE_BY_SIDE) {
    let y = 0;
    return group.map((pin, index) => {
      const placedPin = { ...pin, stackX: 0, stackY: y, tail: tailFor(index, group.length) };
      y += pinStackHeight(pin);
      return placedPin;
    });
  }
  const placedPins = [];
  let y = 0;
  for (let index = 0; index < group.length; index += 2) {
    const left = group[index];
    const right = group[index + 1];
    const rowHeight = Math.max(pinStackHeight(left), right ? pinStackHeight(right) : 0);
    if (!right) {
      placedPins.push({ ...left, stackX: 0, stackY: y, tail: tailFor(index, group.length) });
    } else {
      placedPins.push({ ...left, stackX: -STACK_SHIFT, stackY: y, tail: tailFor(index, group.length) });
      placedPins.push({ ...right, stackX: STACK_SHIFT, stackY: y, tail: tailFor(index + 1, group.length) });
    }
    y += rowHeight;
  }
  return placedPins;
}

function byId(a, b) {
  if (typeof a.id === 'number' && typeof b.id === 'number') return a.id - b.id;
  return String(a.id).localeCompare(String(b.id));
}

function vendorGroups(rows) {
  const cell = VENDOR_METERS / 111320;
  const parent = rows.map((_, index) => index);
  const find = (index) => {
    let root = index;
    while (parent[root] !== root) root = parent[root];
    while (parent[index] !== root) {
      const next = parent[index];
      parent[index] = root;
      index = next;
    }
    return root;
  };
  const buckets = new Map();
  rows.forEach((pin, index) => {
    const key = `${Math.floor(pin.latitude / cell)}:${Math.floor(pin.longitude / cell)}`;
    const list = buckets.get(key);
    if (list) list.push(index);
    else buckets.set(key, [index]);
  });
  rows.forEach((pin, index) => {
    const cx = Math.floor(pin.latitude / cell);
    const cy = Math.floor(pin.longitude / cell);
    for (let x = cx - 1; x <= cx + 1; x += 1) {
      for (let y = cy - 1; y <= cy + 1; y += 1) {
        const list = buckets.get(`${x}:${y}`);
        if (!list) continue;
        list.forEach((other) => {
          if (other <= index) return;
          const mate = rows[other];
          if (kmBetween(pin.latitude, pin.longitude, mate.latitude, mate.longitude) * 1000 <= VENDOR_METERS) {
            const a = find(index);
            const b = find(other);
            if (a !== b) parent[b] = a;
          }
        });
      }
    }
  });
  const groups = new Map();
  rows.forEach((pin, index) => {
    const root = find(index);
    const group = groups.get(root);
    if (group) group.push(pin);
    else groups.set(root, [pin]);
  });
  return [...groups.values()];
}

function sameVendor(rows) {
  return rows.length > 1 && vendorGroups(rows).length === 1;
}

function clusterFrom(members, final) {
  const lats = members.map((pin) => pin.latitude);
  const lngs = members.map((pin) => pin.longitude);
  return {
    id: members.map((pin) => pin.id).sort((a, b) => (a < b ? -1 : a > b ? 1 : 0)).join('-'),
    count: members.length,
    latitude: lats.reduce((sum, value) => sum + value, 0) / members.length,
    longitude: lngs.reduce((sum, value) => sum + value, 0) / members.length,
    latitudeSpan: Math.max(...lats) - Math.min(...lats),
    longitudeSpan: Math.max(...lngs) - Math.min(...lngs),
    pins: members,
    final,
  };
}

function groupPins(rows, region, openId) {
  if (!rows.length || !region || !region.latitudeDelta) return { clusters: [], singles: [] };
  if (region.latitudeDelta <= REVEAL_DELTA) {
    if (mode === 'clusters') {
      const clusters = [];
      const singles = [];
      vendorGroups(rows).forEach((members) => {
        if (members.length === 1) singles.push({ ...members[0], stackX: 0, stackY: 0, tail: 'center' });
        else clusters.push(clusterFrom(members, true));
      });
      return { clusters, singles };
    }
    const groups = [];
    [...rows].sort(byId).forEach((pin) => {
      let group = groups.find((item) => sameSpot(item, pin));
      if (!group) {
        group = { latitude: pin.latitude, longitude: pin.longitude, pins: [] };
        groups.push(group);
      }
      group.pins.push(pin);
    });
    return { clusters: [], singles: groups.flatMap((group) => placeGroup(group.pins)) };
  }
  const viewSpan = map.getBounds().getNorth() - map.getBounds().getSouth();
  const groups = mode === 'clusters'
    ? (viewSpan > FAR_SPAN
      ? farGroups(rows, region)
      : proximityGroups(rows.map((pin) => ({ pin, point: screenPoint(pin, region) })), CLUSTER_REACH))
    : overlapGroups(rows.map((pin) => ({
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
    if (!members.length) return;
    if (members.length === 1) {
      singles.push({ ...members[0], stackX: 0, stackY: 0, tail: 'center' });
      return;
    }
    clusters.push(clusterFrom(members, mode === 'clusters' && sameVendor(members)));
  });
  return { clusters, singles };
}

function pinsInView() {
  const bounds = map.getBounds();
  const region = currentRegion();
  let north = bounds.getNorth();
  let south = bounds.getSouth();
  let east = bounds.getEast();
  let west = bounds.getWest();
  if (region.latitudeDelta <= REVEAL_DELTA) {
    const height = map.getCanvas().clientHeight || 800;
    const width = map.getCanvas().clientWidth || 800;
    const latPad = (north - south) * (STACK_FETCH_PAD_PX / height);
    const lngPad = (east - west) * (STACK_FETCH_PAD_PX / width);
    north += latPad;
    south -= latPad;
    east += lngPad;
    west -= lngPad;
  } else {
    const latPad = Math.min((north - south) * 0.8, region.latitudeDelta > 0.16 ? (north - south) * 0.35 : 0.045);
    const lngPad = Math.min((east - west) * 0.8, region.latitudeDelta > 0.16 ? (east - west) * 0.35 : 0.045);
    north += latPad;
    south -= latPad;
    east += lngPad;
    west -= lngPad;
  }
  return pins.filter((pin) => pin.latitude <= north && pin.latitude >= south && pin.longitude <= east && pin.longitude >= west);
}

function fanTitle(pin) {
  return String(pin.message || '').trim() || '·';
}

function fanHtml(rows, arriving) {
  const photos = rows.filter((pin) => safeUrl(pin.image_url));
  const plain = rows.filter((pin) => !safeUrl(pin.image_url));
  const chosen = [...photos, ...plain].slice(0, 3);
  const cards = chosen.map((pin) => {
    const url = safeUrl(pin.image_url);
    if (url) return `<span class="card"><img src="${url}" alt=""></span>`;
    const letter = escapeHtml(Array.from(fanTitle(pin))[0] || '·');
    return `<span class="card"><span class="blank">${letter}</span></span>`;
  }).join('');
  const names = chosen.slice(0, 2).map((pin) => `<span class="fan-name">${escapeHtml(fanTitle(pin))}</span>`).join('');
  const hidden = rows.length - chosen.length;
  const more = hidden > 0 ? `<small class="fan-more">покажи още ${hidden}</small>` : '';
  const count = Math.max(1, Math.min(chosen.length, 3));
  return `<div class="fan-stack${arriving ? ' is-arriving' : ''}"><div class="fan fan-${count}">${cards}</div><div class="fan-caption"><div class="fan-names">${names}</div>${more}</div></div>`;
}

function pinBubbleHtml(pin) {
  const image = safeUrl(pin.image_url) ? `<img src="${safeUrl(pin.image_url)}" alt="">` : '';
  const price = pin.price ? `<small class="pair"><i>${escapeHtml(pin.price)}</i></small>` : '';
  const tailClass = pin.tail === 'right' || pin.tail === 'left' ? ` tail-${pin.tail}` : '';
  const selectedClass = selected && selected.id === pin.id ? ' is-selected' : '';
  return `<div class="bubble-wrap"><div class="bubble-card${tailClass}${selectedClass}"><div class="bubble">${image}<div class="meta"><span>${escapeHtml(pin.message)}</span>${price}</div></div><div class="tail"></div></div></div>`;
}

function rememberPinSpots(items) {
  const next = new Map();
  items.singles.forEach((pin) => next.set(pin.id, [pin.longitude, pin.latitude]));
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
  const limit = Math.max(region.latitudeDelta || 0, region.longitudeDelta || 0, 0.02);
  return Math.abs(from[0] - to[0]) < limit && Math.abs(from[1] - to[1]) < limit;
}

function runSlides(gen, jobs) {
  const start = performance.now();
  const step = (now) => {
    if (gen !== slideGen) return;
    const t = Math.min(1, (now - start) / SLIDE_MS);
    const eased = 1 - (1 - t) ** 3;
    jobs.forEach((job) => {
      const element = job.marker.getElement();
      if (!element || !element.isConnected) return;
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
      if (!job.ghost) return;
      job.marker.remove();
      markers = markers.filter((marker) => marker !== job.marker);
      if (job.fan) fans.add(job.fan);
    });
    fans.forEach((fan) => {
      const stack = fan.querySelector('.is-arriving');
      if (stack) stack.classList.remove('is-arriving');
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
  return Math.max(0, Math.min(18, Math.log2((156543.03392 * Math.max(cos, 0.01)) / metersPerPixel)));
}

function showBounds(region) {
  placed = true;
  map.easeTo({
    center: [region.longitude, region.latitude],
    zoom: zoomForDelta(region.latitude, region.latitudeDelta),
    pitch: 0,
    bearing: 0,
    duration: 700,
  });
}

function markerElement(html, onClick) {
  const element = document.createElement('div');
  element.className = 'kostaa-icon';
  element.innerHTML = html;
  element.addEventListener('click', (event) => {
    event.stopPropagation();
    onClick();
  });
  return element;
}

function fitBubblePhoto(element) {
  const image = element.querySelector('.bubble img');
  const meta = element.querySelector('.bubble .meta');
  if (!image || !meta) return;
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

function openOffer(pin) {
  const url = https(pin.cta_url);
  if (url) window.open(url, '_top');
}

let lastItems = { clusters: [], singles: [] };

function drawMarkers() {
  slideGen += 1;
  const gen = slideGen;
  markers.forEach((marker) => marker.remove());
  markers = [];
  const previous = pinSpot;
  const region = currentRegion();
  const items = groupPins(pinsInView(), region, selected ? selected.id : 0);
  lastItems = items;
  const canSlide = previous.size > 0 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const jobs = [];

  items.clusters.forEach((cluster) => {
    const center = [cluster.longitude, cluster.latitude];
    const incoming = canSlide && cluster.pins.some((pin) => {
      const from = previous.get(pin.id);
      return from && spotMoved(from, center) && spotNear(from, center);
    });
    const element = markerElement(fanHtml(cluster.pins, incoming), () => {
      if (cluster.final) openCluster(cluster);
      else showBounds(zoomRegion(currentRegion(), cluster));
    });
    if (incoming) element.style.pointerEvents = 'none';
    const marker = new maplibregl.Marker({ element, anchor: 'center' }).setLngLat(center).addTo(map);
    marker.getElement().style.zIndex = '700';
    markers.push(marker);
    if (!incoming) return;
    cluster.pins.forEach((pin) => {
      const from = previous.get(pin.id);
      if (!from || !spotMoved(from, center) || !spotNear(from, center)) return;
      const ghost = markerElement(pinBubbleHtml(pin), () => {});
      ghost.style.pointerEvents = 'none';
      const ghostMarker = new maplibregl.Marker({ element: ghost, anchor: 'bottom' }).setLngLat(from).addTo(map);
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
    const element = markerElement(pinBubbleHtml(pin), () => openEvent(pin));
    const marker = new maplibregl.Marker({
      element,
      anchor: 'bottom',
      offset: [pin.stackX || 0, -(pin.stackY || 0)],
    }).setLngLat(slide ? from : to).addTo(map);
    fitBubblePhoto(element);
    const sparked = selected && selected.id === pin.id;
    marker.getElement().style.zIndex = String((sparked ? 4000 : 0) + 1000 + (pin.stackY || 0) + (pin.stackX > 0 ? 1 : 0));
    markers.push(marker);
    if (slide) jobs.push({ marker, from, to, ghost: false });
  });

  pinSpot = rememberPinSpots(items);
  if (jobs.length) runSlides(gen, jobs);
  drawEdges();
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
      if (dist >= 46 || dist === 0) continue;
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
  const edgeRoot = document.getElementById('edges');
  edgeRoot.replaceChildren();
  const region = currentRegion();
  if (!placed || region.latitudeDelta <= REVEAL_DELTA || region.latitudeDelta > 0.16) return;
  const canvas = map.getCanvas();
  const width = canvas.clientWidth;
  const height = canvas.clientHeight;
  if (width < 20 || height < 20) return;
  const pad = width > 800
    ? { top: 72, right: 72, bottom: 110, left: 72 }
    : { top: 64, right: 36, bottom: 120, left: 36 };
  const chips = [];
  lastItems.clusters.forEach((cluster) => {
    const point = map.project([cluster.longitude, cluster.latitude]);
    if (!point || !Number.isFinite(point.x) || !Number.isFinite(point.y)) return;
    const inside = point.x >= pad.left && point.x <= width - pad.right && point.y >= pad.top && point.y <= height - pad.bottom;
    if (inside) return;
    const dx = point.x - width / 2;
    const dy = point.y - height / 2;
    if (Math.abs(dx) > width * 1.45 || Math.abs(dy) > height * 1.45) return;
    const cx = width / 2;
    const cy = height / 2;
    const scaleX = dx === 0 ? Infinity : ((dx > 0 ? width - pad.right : pad.left) - cx) / dx;
    const scaleY = dy === 0 ? Infinity : ((dy > 0 ? height - pad.bottom : pad.top) - cy) / dy;
    const scale = Math.min(scaleX, scaleY);
    if (!Number.isFinite(scale) || scale <= 0 || scale >= 1) return;
    chips.push({ cluster, left: cx + dx * scale, top: cy + dy * scale, angle: Math.atan2(dy, dx) });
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
    if (Math.cos(chip.angle) > 0.35) button.append(label, arrow);
    else button.append(arrow, label);
    button.addEventListener('click', () => {
      if (chip.cluster.final) openCluster(chip.cluster);
      else showBounds(zoomRegion(currentRegion(), chip.cluster));
    });
    edgeRoot.append(button);
  });
}

function frameMap(west, south, east, north, duration) {
  placed = true;
  map.fitBounds([[west, south], [east, north]], {
    pitch: 0,
    bearing: 0,
    maxZoom: 17,
    duration: duration ?? 700,
    padding: 48,
  });
}

function showCity(latitude, longitude, duration) {
  const size = CITY_SPAN;
  frameMap(longitude - size / 2, latitude - size / 2, longitude + size / 2, latitude + size / 2, duration ?? 900);
}

function focusPin(pin) {
  selected = pin;
  const span = 0.006;
  frameMap(pin.longitude - span / 2, pin.latitude - span / 2, pin.longitude + span / 2, pin.latitude + span / 2, 850);
}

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
  button.addEventListener('click', () => {
    citiesModal.hidden = true;
    nearbyEl.hidden = true;
    document.getElementById('sheet').hidden = true;
    showCity(city.latitude, city.longitude);
  });
  return button;
}

const pillButtons = [];
const moreCities = document.getElementById('open-cities');
FEATURED.forEach((name) => {
  const city = CITIES.find((item) => item.name === name);
  const button = cityButton(city, 'city-pill');
  pillButtons.push({ button, city });
  moreCities.before(button);
});

function applyCities(rows) {
  if (!Array.isArray(rows)) return;
  rows.forEach((city) => cityCounts.set(city.name, Number(city.count) || 0));
  pillButtons.forEach(({ button, city }) => paintCityButton(button, city));
  if (!citiesModal.hidden) renderCityChoices();
}

function renderCityChoices() {
  const list = document.getElementById('city-list');
  const needle = document.getElementById('city-search').value.trim().toLowerCase();
  const rows = CITIES.filter((city) => {
    if (!needle) return true;
    return city.name.toLowerCase().includes(needle) || (city.find || '').includes(needle);
  });
  list.replaceChildren(...rows.map((city) => cityButton(city, 'city-choice')));
  document.getElementById('city-empty').hidden = rows.length > 0;
}

function openCities() {
  nearbyEl.hidden = true;
  document.getElementById('sheet').hidden = true;
  document.getElementById('city-search').value = '';
  renderCityChoices();
  citiesModal.hidden = false;
  document.getElementById('city-search').focus();
}

function closeListMenu() {
  document.getElementById('list-menu').hidden = true;
  listMenuPin = null;
}

function renderNearbyList() {
  closeListMenu();
  const list = document.getElementById('nearby-list');
  const note = document.getElementById('nearby-status');
  const kilometers = Number(document.getElementById('radius').value);
  list.replaceChildren();
  nearbyRows.forEach((pin) => {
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
    const meta = document.createElement('small');
    meta.textContent = pin.price ? `${formatDistance(pin.km)} · ${pin.price}` : formatDistance(pin.km);
    copy.append(meta);
    button.append(copy);
    button.addEventListener('click', () => {
      closeListMenu();
      nearbyEl.hidden = true;
      focusPin(pin);
      openEvent(pin);
    });
    item.append(button);
    if (https(pin.cta_url)) {
      const more = document.createElement('button');
      more.type = 'button';
      more.className = 'more-dots';
      more.textContent = '⋯';
      more.setAttribute('aria-label', 'Още');
      more.addEventListener('click', (event) => {
        event.stopPropagation();
        const menu = document.getElementById('list-menu');
        if (listMenuPin && listMenuPin.id === pin.id && !menu.hidden) {
          closeListMenu();
          return;
        }
        listMenuPin = pin;
        menu.hidden = false;
        const rect = more.getBoundingClientRect();
        menu.style.top = `${rect.bottom + 6}px`;
        menu.style.left = `${Math.max(8, rect.right - 148)}px`;
      });
      item.append(more);
    }
    list.append(item);
  });
  note.textContent = nearbyRows.length ? '' : `Няма нищо в радиус от ${kilometers} км.`;
}

function loadNearby(kilometers) {
  if (!listCenter) return;
  nearbyRows = pins
    .map((pin) => ({ ...pin, km: kmBetween(listCenter.lat, listCenter.lng, pin.latitude, pin.longitude) }))
    .filter((pin) => pin.km <= kilometers + 0.05)
    .sort((a, b) => a.km - b.km);
  renderNearbyList();
}

function boxAround(latitude, longitude, kilometers) {
  const latitudeDelta = (kilometers * 2) / 111.32;
  const cosine = Math.cos(latitude * Math.PI / 180);
  const longitudeDelta = latitudeDelta / Math.max(0.2, Math.abs(cosine));
  return {
    north: latitude + latitudeDelta / 2,
    south: latitude - latitudeDelta / 2,
    east: longitude + longitudeDelta / 2,
    west: longitude - longitudeDelta / 2,
  };
}

function openNearby() {
  listCenter = map.getCenter();
  citiesModal.hidden = true;
  document.getElementById('sheet').hidden = true;
  nearbyEl.hidden = false;
  const kilometers = Number(document.getElementById('radius').value);
  loadView(boxAround(listCenter.lat, listCenter.lng, kilometers)).then(() => loadNearby(kilometers));
}

document.getElementById('open-pins').addEventListener('click', openNearby);
document.getElementById('open-list').addEventListener('click', openNearby);
document.getElementById('nearby-close').addEventListener('click', () => { nearbyEl.hidden = true; });
document.getElementById('open-cities').addEventListener('click', openCities);
document.getElementById('open-cities-mobile').addEventListener('click', openCities);
document.getElementById('cities-close').addEventListener('click', () => { citiesModal.hidden = true; });
document.getElementById('city-search').addEventListener('input', renderCityChoices);
document.getElementById('radius').addEventListener('input', (event) => {
  document.getElementById('radius-label').innerHTML = `<b>${event.target.value} км</b>`;
});
document.getElementById('radius').addEventListener('change', (event) => {
  const kilometers = Number(event.target.value);
  if (!listCenter) return;
  loadView(boxAround(listCenter.lat, listCenter.lng, kilometers)).then(() => loadNearby(kilometers));
});
document.getElementById('list-menu').addEventListener('click', (event) => {
  const button = event.target.closest('button');
  const pin = listMenuPin;
  if (!button || !pin || button.dataset.act !== 'open') return;
  closeListMenu();
  openOffer(pin);
});
document.getElementById('nearby-list').addEventListener('scroll', closeListMenu);
document.addEventListener('click', (event) => {
  const menu = document.getElementById('list-menu');
  if (menu.hidden || menu.contains(event.target) || event.target.closest('.more-dots')) return;
  closeListMenu();
});
document.addEventListener('keydown', (event) => {
  if (event.key !== 'Escape') return;
  closeListMenu();
  nearbyEl.hidden = true;
  citiesModal.hidden = true;
  document.getElementById('sheet').hidden = true;
});

const sheet = document.getElementById('sheet');

function fillBuy(link, pin) {
  const url = https(pin.cta_url);
  link.hidden = url === '';
  if (!url) return;
  link.href = url;
  link.textContent = pin.cta_label || 'Купи';
}

function openEvent(pin) {
  selected = pin;
  nearbyEl.hidden = true;
  citiesModal.hidden = true;
  document.getElementById('sheet-title').textContent = pin.message || 'Пин';
  document.getElementById('sheet-list').hidden = true;
  const one = document.getElementById('sheet-one');
  one.hidden = false;
  const photo = document.getElementById('sheet-photo');
  const image = https(pin.image_url);
  photo.hidden = image === '';
  if (image) photo.src = image;
  else photo.removeAttribute('src');
  const name = document.getElementById('sheet-name');
  name.hidden = true;
  name.textContent = '';
  const price = document.getElementById('sheet-price');
  price.hidden = !pin.price;
  price.textContent = pin.price || '';
  const summary = document.getElementById('sheet-summary');
  summary.hidden = !pin.summary;
  summary.textContent = pin.summary || '';
  fillBuy(document.getElementById('sheet-cta'), pin);
  sheet.hidden = false;
}

function offerRow(pin) {
  const item = document.createElement('li');
  if (safeUrl(pin.image_url)) {
    const image = document.createElement('img');
    image.src = pin.image_url;
    image.alt = '';
    item.append(image);
  }
  const copy = document.createElement('span');
  copy.style.minWidth = '0';
  copy.style.flex = '1';
  const message = document.createElement('strong');
  message.textContent = pin.message || '';
  copy.append(message);
  if (pin.price) {
    const price = document.createElement('small');
    price.className = 'price';
    price.textContent = pin.price;
    copy.append(price);
  }
  item.append(copy);
  if (https(pin.cta_url)) {
    const buy = document.createElement('a');
    buy.className = 'buy';
    buy.target = '_top';
    fillBuy(buy, pin);
    item.append(buy);
  }
  return item;
}

function openCluster(cluster) {
  selected = null;
  nearbyEl.hidden = true;
  citiesModal.hidden = true;
  document.getElementById('sheet-title').textContent = 'Оферти';
  document.getElementById('sheet-one').hidden = true;
  const list = document.getElementById('sheet-list');
  list.hidden = false;
  list.replaceChildren(...cluster.pins.slice().sort(byId).map(offerRow));
  sheet.hidden = false;
}

document.getElementById('sheet-close').addEventListener('click', () => { sheet.hidden = true; });

function asPin(item) {
  const raw = String(item.id ?? '');
  const action = item.call_to_action || {};
  return {
    id: /^-?\d+$/.test(raw) ? Number(raw) : raw,
    message: item.title || '',
    image_url: item.image || '',
    latitude: Number(item.latitude),
    longitude: Number(item.longitude),
    price: item.price || '',
    summary: item.summary || '',
    cta_label: action.label || '',
    cta_url: action.url || '',
  };
}

const itemsUrl = root.dataset.items || '';
const loadedBoxes = [];
let loadGen = 0;

function containsBox(outer, inner) {
  return inner.north <= outer.north + 0.00001
    && inner.south >= outer.south - 0.00001
    && inner.east <= outer.east + 0.00001
    && inner.west >= outer.west - 0.00001;
}

function viewBox() {
  const bounds = map.getBounds();
  const north = bounds.getNorth();
  const south = bounds.getSouth();
  const east = bounds.getEast();
  const west = bounds.getWest();
  const latPad = Math.min((north - south) * 0.6, 0.05);
  const lngPad = Math.min((east - west) * 0.6, 0.05);
  return {
    north: north + latPad,
    south: south - latPad,
    east: east + lngPad,
    west: west - lngPad,
  };
}

function mergePins(incoming) {
  const byId = new Map(pins.map((pin) => [pin.id, pin]));
  incoming.forEach((pin) => byId.set(pin.id, pin));
  pins = [...byId.values()];
}

function loadView(box) {
  if (!itemsUrl || !placed) return Promise.resolve();
  const wanted = box || viewBox();
  if (loadedBoxes.some((have) => containsBox(have, wanted))) {
    if (pins.length) say('');
    drawMarkers();
    return Promise.resolve();
  }
  const gen = ++loadGen;
  const url = new URL(itemsUrl, window.location.origin);
  url.searchParams.set('north', String(wanted.north));
  url.searchParams.set('south', String(wanted.south));
  url.searchParams.set('east', String(wanted.east));
  url.searchParams.set('west', String(wanted.west));
  return fetch(url)
    .then(async (response) => {
      const body = await response.json().catch(() => ({}));
      if (!response.ok) throw new Error(body.message || 'Точките не се заредиха.');
      if (gen !== loadGen) return;
      mergePins((body.items || []).map(asPin).filter((pin) => Number.isFinite(pin.latitude) && Number.isFinite(pin.longitude)));
      applyCities(body.cities);
      loadedBoxes.push(wanted);
      say(pins.length ? '' : 'Няма точки.');
      drawMarkers();
    })
    .catch((error) => {
      if (gen === loadGen) say((!(error instanceof TypeError) && error.message) || 'Точките не се заредиха.');
    });
}

map.on('style.load', soften);
map.on('move', () => { if (placed && pins.length) drawEdges(); });
map.on('moveend', () => { if (placed) loadView(); });
map.on('load', () => {
  placed = true;
  if (root.dataset.error) {
    say(root.dataset.error);
    return;
  }
  if (!itemsUrl) {
    say('Липсва адрес към JSON.');
    return;
  }
  say('Зареждаме точките…');
  showCity(startCity.latitude, startCity.longitude, 0);
  loadView();
});
