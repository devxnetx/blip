import test from 'node:test';
import assert from 'node:assert/strict';
import '../../public/clusters.js';

const { build, levelFor, cover, caption, STEP, MIN_LEVEL, MAX_LEVEL, WIDTH, HEIGHT } = globalThis.KostaaClusters;

// Real places of the events in Stara Zagora.
const TOWN = [
  [2262, 42.4346, 25.6213], [2260, 42.4346, 25.6213], [2082, 42.4248, 25.6254], [2080, 42.4245, 25.6294],
  [2076, 42.4255, 25.6304], [2074, 42.4276, 25.6261], [2073, 42.4248, 25.6254], [1813, 42.4245, 25.6296],
  [1428, 42.4282, 25.6352], [1426, 42.4494, 25.4964], [1203, 42.4245, 25.6294], [1200, 42.4242, 25.6249],
  [997, 42.4345, 25.6213], [213, 42.4257, 25.6347],
].map(([id, latitude, longitude]) => ({ id, latitude, longitude }));

const sizes = (tree, level) => tree.nodes(level).map((node) => node.pins.length).sort((a, b) => b - a);

test('one big group comes apart step by step', () => {
  const tree = build(TOWN);
  assert.deepEqual(sizes(tree, 7 * STEP), [14]);
  let before = 0;
  for (let level = MIN_LEVEL; level <= MAX_LEVEL; level += 1) {
    assert.equal(sizes(tree, level).reduce((sum, size) => sum + size, 0), TOWN.length);
    assert.ok(tree.nodes(level).length >= before);
    before = tree.nodes(level).length;
  }
  assert.ok(tree.nodes(14 * STEP).length >= 4, `only ${tree.nodes(14 * STEP).length} groups at zoom 14`);
  assert.ok(tree.nodes(16 * STEP).length >= 7);
});

test('cards of one level never cover each other', () => {
  const tree = build(TOWN);
  for (let level = MIN_LEVEL; level <= MAX_LEVEL; level += 1) {
    const scale = 512 * 2 ** (level / STEP);
    const nodes = tree.nodes(level);
    nodes.forEach((a, index) => nodes.slice(index + 1).forEach((b) => {
      assert.ok(Math.abs(a.x - b.x) * scale >= WIDTH - 0.001 || Math.abs(a.y - b.y) * scale >= HEIGHT - 0.001);
    }));
  }
});

test('the order of the pins does not matter, and a group stays on a real place', () => {
  const shape = (tree) => tree.nodes(13 * STEP).map((node) => [node.id, node.pins.map((pin) => pin.id).sort()]).sort();
  assert.deepEqual(shape(build(TOWN)), shape(build([...TOWN].reverse())));
  build(TOWN).nodes(11 * STEP).forEach((node) => {
    assert.ok(TOWN.some((pin) => pin.id === node.id && pin.latitude === node.latitude && pin.longitude === node.longitude));
  });
});

test('a group that does not change between levels is the same object', () => {
  const tree = build(TOWN);
  const alone = tree.owner(24, 1426);
  assert.equal(alone, tree.owner(25, 1426));
});

test('splitLevel finds where a group opens, and events at one address never open', () => {
  const tree = build(TOWN);
  const whole = tree.nodes(14)[0];
  const level = tree.splitLevel(14, whole);
  assert.ok(level > 14);
  assert.ok(tree.owner(level, whole.id).pins.length < 14);
  const same = tree.owner(MAX_LEVEL, 2082);
  assert.equal(same.pins.length, 2);
  assert.equal(tree.splitLevel(35, tree.owner(35, 2082)), null);
});

test('levelFor holds still around the edge of a level', () => {
  assert.equal(levelFor(12.4), 24);
  assert.equal(levelFor(12.6), 25);
  assert.equal(levelFor(12.95, 26), 26);
  assert.equal(levelFor(12.8, 26), 25);
  assert.equal(levelFor(13.01, 25), 26);
  assert.equal(levelFor(2), MIN_LEVEL);
  assert.equal(levelFor(22), MAX_LEVEL);
});

test('the stack shows photos first, then the soonest event', () => {
  const pins = [
    { id: 1, starts_at: '2027-01-01T10:00:00Z' },
    { id: 2, image_url: 'b', starts_at: '2027-01-03T10:00:00Z' },
    { id: 3, image_url: 'c', starts_at: '2027-01-02T10:00:00Z' },
  ];
  assert.deepEqual(cover({ pins }).map((pin) => pin.id), [3, 2, 1]);
});

test('a stack names two events and counts the rest', () => {
  const pin = (id, message) => ({ id, message, created_at: '2027-01-01T10:00:00Z' });
  const node = { pins: [pin(1, 'Опера'), pin(2, 'Джаз'), pin(3, 'Кино'), pin(4, 'Театър'), pin(5, 'Базар')] };
  assert.deepEqual(caption(node), { names: ['Опера', 'Джаз'], more: '+ още 3 събития' });
  assert.deepEqual(caption({ pins: [pin(1, 'Опера')] }), { names: ['Опера'], more: '' });
  assert.deepEqual(caption({ pins: [pin(1, 'Опера'), pin(2, 'Опера'), pin(3, 'Опера')] }), { names: ['Опера'], more: '+ още 2 събития' });
  assert.deepEqual(caption({ pins: [pin(1, 'Аз рисувам като Матис за деца'), pin(2, 'Аз рисувам като Матис'), pin(3, 'Кино')] }).names, ['Аз рисувам като Матис за деца', 'Кино']);
  assert.deepEqual(caption(node, node.pins[3]).names, ['Театър', 'Опера']);
});

test('two thousand pins are grouped quickly', () => {
  const pins = Array.from({ length: 2000 }, (_, id) => ({
    id, latitude: 41.5 + ((id * 7919) % 2700) / 1000, longitude: 22.5 + ((id * 104729) % 5900) / 1000,
  }));
  const start = performance.now();
  build(pins);
  assert.ok(performance.now() - start < 500);
});

test('a tapped group that is gone after a refresh opens nothing', () => {
  const old = build(TOWN).nodes(MIN_LEVEL)[0];
  assert.equal(old.pins.length, TOWN.length);
  assert.equal(build([{ id: 1, latitude: 42.6977, longitude: 23.3219 }]).splitLevel(MIN_LEVEL, old), null);
});
