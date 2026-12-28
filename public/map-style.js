// The look of the map: calm land, soft roads, round place signs. One set of layers and two palettes.
// The tiles are the free OpenFreeMap ones, so the look costs nothing.
globalThis.KostaaMapStyle = (() => {
  const TILES = 'https://tiles.openfreemap.org';
  const PALETTES = {
    dark: {
      land: '#242528', town: '#28292d', wood: '#22312a', grass: '#25362c', park: '#26402f', sand: '#36352f',
      water: '#17304a', stream: '#1c3a58', building: '#303136', buildingLine: '#3a3b41', runway: '#36373d',
      path: '#4a4c52', minor: '#3b3d43', street: '#44464d', main: '#50535b', motor: '#646873', casing: '#1b1c1f',
      rail: '#43454c', border: '#6c6f79', text: '#f4f4f6', quiet: '#b9bac2', road: '#a5a7b0', halo: '#1b1c1f',
      waterText: '#7fb0dd', house: '#85878f',
    },
    light: {
      land: '#f4f5f4', town: '#eff0f1', wood: '#d3ead0', grass: '#dcefd6', park: '#c5e8c0', sand: '#efeee4',
      water: '#a4d5f2', stream: '#a4d5f2', building: '#e6e7ea', buildingLine: '#d8d9dd', runway: '#dcdde2',
      path: '#c9ccd2', minor: '#ffffff', street: '#ffffff', main: '#ffffff', motor: '#d6dcea', casing: '#d4d6db',
      rail: '#c3c6cd', border: '#8d92a0', text: '#1d1d20', quiet: '#5d6069', road: '#64676f', halo: '#ffffff',
      waterText: '#2f7bb0', house: '#8a8d95',
    },
  };

  // Place signs: a colour and a small white drawing for each kind.
  const SIGNS = {
    food: ['#f0a43a', 'M8 4v7a2 2 0 0 0 4 0V4M10 4v16M16 20V4c-2 1-3 4-3 8h3', ['restaurant', 'fast_food', 'food_court']],
    cafe: ['#c98a4b', 'M5 8h11v5a5 5 0 0 1-5 5h-1a5 5 0 0 1-5-5zM16 9h1.5a2.5 2.5 0 0 1 0 5H16', ['cafe', 'ice_cream', 'bakery']],
    bar: ['#d96bb0', 'M5 5h14l-7 8zM12 13v6M8 19h8', ['bar', 'pub', 'beer', 'nightclub', 'biergarten']],
    shop: ['#e2b93b', 'M6 8h12l1 12H5zM9 8a3 3 0 0 1 6 0', ['shop', 'grocery', 'clothing_store', 'mall', 'supermarket', 'gift', 'books']],
    art: ['#d56fd0', 'M4 10l8-5 8 5zM6 10v8M10 10v8M14 10v8M18 10v8M4 19h16', ['museum', 'theatre', 'cinema', 'gallery', 'art_gallery', 'attraction', 'music', 'monument', 'castle', 'library']],
    park: ['#4fae62', 'M12 4l5 7h-3l4 5H6l4-5H7zM12 16v4', ['park', 'garden', 'zoo', 'playground', 'pitch', 'campsite', 'golf']],
    sport: ['#3fa9b5', 'M4 12h16M7 8v8M17 8v8', ['stadium', 'sports_centre', 'swimming', 'gym', 'ice_rink']],
    ride: ['#4a90e8', 'M7 5h10v11H7zM7 11h10M9 16l-2 3M15 16l2 3', ['bus', 'railway', 'subway', 'tram_stop', 'ferry_terminal', 'airport', 'bus_station']],
    health: ['#ea6a6a', 'M12 6v12M6 12h12', ['hospital', 'pharmacy', 'doctors', 'dentist', 'clinic', 'veterinary']],
    school: ['#a3846a', 'M3 10l9-5 9 5-9 5zM7 12v5c3 2 7 2 10 0v-5', ['school', 'college', 'university', 'kindergarten']],
    stay: ['#8a7be8', 'M4 7v11M4 14h16v4M20 14v-2a3 3 0 0 0-3-3h-6v5', ['lodging', 'hotel', 'hostel']],
  };
  const signOf = ['match', ['get', 'class'], ...Object.entries(SIGNS).flatMap(([name, [, , kinds]]) => [kinds, `sign-${name}`]), ''];
  const kindOf = ['match', ['get', 'class'], ...Object.values(SIGNS).flatMap(([color, , kinds]) => [kinds, color]), '#999999'];
  const NAME = ['coalesce', ['get', 'name:bg'], ['get', 'name']];
  const is = (...kinds) => ['match', ['get', 'class'], kinds, true, false];
  const width = (...stops) => ['interpolate', ['exponential', 1.5], ['zoom'], ...stops];

  function build(theme) {
    const c = PALETTES[theme] || PALETTES.dark;
    const fill = (id, layer, color, filter, more = {}, minzoom = 0) => ({
      id, type: 'fill', source: 'map', 'source-layer': layer, minzoom, ...(filter ? { filter } : {}), paint: { 'fill-color': color, ...more },
    });
    const road = (id, color, filter, size, minzoom, more = {}) => ({
      id, type: 'line', source: 'map', 'source-layer': 'transportation', minzoom, filter,
      layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': color, 'line-width': size, ...more },
    });
    const label = (id, layer, filter, layout, color, minzoom, maxzoom = 24) => ({
      id, type: 'symbol', source: 'map', 'source-layer': layer, minzoom, maxzoom, filter,
      layout: { 'text-field': NAME, 'text-font': ['Noto Sans Regular'], 'text-max-width': 8, ...layout },
      paint: { 'text-color': color, 'text-halo-color': c.halo, 'text-halo-width': 1.3 },
    });
    const over = ['!=', ['get', 'brunnel'], 'tunnel'];
    const main = ['all', is('primary', 'secondary', 'trunk'), over];
    const motor = ['all', is('motorway'), over];
    const street = ['all', is('tertiary'), over];
    const minor = ['all', is('minor', 'service'), over];

    return {
      version: 8,
      glyphs: `${TILES}/fonts/{fontstack}/{range}.pbf`,
      sources: { map: { type: 'vector', url: `${TILES}/planet` } },
      layers: [
        { id: 'background', type: 'background', paint: { 'background-color': c.land } },
        fill('town', 'landuse', c.town, is('residential', 'commercial', 'industrial', 'retail'), {}, 9),
        fill('wood', 'landcover', c.wood, is('wood'), { 'fill-opacity': 0.8 }),
        fill('grass', 'landcover', c.grass, is('grass')),
        fill('sand', 'landcover', c.sand, is('sand')),
        fill('green', 'landuse', c.grass, is('pitch', 'cemetery', 'stadium', 'playground', 'zoo')),
        fill('park', 'park', c.park, null, { 'fill-opacity': ['interpolate', ['linear'], ['zoom'], 6, 0.35, 11, 0.9] }),
        { id: 'stream', type: 'line', source: 'map', 'source-layer': 'waterway', minzoom: 8, paint: { 'line-color': c.stream, 'line-width': width(8, 0.6, 14, 2, 18, 8) } },
        fill('water', 'water', c.water, ['!=', ['get', 'brunnel'], 'tunnel']),
        fill('runway', 'aeroway', c.runway, ['==', ['geometry-type'], 'Polygon'], {}, 11),
        fill('building', 'building', c.building, null, { 'fill-outline-color': c.buildingLine, 'fill-opacity': ['interpolate', ['linear'], ['zoom'], 14, 0, 15, 1] }, 14),
        road('tunnel', c.minor, ['==', ['get', 'brunnel'], 'tunnel'], width(12, 1, 18, 10), 12, { 'line-opacity': 0.45 }),
        road('path', c.path, is('path', 'track'), width(14, 0.7, 18, 2.4), 14.5, { 'line-dasharray': [2, 1.6] }),
        road('minor-casing', c.casing, minor, width(13, 1, 15, 4, 18, 15), 13.5),
        road('street-casing', c.casing, street, width(11, 1.6, 15, 8, 18, 24), 12),
        road('main-casing', c.casing, main, width(8, 1.4, 12, 4.4, 15, 11.5, 18, 31), 9),
        road('motor-casing', c.casing, motor, width(6, 1.6, 12, 6, 15, 13, 18, 34), 7),
        road('minor', c.minor, minor, width(12.5, 0.4, 15, 2.8, 18, 13), 12.5),
        road('street', c.street, street, width(10, 0.6, 15, 6.4, 18, 21.5), 10),
        road('main', c.main, main, width(7, 0.6, 12, 3, 15, 9.6, 18, 28), 7),
        road('motor', c.motor, motor, width(5, 0.7, 12, 4.2, 15, 10.8, 18, 31), 5),
        road('rail', c.rail, is('rail'), width(11, 0.6, 15, 1.4, 18, 3), 11),
        { id: 'border', type: 'line', source: 'map', 'source-layer': 'boundary', filter: ['all', ['==', ['get', 'admin_level'], 2], ['!=', ['get', 'maritime'], 1]], paint: { 'line-color': c.border, 'line-width': width(4, 0.7, 12, 2) } },
        label('house', 'housenumber', ['has', 'housenumber'], { 'text-field': ['get', 'housenumber'], 'text-size': 10 }, c.house, 17.5),
        label('water-name', 'water_name', ['has', 'name'], { 'text-size': 13, 'text-letter-spacing': 0.06 }, c.waterText, 6),
        label('road-name', 'transportation_name', is('primary', 'secondary', 'tertiary', 'trunk', 'minor'), { 'symbol-placement': 'line', 'symbol-spacing': 340, 'text-size': ['interpolate', ['linear'], ['zoom'], 13, 10.5, 17, 13], 'text-max-angle': 30 }, c.road, 13),
        {
          id: 'places', type: 'symbol', source: 'map', 'source-layer': 'poi', minzoom: 14.5,
          filter: ['all', ['has', 'name'], ['!=', signOf, ''], ['<=', ['get', 'rank'], ['step', ['zoom'], 6, 15.5, 14, 16.5, 40, 17.5, 200]]],
          layout: {
            'icon-image': signOf, 'icon-size': 0.5, 'text-field': NAME, 'text-font': ['Noto Sans Regular'], 'text-size': 11.5,
            'text-anchor': 'left', 'text-offset': [1, 0], 'text-justify': 'left', 'text-max-width': 8, 'text-optional': true, 'icon-padding': 6,
          },
          paint: { 'text-color': kindOf, 'text-halo-color': c.halo, 'text-halo-width': 1.4 },
        },
        label('quarter', 'place', is('suburb', 'neighbourhood', 'quarter'), { 'text-size': 12.5, 'text-padding': 12 }, c.quiet, 12, 16),
        label('village', 'place', is('village', 'hamlet'), { 'text-size': 12 }, c.quiet, 10.5, 16),
        label('town-name', 'place', is('town'), { 'text-size': ['interpolate', ['linear'], ['zoom'], 7, 11.5, 13, 17] }, c.text, 7, 15),
        label('city', 'place', is('city'), { 'text-font': ['Noto Sans Bold'], 'text-size': ['interpolate', ['linear'], ['zoom'], 5, 12, 11, 21] }, c.text, 4, 13.5),
        label('country', 'place', is('country'), { 'text-font': ['Noto Sans Bold'], 'text-size': 14 }, c.quiet, 2, 7),
      ],
    };
  }

  function sign(name) {
    const found = SIGNS[name];
    if (!found) {
      return null;
    }
    const size = 40;
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const pen = canvas.getContext('2d');
    pen.fillStyle = found[0];
    pen.beginPath();
    pen.arc(size / 2, size / 2, size / 2 - 1, 0, Math.PI * 2);
    pen.fill();
    pen.translate(8, 8);
    pen.strokeStyle = '#fff';
    pen.lineWidth = 2.3;
    pen.lineCap = 'round';
    pen.lineJoin = 'round';
    pen.stroke(new Path2D(found[1]));
    return pen.getImageData(0, 0, size, size);
  }

  const theme = () => (document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark');

  return {
    theme,
    colors: () => PALETTES[theme()],
    now: () => build(theme()),
    build,
    // Draws a place sign the first time that the map asks for it.
    watch(map) {
      map.on('styleimagemissing', (event) => {
        const image = event.id.startsWith('sign-') ? sign(event.id.slice(5)) : null;
        if (image && !map.hasImage(event.id)) {
          map.addImage(event.id, image);
        }
      });
    },
  };
})();
