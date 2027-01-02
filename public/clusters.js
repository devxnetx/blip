// Groups pins into one fixed tree. It is worked out once, when the pins change. After that a zoom level
// is only looked up, and dragging the map changes nothing, so no pin can blink.
//
// blip-app/src/cluster.js holds the same functions for the phone app. Change both together.
globalThis.KostaaClusters = (() => {
  const WORLD = 512;
  // Two levels for each zoom number, so a big stack opens in small steps.
  const STEP = 2;
  const MIN_LEVEL = 4 * STEP;
  const MAX_LEVEL = 18 * STEP;
  // The room that one card and its two lines of text need, in pixels.
  const WIDTH = 94;
  const HEIGHT = 104;

  function mercator(latitude, longitude) {
    const limited = Math.max(-85, Math.min(85, latitude));
    const sine = Math.sin((limited * Math.PI) / 180);
    return {
      x: longitude / 360 + 0.5,
      y: 0.5 - (0.25 * Math.log((1 + sine) / (1 - sine))) / Math.PI,
    };
  }

  // The bigger group goes first and keeps its place. Equal ones go by id, so the same pins always give the same tree.
  function byWeight(a, b) {
    return b.pins.length - a.pins.length || a.id - b.id;
  }

  function mergeLevel(nodes, wide, tall) {
    const cells = new Map();
    const columnOf = (value) => Math.floor(value / wide);
    const rowOf = (value) => Math.floor(value / tall);
    nodes.forEach((node) => {
      const key = `${columnOf(node.x)}:${rowOf(node.y)}`;
      const cell = cells.get(key);
      if (cell) {
        cell.push(node);
      } else {
        cells.set(key, [node]);
      }
    });

    const taken = new Set();
    const merged = [];
    [...nodes].sort(byWeight).forEach((node) => {
      if (taken.has(node)) {
        return;
      }
      taken.add(node);
      const near = [];
      const column = columnOf(node.x);
      const row = rowOf(node.y);
      for (let x = column - 1; x <= column + 1; x += 1) {
        for (let y = row - 1; y <= row + 1; y += 1) {
          (cells.get(`${x}:${y}`) || []).forEach((other) => {
            if (!taken.has(other) && Math.abs(other.x - node.x) < wide && Math.abs(other.y - node.y) < tall) {
              taken.add(other);
              near.push(other);
            }
          });
        }
      }
      // A group that did not grow stays the same object, so nothing about it is drawn again.
      merged.push(near.length === 0 ? node : {
        id: node.id,
        latitude: node.latitude,
        longitude: node.longitude,
        x: node.x,
        y: node.y,
        pins: near.sort(byWeight).reduce((all, other) => all.concat(other.pins), node.pins),
      });
    });
    return merged;
  }

  function build(pins, options = {}) {
    const { width = WIDTH, height = HEIGHT } = options;
    let nodes = pins
      .filter((pin) => Number.isFinite(pin.latitude) && Number.isFinite(pin.longitude))
      .map((pin) => ({
        id: pin.id,
        latitude: pin.latitude,
        longitude: pin.longitude,
        ...mercator(pin.latitude, pin.longitude),
        pins: [pin],
      }));
    const levels = [];
    for (let level = MAX_LEVEL; level >= MIN_LEVEL; level -= 1) {
      const scale = WORLD * 2 ** (level / STEP);
      nodes = mergeLevel(nodes, width / scale, height / scale);
      levels[level] = nodes;
    }
    const owners = [];

    return {
      nodes: (level) => levels[level],
      // Which group a pin belongs to at a level.
      owner(level, pinId) {
        if (!owners[level]) {
          owners[level] = new Map();
          levels[level].forEach((node) => node.pins.forEach((pin) => owners[level].set(pin.id, node)));
        }
        return owners[level].get(pinId) || null;
      },
      // The first closer level where the group comes apart. Null for events at one address, which never do.
      splitLevel(level, node) {
        for (let next = level + 1; next <= MAX_LEVEL; next += 1) {
          const owner = this.owner(next, node.id);
          // The pins can change between the tap and this answer. A group that is gone opens nothing.
          if (!owner) {
            return null;
          }
          if (owner.pins.length < node.pins.length) {
            return next;
          }
        }
        return null;
      },
    };
  }

  // Fingers rest near the edge of a level. The small margin stops the groups from flipping back and forth there.
  function levelFor(zoom, current) {
    const limit = (value) => Math.max(MIN_LEVEL, Math.min(MAX_LEVEL, value));
    const plain = limit(Math.floor(zoom * STEP));
    if (current == null || plain === current) {
      return plain;
    }
    if (plain === current - 1 && zoom * STEP > current - 0.16) {
      return current;
    }
    return plain;
  }

  // The cards on top of a stack: photos first, then the soonest.
  function cover(node, limit = 3) {
    const time = (pin) => Date.parse(pin.starts_at || pin.created_at) || 0;
    return [...node.pins]
      .sort((a, b) => Number(Boolean(b.image_url)) - Number(Boolean(a.image_url)) || time(a) - time(b) || a.id - b.id)
      .slice(0, limit);
  }

  // The words under a card: one name on two lines, or two names and how many more there are.
  function caption(node, first = null, [one, many] = ['събитие', 'събития']) {
    const pins = cover(node, node.pins.length);
    const names = [];
    const starts = new Set();
    const all = [...(first ? [first] : []), ...pins].map((pin) => String(pin.message || '').trim()).filter(Boolean);
    // Only the start of a name fits, so two that start alike would look like a mistake.
    all.forEach((name) => {
      const start = name.toLowerCase().slice(0, 12);
      if (names.length < 2 && !starts.has(start)) {
        starts.add(start);
        names.push(name);
      }
    });
    const more = node.pins.length - names.length;
    return { names, more: node.pins.length > 1 && more > 0 ? `+ още ${more} ${more === 1 ? one : many}` : '' };
  }

  // Dates of one event, like the films of a festival, share one card: the first date that is shown.
  // „dates“ is the number of them, and the card has the name that they share.
  function oneOfSeries(pins, keepId = null) {
    const at = (pin) => Date.parse(pin.starts_at || pin.created_at) || 0;
    const series = new Map();
    pins.forEach((pin) => {
      if (pin.series) {
        series.set(pin.series, [...(series.get(pin.series) || []), pin]);
      }
    });
    const lead = new Map();
    series.forEach((dates, key) => {
      const first = dates.find((pin) => pin.id === keepId) || [...dates].sort((a, b) => at(a) - at(b) || a.id - b.id)[0];
      lead.set(key, dates.length === 1 ? first : { ...first, message: first.series_name || first.message, dates: dates.length });
    });
    return pins
      .filter((pin) => !pin.series || lead.get(pin.series).id === pin.id)
      .map((pin) => (pin.series ? lead.get(pin.series) : pin));
  }

  return { oneOfSeries, STEP, MIN_LEVEL, MAX_LEVEL, WIDTH, HEIGHT, build, levelFor, cover, caption };
})();
