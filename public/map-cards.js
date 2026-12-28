// Draws the pins as photo cards. The grouping comes from clusters.js and changes only when the zoom
// crosses into another level. A card that stays is never rebuilt, and a stack that opens sends its cards
// out from the place where they were.
globalThis.KostaaCards = (() => {
  const OPEN_MS = 260;
  const CLOSE_MS = 180;
  const EASE = 'cubic-bezier(0.2, 0.8, 0.2, 1)';
  const MONTHS = ['яну', 'фев', 'мар', 'апр', 'май', 'юни', 'юли', 'авг', 'сеп', 'окт', 'ное', 'дек'];
  const still = window.matchMedia('(prefers-reduced-motion: reduce)');

  const photoOf = (pin) => {
    const url = pin.thumb_url || pin.image_url;
    return typeof url === 'string' && /^https?:\/\//i.test(url) ? url : '';
  };

  function sofiaDay(iso) {
    const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Sofia', day: 'numeric', month: 'numeric' })
      .formatToParts(new Date(iso));
    const read = (type) => Number(parts.find((part) => part.type === type)?.value);
    return { day: read('day'), month: MONTHS[read('month') - 1] || '' };
  }

  // A photo, or the date of an event without one, or the words of a note.
  function fillCard(card, pin) {
    const url = photoOf(pin);
    if (url) {
      const image = document.createElement('img');
      image.alt = '';
      image.decoding = 'async';
      image.draggable = false;
      // A small photo that is not there gives way to the full one, and a missing full one to the words.
      image.addEventListener('error', () => {
        if (pin.image_url && image.src !== pin.image_url) {
          image.src = pin.image_url;
        } else if (image.isConnected) {
          fillCard(card, { ...pin, thumb_url: '', image_url: '' });
        }
      });
      image.src = url;
      card.replaceChildren(image);
      card.className = 'card';
      return;
    }
    if (pin.starts_at && Number.isFinite(Date.parse(pin.starts_at))) {
      const { day, month } = sofiaDay(pin.starts_at);
      const number = document.createElement('b');
      number.textContent = String(day);
      const name = document.createElement('small');
      name.textContent = month;
      card.replaceChildren(number, name);
      card.className = 'card is-date';
      return;
    }
    const words = document.createElement('span');
    words.textContent = pin.message || '';
    card.replaceChildren(words);
    card.className = 'card is-note';
  }

  function create(map, { onPress, nouns }) {
    let tree = null;
    let level = null;
    let known = '';
    let selectedId = null;
    let shown = new Map();

    function paint(entry) {
      const { node, spot, stack, words } = entry;
      const holds = selectedId != null && node.pins.some((pin) => pin.id === selectedId);
      let cards = KostaaClusters.cover(node);
      if (holds && !cards.some((pin) => pin.id === selectedId)) {
        cards = [node.pins.find((pin) => pin.id === selectedId), ...cards.slice(0, 2)];
      }
      const count = node.pins.length;
      const { names, more } = KostaaClusters.caption(node, holds ? cards.find((pin) => pin.id === selectedId) : null, nouns);
      const look = [count, holds, more, ...names, ...cards.map((pin) => [
        pin.id, photoOf(pin), photoOf(pin) ? '' : `${pin.starts_at || ''}${pin.message}`,
      ])].join('|');
      if (entry.look === look) {
        return;
      }
      entry.look = look;

      const old = new Map([...stack.children].map((card) => [card.dataset.pin, card]));
      const next = cards.map((pin) => {
        const face = `${photoOf(pin) || `${pin.starts_at || ''}${pin.message}`}`;
        let card = old.get(String(pin.id));
        if (!card) {
          card = document.createElement('span');
          card.dataset.pin = String(pin.id);
        }
        if (card.dataset.face !== face) {
          card.dataset.face = face;
          fillCard(card, pin);
        }
        return card;
      });
      old.forEach((card) => {
        if (!next.includes(card)) {
          card.remove();
        }
      });
      // A card that is already in its place is not touched, so its photo is never loaded again.
      next.forEach((card, index) => {
        if (stack.children[index] !== card) {
          stack.insertBefore(card, stack.children[index] || null);
        }
      });
      stack.className = `stack has-${next.length}`;
      words.className = names.length === 1 ? 'words is-one' : 'words';
      words.replaceChildren(...names.map((name) => {
        const line = document.createElement('span');
        line.textContent = name;
        return line;
      }));
      if (more) {
        const rest = document.createElement('small');
        rest.textContent = more;
        words.append(rest);
      }
      spot.classList.toggle('is-selected', holds);
      const label = count > 1 ? `${count} събития на това място` : node.pins[0].message;
      spot.setAttribute('aria-label', label);
            // The lower card is on top, so it never covers the words of another.
      entry.element.style.zIndex = String(holds ? 2000000 : Math.round((90 - node.latitude) * 10000));
    }

    function add(node) {
      const element = document.createElement('div');
      element.className = 'kostaa-icon';
      const spot = document.createElement('button');
      spot.type = 'button';
      spot.className = 'spot';
      const stack = document.createElement('span');
      const words = document.createElement('span');
      spot.append(stack, words);
      element.append(spot);
      const entry = { node, element, spot, stack, words, look: '' };
      spot.addEventListener('click', (event) => {
        event.stopPropagation();
        onPress(entry.node);
      });
      entry.marker = new maplibregl.Marker({ element, anchor: 'center' })
        .setLngLat([node.longitude, node.latitude])
        .addTo(map);
      paint(entry);
      return entry;
    }

    function slide(entry, from, to, duration) {
      const at = (offset) => `translate(${offset.x}px, ${offset.y}px) scale(${offset.scale})`;
      return entry.spot.animate(
        [{ transform: at(from), opacity: from.opacity }, { transform: at(to), opacity: to.opacity }],
        { duration, easing: EASE, fill: to.opacity === 0 ? 'forwards' : 'none' },
      );
    }

    function away(from, to, scale) {
      const a = map.project([from.longitude, from.latitude]);
      const b = map.project([to.longitude, to.latitude]);
      return { x: b.x - a.x, y: b.y - a.y, scale, opacity: 0 };
    }

    const HOME = { x: 0, y: 0, scale: 1, opacity: 1 };

    // Cards stay drawn one screen beyond the edge, so a drag never shows an empty border.
    // The first drawing makes only the ones in sight, so a phone shows them sooner. The rest follow at rest.
    let reach = 0.15;
    function inReach(node, bounds) {
      const height = (bounds.getNorth() - bounds.getSouth()) * reach;
      const width = (bounds.getEast() - bounds.getWest()) * reach;
      return node.latitude <= bounds.getNorth() + height && node.latitude >= bounds.getSouth() - height
        && node.longitude <= bounds.getEast() + width && node.longitude >= bounds.getWest() - width;
    }

    function draw(before) {
      if (!tree) {
        return;
      }
      const bounds = map.getBounds();
      const next = new Map();
      const move = !still.matches && before.tree;
      const regrouped = before.tree !== tree || before.level !== level;

      tree.nodes(level).forEach((node) => {
        if (!inReach(node, bounds)) {
          return;
        }
        const entry = shown.get(node.id);
        if (entry) {
          entry.node = node;
          if (entry.latitude !== node.latitude || entry.longitude !== node.longitude) {
            entry.marker.setLngLat([node.longitude, node.latitude]);
          }
          paint(entry);
          next.set(node.id, entry);
        } else {
          const added = add(node);
          next.set(node.id, added);
          const parent = move && regrouped ? before.tree.owner(before.level, node.id) : null;
          if (parent && parent.id !== node.id && shown.has(parent.id)) {
            slide(added, away(node, parent, 0.7), HOME, OPEN_MS);
          } else if (!still.matches && (!before.tree || (regrouped && !parent))) {
            slide(added, { x: 0, y: 0, scale: 0.6, opacity: 0 }, HOME, OPEN_MS);
          }
        }
        const kept = next.get(node.id);
        kept.latitude = node.latitude;
        kept.longitude = node.longitude;
      });

      shown.forEach((entry, id) => {
        if (next.has(id)) {
          return;
        }
        const home = tree.owner(level, id);
        if (!move || !regrouped || (home && !next.has(home.id))) {
          entry.marker.remove();
          return;
        }
        entry.element.style.pointerEvents = 'none';
        entry.element.style.zIndex = '1';
        const end = home ? away(entry.node, home, 0.7) : { x: 0, y: 0, scale: 0.6, opacity: 0 };
        slide(entry, HOME, end, CLOSE_MS);
        // A timer, not the end of the animation: a hidden tab never ends one.
        setTimeout(() => entry.marker.remove(), CLOSE_MS);
      });
      shown = next;
    }

    return {
      setPins(pins) {
        const now = pins.map((pin) => [
          pin.id, pin.latitude, pin.longitude, pin.thumb_url || pin.image_url || '', pin.starts_at || '', pin.message,
        ].join('~')).sort().join('|');
        if (tree && now === known) {
          return;
        }
        known = now;
        const before = { tree, level };
        tree = KostaaClusters.build(pins);
        level = KostaaClusters.levelFor(map.getZoom(), level);
        draw(before);
        if (reach < 1 && pins.length) {
          const later = window.requestIdleCallback || ((run) => setTimeout(run, 600));
          setTimeout(() => later(() => {
            reach = 1;
            draw({ tree, level });
          }), 1500);
        }
      },
      // Cheap enough for every zoom frame: nothing happens until the groups really change.
      zoom() {
        const next = KostaaClusters.levelFor(map.getZoom(), level);
        if (tree && next !== level) {
          const before = { tree, level };
          level = next;
          draw(before);
        }
      },
      // Called after a move, to draw what came near and drop what went far.
      settle() {
        draw({ tree, level });
      },
      select(id) {
        if (selectedId !== id) {
          selectedId = id;
          shown.forEach(paint);
        }
      },
      // The zoom that opens a group, or null when all its events share one address.
      openZoom(node) {
        const next = tree ? tree.splitLevel(level, node) : null;
        return next === null ? null : next / KostaaClusters.STEP;
      },
      selectedElement() {
        const entry = [...shown.values()].find((item) => item.node.pins.some((pin) => pin.id === selectedId));
        return entry ? entry.spot : null;
      },
    };
  }

  return { create };
})();
