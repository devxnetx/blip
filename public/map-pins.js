// Shared by the map and the embed: where a group of pins is drawn, and which pins need redrawing.
window.KostaaPins = (() => {
  // A group points at the real place of one of its pins: the busiest one, or the one nearest to the middle.
  // The average of the places is often a spot with nothing on it.
  function groupPlace(members, busiest) {
    const lats = members.map((pin) => pin.latitude);
    const lngs = members.map((pin) => pin.longitude);
    const south = Math.min(...lats);
    const north = Math.max(...lats);
    const west = Math.min(...lngs);
    const east = Math.max(...lngs);
    const meanLat = lats.reduce((sum, value) => sum + value, 0) / members.length;
    const meanLng = lngs.reduce((sum, value) => sum + value, 0) / members.length;
    const narrow = Math.cos(meanLat * Math.PI / 180);
    const away = (pin) => Math.hypot(pin.latitude - meanLat, (pin.longitude - meanLng) * narrow);
    const lead = members.includes(busiest) ? busiest : members.reduce((best, pin) => {
      const gap = away(pin) - away(best);
      return gap < -1e-9 || (Math.abs(gap) <= 1e-9 && String(pin.id) < String(best.id)) ? pin : best;
    });

    return {
      lead,
      latitude: lead.latitude,
      longitude: lead.longitude,
      middleLatitude: (south + north) / 2,
      middleLongitude: (west + east) / 2,
      latitudeSpan: north - south,
      longitudeSpan: east - west,
    };
  }

  const GROUP_HALF = 80;
  const GROUP_HEIGHT = 112;
  const CARD_HALF = 120;
  const GAP = 8;
  const SAME_TOWN = 22;

  // Joins the cards that would cover each other. Each group forms around its busiest place and takes only
  // the pins that its own card would cover, so a row of cities does not chain into one group.
  function groupOverlapping(rows, map) {
    const spots = rows.map((pin) => {
      const { x, y } = map.project([pin.longitude, pin.latitude]);
      return { pin, x, y, same: 0, near: 0 };
    });
    const touch = (a, b, width) => Math.abs(a.x - b.x) < width + GAP && Math.abs(a.y - b.y) < GROUP_HEIGHT + GAP;
    const gap = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
    spots.forEach((a, index) => {
      for (let other = index + 1; other < spots.length; other += 1) {
        if (touch(a, spots[other], GROUP_HALF * 2)) {
          a.near += 1;
          spots[other].near += 1;
          if (gap(a, spots[other]) < SAME_TOWN) {
            a.same += 1;
            spots[other].same += 1;
          }
        }
      }
    });

    const nearest = (spot, groups, width) => groups.reduce((best, group) => (
      group.spot !== spot && touch(spot, group.spot, width) && (!best || gap(spot, group.spot) < gap(spot, best.spot))
        ? group
        : best
    ), null);
    const order = [...spots].sort((a, b) => b.same - a.same || b.near - a.near || (a.pin.id < b.pin.id ? -1 : 1));
    const groups = [];
    const rest = [];
    order.forEach((spot) => {
      if (nearest(spot, groups, GROUP_HALF * 2)) {
        rest.push(spot);
      } else {
        groups.push({ spot, pins: [spot.pin] });
      }
    });
    rest.forEach((spot) => nearest(spot, groups, GROUP_HALF * 2).pins.push(spot.pin));

    // A pin left on its own gets the full card, which is wider than a group.
    const kept = [];
    groups.sort((a, b) => b.pins.length - a.pins.length).forEach((group) => {
      const wide = group.pins.length === 1;
      const home = wide ? kept.find((other) => touch(
        group.spot,
        other.spot,
        CARD_HALF + (other.pins.length === 1 ? CARD_HALF : GROUP_HALF),
      )) : null;
      if (home) {
        home.pins.push(group.spot.pin);
      } else {
        kept.push(group);
      }
    });
    return kept.map((group) => ({ lead: group.spot.pin, pins: group.pins }));
  }

  // Opening a group shows all its pins. A group as wide as the screen zooms in on its own place instead.
  function groupView(region, cluster) {
    const ratio = region && region.longitudeDelta && region.latitudeDelta
      ? region.longitudeDelta / region.latitudeDelta
      : 1;
    // currentRegion counts twice the height that is really on screen, so the spans are doubled too.
    const fits = Math.max(cluster.latitudeSpan * 2 * 1.5, (cluster.longitudeSpan * 2 * 1.3) / ratio, 0.004);
    const limit = region && region.latitudeDelta ? region.latitudeDelta * 0.4 : Infinity;
    const wide = fits > limit;
    const latitudeDelta = wide ? limit : fits;

    return {
      latitude: wide ? cluster.latitude : cluster.middleLatitude,
      longitude: wide ? cluster.longitude : cluster.middleLongitude,
      latitudeDelta,
      longitudeDelta: latitudeDelta * ratio,
    };
  }

  // One small dot for each place inside the groups. Places that would touch on screen share a dot.
  function groupDots(clusters, map) {
    const canvas = map.getCanvas();
    const width = canvas.clientWidth;
    const height = canvas.clientHeight;
    const taken = new Set();
    const dots = [];
    const cell = ({ x, y }) => `${Math.round(x / 9)}:${Math.round(y / 9)}`;
    clusters.forEach((cluster) => taken.add(cell(map.project([cluster.longitude, cluster.latitude]))));
    clusters.forEach((cluster) => cluster.pins.forEach((pin) => {
      const spot = map.project([pin.longitude, pin.latitude]);
      if (spot.x < -width || spot.x > width * 2 || spot.y < -height || spot.y > height * 2) {
        return;
      }
      const key = cell(spot);
      if (taken.has(key)) {
        return;
      }
      taken.add(key);
      dots.push({
        key: `dot:${pin.id}`,
        html: '<span class="pin-dot"></span>',
        latitude: pin.latitude,
        longitude: pin.longitude,
        anchor: 'center',
        zIndex: 600,
        still: true,
      });
    }));
    return dots;
  }

  // Keeps every pin that did not change, so photos do not flicker and the map stays quick.
  // Photos match the height of their text. All heights are read before any size is written,
  // so a full screen of new pins costs one layout and not one for each pin.
  function fitPhotos(elements) {
    const rows = elements
      .map((element) => ({
        image: element.querySelector('.bubble img'),
        meta: element.querySelector('.bubble .meta'),
      }))
      .filter(({ image, meta }) => image && meta);
    if (!rows.length) {
      return;
    }
    const apply = () => {
      const heights = rows.map(({ meta }) => meta.offsetHeight);
      rows.forEach(({ image }, index) => {
        if (heights[index] > 0) {
          image.style.width = `${heights[index]}px`;
          image.style.height = `${heights[index]}px`;
        }
      });
    };
    apply();
    if (document.fonts && document.fonts.status !== 'loaded') {
      document.fonts.ready.then(apply).catch(() => {});
    }
  }

  function createLayer(map) {
    let shown = new Map();

    function build(spec, element) {
      const [x, y] = spec.offset || [0, 0];
      const marker = new maplibregl.Marker({ element, anchor: spec.anchor, offset: [x, y] })
        .setLngLat([spec.longitude, spec.latitude])
        .addTo(map);
      const entry = { marker, element, look: '', spec };
      if (spec.still) {
        element.style.pointerEvents = 'none';
      } else {
        element.addEventListener('click', (event) => {
          event.stopPropagation();
          entry.spec.onClick();
        });
      }
      return entry;
    }

    return {
      draw(specs) {
        const next = new Map();
        const added = [];
        specs.forEach((spec) => {
          const look = [spec.html, spec.latitude, spec.longitude, spec.offset || ''].join('|');
          let entry = shown.get(spec.key);
          if (entry && entry.look === look) {
            entry.spec = spec;
          } else {
            const element = document.createElement('div');
            element.className = entry ? 'kostaa-icon' : 'kostaa-icon is-new';
            element.innerHTML = spec.html;
            entry = build(spec, element);
            entry.look = look;
            added.push(element);
          }
          entry.element.style.zIndex = String(spec.zIndex);
          next.set(spec.key, entry);
        });
        shown.forEach((entry, key) => {
          if (next.get(key) !== entry) {
            entry.marker.remove();
          }
        });
        shown = next;
        fitPhotos(added);
      },
      element(key) {
        const entry = shown.get(key);
        return entry ? entry.element : null;
      },
    };
  }

  // Runs at most once per wait, and always once more after the last call.
  function throttle(run, wait) {
    let timer = 0;
    let last = 0;
    return () => {
      if (timer) {
        return;
      }
      timer = window.setTimeout(() => {
        timer = 0;
        last = Date.now();
        run();
      }, Math.max(0, wait - (Date.now() - last)));
    };
  }

  function perFrame(run) {
    let frame = 0;
    return () => {
      if (!frame) {
        frame = requestAnimationFrame(() => {
          frame = 0;
          run();
        });
      }
    };
  }

  return { fitPhotos, groupOverlapping, groupPlace, groupView, groupDots, createLayer, throttle, perFrame };
})();
