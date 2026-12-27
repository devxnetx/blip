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
  const RADIUS = 56;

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

  function mergeLevel(nodes, reach) {
    const cells = new Map();
    const cellOf = (value) => Math.floor(value / reach);
    nodes.forEach((node) => {
      const key = `${cellOf(node.x)}:${cellOf(node.y)}`;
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
      const column = cellOf(node.x);
      const row = cellOf(node.y);
      for (let x = column - 1; x <= column + 1; x += 1) {
        for (let y = row - 1; y <= row + 1; y += 1) {
          (cells.get(`${x}:${y}`) || []).forEach((other) => {
            if (!taken.has(other) && Math.hypot(other.x - node.x, other.y - node.y) < reach) {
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
    const radius = options.radius || RADIUS;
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
      nodes = mergeLevel(nodes, radius / (WORLD * 2 ** (level / STEP)));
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
          if (this.owner(next, node.id).pins.length < node.pins.length) {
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

  return { STEP, MIN_LEVEL, MAX_LEVEL, RADIUS, build, levelFor, cover };
})();
