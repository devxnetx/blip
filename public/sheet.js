// A drawer that rises from the bottom of a phone and follows the finger. It rests at the heights given in
// `stops`, from the lowest to the highest. On a wide screen the same element is an ordinary side panel.
globalThis.KostaaSheet = (() => {
  const phone = window.matchMedia('(max-width: 800px)');
  const FLICK = 0.45;

  function create(element, { stops, scroller, onClose = null, onRest = () => {} }) {
    let rest = null;
    let height = 0;
    let drag = null;

    const heights = () => stops(window.innerHeight);
    const top = () => Math.max(...Object.values(heights()));

    function place(value, smooth) {
      height = value;
      element.style.height = `${top()}px`;
      element.classList.toggle('is-dragged', !smooth);
      element.style.transform = `translate3d(0, ${top() - value}px, 0)`;
      // What hangs below the screen, for a footer that has to stay in sight.
      element.style.setProperty('--below', `${Math.max(0, top() - value)}px`);
    }

    function settle(name, smooth = true) {
      rest = name;
      element.dataset.rest = name;
      place(heights()[name], smooth);
      onRest(name);
    }

    function clear() {
      ['height', 'transform', '--below'].forEach((name) => element.style.removeProperty(name));
      element.classList.remove('is-dragged');
      delete element.dataset.rest;
    }

    function show(name) {
      const hidden = element.hidden;
      element.hidden = false;
      if (!phone.matches) {
        clear();
        rest = name;
        return;
      }
      if (hidden) {
        place(0, false);
        // The browser has to see the low position first, or there is nothing to rise from.
        element.getBoundingClientRect();
      }
      settle(name);
    }

    function hide() {
      if (element.hidden) {
        return;
      }
      if (!phone.matches || rest === null) {
        element.hidden = true;
        rest = null;
        return;
      }
      rest = null;
      place(0, true);
      setTimeout(() => {
        if (rest === null) {
          element.hidden = true;
        }
      }, 260);
    }

    function release() {
      const { speed } = drag;
      drag = null;
      const all = Object.entries(heights()).sort((a, b) => a[1] - b[1]);
      const aim = height + speed * 180;
      const lowest = all[0][1];
      if (onClose && (aim < lowest * 0.6 || (speed < -FLICK && height < lowest))) {
        onClose();
        return;
      }
      const [name] = all.reduce((best, item) => (Math.abs(item[1] - aim) < Math.abs(best[1] - aim) ? item : best));
      settle(name);
    }

    function follow(y, time) {
      const step = drag.y - y;
      const past = Math.max(1, time - drag.time);
      drag.speed = drag.speed * 0.6 + (step / past) * 0.4;
      drag.y = y;
      drag.time = time;
      place(Math.max(0, Math.min(top(), height + step)), false);
    }

    element.addEventListener('touchstart', (event) => {
      if (!phone.matches || event.touches.length !== 1 || event.target.closest('input, textarea, .is-sideways')) {
        return;
      }
      const inside = scroller && event.target.closest(scroller);
      drag = { y: event.touches[0].clientY, x: event.touches[0].clientX, time: event.timeStamp, speed: 0, inside, going: false };
    }, { passive: true });

    element.addEventListener('touchmove', (event) => {
      if (!drag) {
        return;
      }
      const { clientX, clientY } = event.touches[0];
      if (!drag.going) {
        const down = clientY - drag.y;
        if (Math.abs(down) < 6 && Math.abs(clientX - drag.x) < 6) {
          return;
        }
        // An open drawer scrolls its list first. It moves only when the list is at its top.
        const listMoves = drag.inside && height >= top() - 1 && (down < 0 || drag.inside.scrollTop > 0);
        if (listMoves || Math.abs(clientX - drag.x) > Math.abs(down)) {
          drag = null;
          return;
        }
        drag.going = true;
        drag.y = clientY;
      }
      event.preventDefault();
      follow(clientY, event.timeStamp);
    }, { passive: false });

    const end = () => {
      if (drag && drag.going) {
        release();
      } else {
        drag = null;
      }
    };
    element.addEventListener('touchend', end);
    element.addEventListener('touchcancel', end);

    // The handle works with a mouse and a keyboard too.
    element.querySelector('.sheet-grip')?.addEventListener('click', () => {
      const names = Object.entries(heights()).sort((a, b) => a[1] - b[1]).map(([name]) => name);
      const next = names[names.indexOf(rest) + 1];
      settle(next || names[0]);
    });

    const refit = () => {
      if (element.hidden) {
        return;
      }
      if (!phone.matches) {
        clear();
      } else if (rest) {
        settle(rest, false);
      }
    };
    window.addEventListener('resize', refit);
    phone.addEventListener('change', refit);

    return { show, hide, rest: () => rest, height: () => (phone.matches && !element.hidden ? height : 0) };
  }

  return { create };
})();
