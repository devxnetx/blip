// The pages of cities and events. Every event is already in the page, so the filters only hide rows.
const list = document.getElementById('event-list');

if (list) {
  const rows = [...list.querySelectorAll('.event')].map((element) => ({
    element, kind: element.dataset.kind, from: Number(element.dataset.from), to: Number(element.dataset.to),
    // An event on many dates: [first day, last day, address, hour] of each.
    dates: element.dataset.dates ? JSON.parse(element.dataset.dates) : null,
    hour: element.querySelector('[data-hour]')?.textContent, path: element.getAttribute('href'),
  }));
  const groups = [...list.querySelectorAll('.event-day')];
  const days = [...document.querySelectorAll('#day-strip button')];
  const chips = [...document.querySelectorAll('#kind-chips button')];
  const title = document.getElementById('list-title');
  const back = document.getElementById('day-back');
  const next = document.getElementById('day-next');
  const none = document.getElementById('list-empty');
  const params = new URLSearchParams(window.location.search);
  let day = params.has('day') && days.some((button) => button.dataset.day === params.get('day')) ? params.get('day') : 'all';
  let kind = chips.some((chip) => chip.dataset.kind === params.get('category')) ? params.get('category') : '';

  const dateOn = (row) => row.dates.find(([from, to]) => from <= Number(day) && to >= Number(day));
  const onDay = (row) => day === 'all' || (row.dates ? Boolean(dateOn(row)) : row.from <= Number(day) && row.to >= Number(day));

  const paint = () => {
    const here = rows.filter(onDay);
    chips.forEach((chip) => {
      const count = here.filter((row) => !chip.dataset.kind || row.kind === chip.dataset.kind).length;
      chip.querySelector('small').textContent = String(count);
      chip.hidden = count === 0 && chip.dataset.kind !== '' && chip.dataset.kind !== kind;
      chip.setAttribute('aria-pressed', String(chip.dataset.kind === kind));
    });
    let shown = 0;
    rows.forEach((row) => {
      const on = onDay(row) && (!kind || row.kind === kind);
      row.element.hidden = !on;
      if (on && row.dates) {
        const [, , path, hour] = day === 'all' ? [0, 0, row.path, row.hour] : dateOn(row);
        row.element.setAttribute('href', path);
        row.element.querySelector('[data-hour]').textContent = hour;
      }
      shown += on ? 1 : 0;
    });
    groups.forEach((group) => {
      group.hidden = !group.querySelector('.event:not([hidden])');
      group.classList.toggle('is-plain', day !== 'all');
    });
    days.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.day === day)));
    const at = days.findIndex((button) => button.dataset.day === day);
    title.textContent = days[at].dataset.title;
    document.getElementById('list-count').textContent = `${shown} ${shown === 1 ? 'събитие' : 'събития'}`;
    back.disabled = at <= 0;
    next.disabled = at >= days.length - 1;
    none.hidden = shown !== 0;
  };

  const go = (value) => {
    day = value;
    paint();
    const strip = document.getElementById('day-strip');
    const button = days.find((item) => item.dataset.day === day);
    strip.scrollTo({ left: button.offsetLeft - strip.offsetLeft - strip.clientWidth / 2 + button.offsetWidth / 2, behavior: 'smooth' });
    const url = new URL(window.location.href);
    if (day === 'all') url.searchParams.delete('day'); else url.searchParams.set('day', day);
    if (kind) url.searchParams.set('category', kind); else url.searchParams.delete('category');
    window.history.replaceState(null, '', url);
  };
  const step = (by) => go(days[days.findIndex((button) => button.dataset.day === day) + by].dataset.day);

  days.forEach((button) => button.addEventListener('click', () => go(button.dataset.day === day ? 'all' : button.dataset.day)));
  chips.forEach((chip) => chip.addEventListener('click', () => {
    kind = chip.dataset.kind === kind ? '' : chip.dataset.kind;
    go(day);
  }));
  back.addEventListener('click', () => step(-1));
  next.addEventListener('click', () => step(1));
  document.getElementById('list-reset').addEventListener('click', () => {
    kind = '';
    go('all');
  });
  paint();
}

const cityFind = document.getElementById('city-find');
if (cityFind) {
  cityFind.addEventListener('input', () => {
    const needle = cityFind.value.trim().toLowerCase();
    let shown = 0;
    document.querySelectorAll('#city-list a').forEach((row) => {
      row.hidden = !row.dataset.find.includes(needle);
      shown += row.hidden ? 0 : 1;
    });
    document.getElementById('city-empty').hidden = shown !== 0;
  });
}

// The list of cities under the heading closes with a click beside it.
const cityPick = document.getElementById('city-pick');
if (cityPick) {
  document.addEventListener('click', (event) => {
    if (cityPick.open && !cityPick.contains(event.target)) cityPick.open = false;
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') cityPick.open = false;
  });
}

const copyLink = document.getElementById('copy-link');
const shareLink = document.getElementById('share-link');

async function copyText(value) {
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(value);
            return true;
        }
    } catch (e) {}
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
    } catch (e) {
        return false;
    }
}

// The check takes the place of the icon for a moment. The button keeps its size.
async function copyInto(button) {
    if (!await copyText(button.dataset.url)) {
        window.prompt('Копирай адреса:', button.dataset.url);
        return;
    }
    clearTimeout(Number(button.dataset.timer));
    button.classList.add('is-done');
    button.setAttribute('aria-label', 'Копирано');
    button.dataset.timer = String(setTimeout(() => {
        button.classList.remove('is-done');
        button.setAttribute('aria-label', button.title);
    }, 1800));
}

if (copyLink && shareLink) {
    const shareSheet = Boolean(navigator.share) && window.matchMedia('(pointer: coarse)').matches;
    shareLink.hidden = !shareSheet;
    copyLink.hidden = shareSheet;
    copyLink.addEventListener('click', () => copyInto(copyLink));
    shareLink.addEventListener('click', async () => {
        try {
            await navigator.share({ title: shareLink.dataset.title, text: shareLink.dataset.title, url: shareLink.dataset.url });
        } catch (error) {
            if (!error || error.name !== 'AbortError') copyInto(shareLink);
        }
    });
}

const reportPin = document.getElementById('report-pin');
const reportModal = document.getElementById('pin-report-modal');
if (reportPin && reportModal) {
    reportPin.addEventListener('click', () => { reportModal.hidden = false; });
    document.getElementById('pin-report-cancel').addEventListener('click', () => { reportModal.hidden = true; });
    document.getElementById('pin-report-scrim').addEventListener('click', () => { reportModal.hidden = true; });
    const pinNotice = document.getElementById('pin-notice');
    let pinNoticeTimer = 0;
    const showPinNotice = (text) => {
        if (!pinNotice) return;
        pinNotice.textContent = text;
        pinNotice.hidden = false;
        clearTimeout(pinNoticeTimer);
        pinNoticeTimer = setTimeout(() => { pinNotice.hidden = true; }, 4000);
    };
    document.getElementById('pin-report-options').addEventListener('click', async (event) => {
        const choice = event.target.closest('button');
        if (!choice) return;
        reportModal.hidden = true;
        const key = 'kostaa-device-id';
        let device = '';
        try {
            device = localStorage.getItem(key) || localStorage.getItem('blip-device-id') || '';
        } catch {
            // A browser that blocks storage gets an id for this page only.
        }
        if (!device) {
            // Older browsers and pages without https have no randomUUID.
            device = crypto.randomUUID ? crypto.randomUUID() : ([1e7] + -1e3 + -4e3 + -8e3 + -1e11).replace(
                /[018]/g,
                (digit) => (digit ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (digit / 4)))).toString(16),
            );
            try { localStorage.setItem(key, device); } catch {}
        }
        try {
            const response = await fetch('/api/pins/' + reportPin.dataset.pin + '/report', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Device-Id': device,
                },
                body: JSON.stringify({ reason: choice.dataset.reason }),
            });
            if (!response.ok) {
                const body = await response.json().catch(() => ({}));
                const first = body.errors && Object.values(body.errors)[0];
                throw new Error((Array.isArray(first) ? first[0] : first) || 'Пинът не можа да бъде докладван.');
            }
            const body = await response.json();
            reportPin.disabled = true;
            reportPin.classList.add('is-done');
            reportPin.title = 'Докладвано';
            reportPin.setAttribute('aria-label', 'Докладвано');
            showPinNotice(body.deleted ? 'Докладът е изпратен. Пинът е махнат.' : 'Докладът е изпратен.');
        } catch (error) {
            window.alert(error instanceof TypeError
                ? 'Няма връзка. Провери интернета и опитай пак.'
                : (error.message || 'Пинът не можа да бъде докладван.'));
        }
    });
}

