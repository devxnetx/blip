// The usual map (MapLibre) needs WebGL. Chrome turns WebGL off when graphics acceleration does not work,
// so those browsers get the same map drawn on a plain canvas: flat-map.js takes the place of MapLibre.
// Open a page with ?map=simple to see that version in any browser.
(() => {
  const works = () => {
    try {
      const canvas = document.createElement('canvas');
      const context = canvas.getContext('webgl2') || canvas.getContext('webgl');
      if (!context) {
        return false;
      }
      const drop = context.getExtension('WEBGL_lose_context');
      if (drop) {
        drop.loseContext();
      }
      return true;
    } catch {
      return false;
    }
  };

  const asked = new URLSearchParams(window.location.search).get('map') === 'simple';
  if (!asked && window.maplibregl && works()) {
    return;
  }

  // The map script that follows needs these, so they have to load before it runs.
  const { leaflet, renderer, flat, style } = document.currentScript.dataset;
  document.write(`<link rel="stylesheet" href="${style}">`);
  [leaflet, renderer, flat].forEach((url) => {
    document.write(`<script src="${url}"><\/script>`);
  });
})();
