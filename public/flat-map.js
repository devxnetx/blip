// Draws the OpenFreeMap map without WebGL, and answers the few MapLibre calls that this site uses.
// Leaflet moves the map and protomaps-leaflet paints the same vector tiles on a canvas.
(() => {
  if (!window.L || !window.protomapsL) {
    return;
  }

  const L = window.L;
  const P = window.protomapsL;
  const TILES = 'https://tiles.openfreemap.org/planet';
  const CREDIT = '<a href="https://openfreemap.org" target="_blank" rel="noopener">OpenFreeMap</a> '
    + '<a href="https://www.openmaptiles.org/" target="_blank" rel="noopener">&copy; OpenMapTiles</a> '
    + 'Data from <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>';
  const FONT = '"Sofia Sans", sans-serif';
  const NO_PADDING = { top: 0, right: 0, bottom: 0, left: 0 };

  const is = (key, ...values) => (zoom, feature) => values.includes(feature.props[key]);
  const area = (dataLayer, fill, filter, more = {}) => ({
    dataLayer,
    filter,
    symbolizer: new P.PolygonSymbolizer({ fill, ...more }),
  });
  const line = (dataLayer, color, stops, filter, more = {}) => ({
    dataLayer,
    filter,
    symbolizer: new P.LineSymbolizer({ color, width: P.exp(1.4, stops), ...more }),
  });

  const MINOR = ['minor', 'service', 'track', 'path', 'pedestrian'];
  const MIDDLE = ['secondary', 'tertiary'];
  const MAJOR = ['motorway', 'trunk', 'primary'];

  // The colors match softenGreyMap in map.js.
  const paintRules = () => [
    area('landuse', 'rgb(214, 214, 210)', is('class', 'residential', 'suburb', 'neighbourhood')),
    area('landcover', 'rgb(186, 206, 174)', is('class', 'grass'), { opacity: 0.55 }),
    area('landcover', 'rgb(186, 200, 178)', is('class', 'wood')),
    area('park', 'rgb(176, 204, 168)', undefined, { opacity: 0.6 }),
    area('water', 'rgb(176, 186, 190)'),
    line('waterway', 'rgb(176, 186, 190)', [[8, 0.5], [14, 1.5], [18, 4]]),
    { minzoom: 14, ...area('building', 'rgb(208, 208, 204)') },
    { minzoom: 13, ...line('transportation', 'rgb(246, 246, 243)', [[12, 0.6], [15, 4], [19, 18]], is('class', ...MINOR)) },
    { minzoom: 9, ...line('transportation', 'rgb(252, 252, 250)', [[9, 0.6], [14, 5], [19, 26]], is('class', ...MIDDLE)) },
    { minzoom: 6, ...line('transportation', 'rgb(255, 255, 255)', [[6, 0.8], [10, 2.2], [14, 6.5], [19, 32]], is('class', ...MAJOR)) },
    { minzoom: 12, ...line('transportation', 'rgb(190, 190, 186)', [[12, 0.7], [18, 2]], is('class', 'rail')) },
    line('boundary', 'rgb(150, 150, 150)', [[4, 1], [10, 2]], (zoom, feature) => (
      feature.props.admin_level === 2 && !feature.props.maritime
    )),
  ];

  const text = (size, weight, fill, more = {}) => new P.CenteredTextSymbolizer({
    labelProps: ['name', 'name:latin', 'name_en'],
    font: `${weight} ${size}px ${FONT}`,
    fill,
    stroke: '#f4f4f0',
    width: 2,
    lineHeight: 1.1,
    ...more,
  });
  const places = (size, weight, minzoom, maxzoom, ...classes) => ({
    dataLayer: 'place',
    minzoom,
    maxzoom,
    symbolizer: text(size, weight, '#3c3c39'),
    filter: is('class', ...classes),
    sort: (left, right) => (left.rank || 99) - (right.rank || 99),
  });

  const labelRules = () => [
    places(15, 700, 2, 6, 'country'),
    places(16, 700, 6, 16, 'city'),
    places(13, 600, 9, 17, 'town'),
    places(12, 600, 12, 18, 'village'),
    places(12, 600, 14, 19, 'suburb', 'quarter', 'neighbourhood', 'hamlet'),
    {
      dataLayer: 'transportation_name',
      minzoom: 14,
      symbolizer: new P.LineLabelSymbolizer({
        labelProps: ['name', 'name:latin'],
        font: `600 12px ${FONT}`,
        fill: '#5a5a56',
        stroke: '#f4f4f0',
        width: 2,
      }),
    },
    {
      dataLayer: 'poi',
      minzoom: 17,
      symbolizer: text(11, 500, '#4a4a46'),
      filter: (zoom, feature) => Number(feature.props.rank) < 20,
    },
  ];

  const point = (value) => (Array.isArray(value)
    ? L.latLng(value[1], value[0])
    : L.latLng(value.lat, value.lng));

  class FlatMap {
    constructor(options) {
      const container = typeof options.container === 'string'
        ? document.getElementById(options.container)
        : options.container;
      this.listeners = new Map();
      this.padding = { ...NO_PADDING, ...options.padding };
      this.ready = false;
      this.moving = false;
      this.byCode = false;

      // MapLibre counts zoom on tiles of 512 pixels and Leaflet on 256, so the two differ by one.
      const map = L.map(container, {
        zoomSnap: 0,
        zoomDelta: 1,
        wheelPxPerZoomLevel: 200,
        minZoom: (options.minZoom ?? 3) + 1,
        maxZoom: (options.maxZoom ?? 19) + 1,
        zoomControl: false,
        attributionControl: options.attributionControl !== false,
      });
      this.map = map;
      container.classList.add('is-flat');
      if (map.attributionControl) {
        map.attributionControl.setPrefix(false);
        map.attributionControl.addAttribution(CREDIT);
      }
      // Leaflet's own marker pane resizes photos, so the pins get a pane of their own.
      map.createPane('pins').style.zIndex = '600';

      const zoom = (options.zoom ?? 12) + 1;
      map.setView(this.shifted(point(options.center), zoom, 1), zoom, { animate: false });
      this.relay();
      this.drawTiles();
      if ('ResizeObserver' in window) {
        new ResizeObserver(() => map.invalidateSize({ pan: false })).observe(container);
      }
      window.setTimeout(() => {
        this.ready = true;
        this.fire('style.load', {});
        this.fire('load', {});
      }, 0);
    }

    async drawTiles() {
      try {
        const response = await fetch(TILES);
        const source = await response.json();
        P.leafletLayer({
          url: source.tiles[0],
          maxDataZoom: source.maxzoom || 14,
          backgroundColor: 'rgb(222, 223, 220)',
          paintRules: paintRules(),
          labelRules: labelRules(),
          keepBuffer: 1,
          attribution: '',
        }).addTo(this.map);
      } catch (error) {
        console.warn('The map background did not load.', error);
      }
    }

    relay() {
      const { map } = this;
      const pass = (from, to = from) => map.on(from, (event) => {
        // A move that the page starts has no originalEvent. MapLibre reports it the same way.
        this.fire(to, { originalEvent: event.originalEvent || (this.byCode ? undefined : event) });
      });
      map.on('movestart', () => { this.moving = true; });
      map.on('moveend', () => { this.moving = false; });
      ['dragstart', 'zoomstart', 'zoom', 'move', 'movestart', 'zoomend', 'moveend'].forEach((name) => pass(name));
      map.on('moveend', () => { this.byCode = false; });
      map.on('click', (event) => this.fire('click', {
        lngLat: { lng: event.latlng.lng, lat: event.latlng.lat },
        point: event.containerPoint,
        originalEvent: event.originalEvent,
      }));
    }

    fire(name, event) {
      [...(this.listeners.get(name) || [])].forEach((listener) => listener.call(this, event));
    }

    on(name, listener) {
      this.listeners.set(name, [...(this.listeners.get(name) || []), listener]);
      return this;
    }

    off(name, listener) {
      this.listeners.set(name, (this.listeners.get(name) || []).filter((item) => (
        item !== listener && item.listener !== listener
      )));
      return this;
    }

    once(name, listener) {
      const single = (event) => {
        this.off(name, single);
        listener.call(this, event);
      };
      single.listener = listener;
      return this.on(name, single);
    }

    // The padding keeps the open panel off the point that the map centers on.
    shifted(center, zoom, direction) {
      const { top, right, bottom, left } = this.padding;
      const offset = L.point((right - left) / 2, (bottom - top) / 2).multiplyBy(direction);
      return this.map.unproject(this.map.project(center, zoom).add(offset), zoom);
    }

    move(options, animate) {
      const zoom = options.zoom === undefined ? this.map.getZoom() : options.zoom + 1;
      const center = options.center ? point(options.center) : point(this.getCenter());
      if (options.padding) {
        this.padding = { ...NO_PADDING, ...options.padding };
      }
      const seconds = (options.duration ?? 500) / 1000;
      const limited = Math.min(this.map.getMaxZoom(), Math.max(this.map.getMinZoom(), zoom));
      this.byCode = true;
      this.map.setView(this.shifted(center, limited, 1), limited, animate && seconds > 0
        ? { animate: true, duration: seconds }
        : { animate: false });
      return this;
    }

    easeTo(options) { return this.move(options, true); }
    flyTo(options) { return this.move(options, true); }
    jumpTo(options) { return this.move(options, false); }
    panTo(center, options = {}) { return this.move({ ...options, center }, true); }
    setPadding(padding) { return this.move({ padding }, false); }

    fitBounds([southWest, northEast], options = {}) {
      const extra = typeof options.padding === 'number'
        ? { top: options.padding, right: options.padding, bottom: options.padding, left: options.padding }
        : { ...NO_PADDING, ...options.padding };
      const room = L.point(
        extra.left + extra.right + this.padding.left + this.padding.right,
        extra.top + extra.bottom + this.padding.top + this.padding.bottom,
      );
      const bounds = L.latLngBounds(point(southWest), point(northEast));
      const zoom = Math.min(this.map.getBoundsZoom(bounds, false, room), (options.maxZoom ?? 22) + 1);
      // No room is left between the paddings. MapLibre stays where it is in that case, and so does this map.
      const size = this.map.getSize();
      if (!Number.isFinite(zoom) || room.x >= size.x || room.y >= size.y) {
        return this;
      }
      const middle = this.map.project(bounds.getSouthWest(), zoom)
        .add(this.map.project(bounds.getNorthEast(), zoom))
        .divideBy(2)
        .add(L.point((extra.right - extra.left) / 2, (extra.bottom - extra.top) / 2));
      const center = this.map.unproject(middle, zoom);
      return this.move({ center, zoom: zoom - 1, duration: options.duration }, true);
    }

    project(place) { return this.map.latLngToContainerPoint(point(place)); }
    getCenter() {
      const center = this.shifted(this.map.getCenter(), this.map.getZoom(), -1);
      return { lng: center.lng, lat: center.lat };
    }

    getZoom() { return this.map.getZoom() - 1; }
    getBounds() { return this.map.getBounds(); }
    getContainer() { return this.map.getContainer(); }
    getCanvas() { return this.map.getContainer(); }
    getBearing() { return 0; }
    getPitch() { return 0; }
    isMoving() { return this.moving; }
    isStyleLoaded() { return this.ready; }
    resize() { this.map.invalidateSize({ pan: false }); return this; }
    addControl(control, corner) { control.addTo(this, corner); return this; }

    // The colors are fixed in the rules above, so changes to MapLibre layers have nothing to act on.
    getLayer() { return undefined; }
    addLayer() { return this; }
    setPaintProperty() { return this; }
  }

  const SHIFT = { center: 'translate(-50%, -50%)', bottom: 'translate(-50%, -100%)' };

  function plainPin(color) {
    const element = document.createElement('div');
    element.innerHTML = `<svg width="27" height="41" viewBox="0 0 27 41" aria-hidden="true"><path fill="${color}" d="M13.5 0A13.5 13.5 0 0 0 0 13.5C0 23 13.5 41 13.5 41S27 23 27 13.5A13.5 13.5 0 0 0 13.5 0z"/><circle cx="13.5" cy="13.5" r="5.5" fill="#fff"/></svg>`;
    return element;
  }

  class FlatMarker {
    constructor(options = {}) {
      this.element = options.element || plainPin(options.color || '#c2410c');
      this.shift = SHIFT[options.element ? options.anchor : 'bottom'] || SHIFT.center;
      this.offset = L.point(options.offset || [0, 0]);
      this.element.classList.add('leaflet-zoom-animated');
      Object.assign(this.element.style, { position: 'absolute', left: '0', top: '0' });
      this.place = () => this.put(this.map.latLngToLayerPoint(this.at));
      this.animate = (event) => this.put(this.map._latLngToNewLayerPoint(this.at, event.zoom, event.center));
    }

    put(spot) {
      const { x, y } = spot.add(this.offset).round();
      this.element.style.transform = `translate(${x}px, ${y}px) ${this.shift}`;
    }

    setLngLat(place) {
      this.at = point(place);
      if (this.map) {
        this.place();
      }
      return this;
    }

    addTo(flat) {
      this.map = flat.map;
      this.map.getPane('pins').append(this.element);
      this.map.on('zoom viewreset', this.place);
      this.map.on('zoomanim', this.animate);
      this.place();
      return this;
    }

    remove() {
      if (this.map) {
        this.map.off('zoom viewreset', this.place);
        this.map.off('zoomanim', this.animate);
        this.map = null;
      }
      this.element.remove();
      return this;
    }

    getElement() { return this.element; }
  }

  class FlatZoomButtons {
    addTo(flat, corner = 'top-right') {
      const control = L.control.zoom({
        position: corner.replace('-', ''),
        zoomInTitle: 'Приближи',
        zoomOutTitle: 'Отдалечи',
      }).addTo(flat.map);
      // The page moves and hides the MapLibre corner by this name.
      control.getContainer().parentElement.classList.add(`maplibregl-ctrl-${corner}`);
    }
  }

  window.maplibregl = { Map: FlatMap, Marker: FlatMarker, NavigationControl: FlatZoomButtons, flat: true };
})();
