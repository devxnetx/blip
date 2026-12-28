// A copy button on every code block, and the code of a partner's map as its address is typed.
document.querySelectorAll('pre[data-copy]').forEach((block) => {
  const holder = document.createElement('div');
  holder.className = 'code';
  block.replaceWith(holder);
  const button = document.createElement('button');
  button.type = 'button';
  button.textContent = 'Копирай';
  button.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(block.textContent);
      button.textContent = 'Копирано';
    } catch {
      button.textContent = 'Маркирай и копирай';
    }
    setTimeout(() => { button.textContent = 'Копирай'; }, 1600);
  });
  holder.append(block, button);
});

const embedUrl = document.getElementById('embed-url');
if (embedUrl) {
  const code = document.getElementById('embed-code');
  const link = document.getElementById('embed-try');
  embedUrl.addEventListener('input', () => {
    const value = embedUrl.value.trim();
    const ready = /^https:\/\/[^\s/]+\.[^\s]+/.test(value);
    const address = `${embedUrl.dataset.base}?data=${ready ? encodeURIComponent(value) : 'https://example.com/places.json'}`;
    code.textContent = `<iframe src="${address}" title="Карта" style="width:100%;height:640px;border:0" allow="geolocation"></iframe>`;
    link.hidden = !ready;
    link.href = address;
  });
}
