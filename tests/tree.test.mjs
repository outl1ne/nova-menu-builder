// Run with: node --test tests/
import test from 'node:test';
import assert from 'node:assert/strict';
import {
  findAncestors,
  findItem,
  getName,
  markAsSaved,
  moveItem,
  project,
  restore,
  serialize,
} from '../resources/js/tree.js';

const item = (id, locales, children = []) => ({
  id,
  locales,
  children,
  display: Object.fromEntries(locales.map(locale => [locale, { name: `${id} ${locale}` }])),
});

const all = ['en', 'de'];
const ids = items => items.map(item => (item.children.length ? [item.id, ids(item.children)] : item.id));

// Moves the item as vue3-nestable would in the visible tree
const drag = (items, locale, id, parentId, index) => {
  const visible = project(items, locale);
  const dragged = findItem(visible, id);
  const remove = list => {
    const i = list.indexOf(dragged);
    if (i > -1) list.splice(i, 1);
    list.forEach(item => remove(item.children));
  };
  remove(visible);
  (parentId ? findItem(visible, parentId).children : visible).splice(index, 0, dragged);
  return moveItem(items, visible, id, locale);
};

test('projects the items of a locale', () => {
  const items = [item('a', all, [item('a1', ['de']), item('a2', all)]), item('b', ['de'])];
  assert.deepEqual(ids(project(items, 'en')), [['a', ['a2']]]);
  assert.deepEqual(ids(project(items, 'de')), [['a', ['a1', 'a2']], 'b']);
  assert.equal(project(items, 'en')[0].name, 'a en');
  assert.equal(project(items, 'fr').length, 0);
});

test('depth includes hidden sub-items', () => {
  const items = [item('a', all, [item('a1', ['de'], [item('a11', ['de'])])])];
  assert.equal(project(items, 'en')[0].depth, 3);
});

test('hidden siblings stay where they are', () => {
  const items = [item('a', all), item('h', ['de']), item('b', all), item('c', all)];
  assert.equal(drag(items, 'en', 'a', null, 1), true);
  assert.deepEqual(ids(items), ['h', 'b', 'a', 'c']);
});

test('items are moved to the start', () => {
  const items = [item('h', ['de']), item('a', all), item('b', all)];
  drag(items, 'en', 'b', null, 0);
  assert.deepEqual(ids(items), ['b', 'h', 'a']);
});

test('items are moved between parents with their hidden sub-items', () => {
  const items = [
    item('a', all, [item('a1', all), item('a2', ['de'])]),
    item('b', all, [item('b1', all, [item('h', ['de'])])]),
  ];
  drag(items, 'en', 'b1', 'a', 1);
  assert.deepEqual(ids(items), [['a', ['a1', ['b1', ['h']], 'a2']], 'b']);
  drag(items, 'en', 'b1', null, 2);
  assert.deepEqual(ids(items), [['a', ['a1', 'a2']], 'b', ['b1', ['h']]]);
});

test('dragging an item back to where it was changes nothing', () => {
  const items = [item('a', all), item('h', ['de']), item('b', all)];
  assert.equal(drag(items, 'en', 'b', null, 1), false);
  assert.deepEqual(ids(items), ['a', 'h', 'b']);
});

test('names are those of the locale, if it has one', () => {
  assert.equal(getName(item('a', all), 'de'), 'a de');
  assert.equal(getName(item('a', all), 'fr'), 'a en');
});

test('finds ancestors', () => {
  const items = [item('a', all, [item('a1', all, [item('a11', all)])]), item('b', all)];
  assert.deepEqual(
    findAncestors(items, 'a11').map(i => i.id),
    ['a', 'a1']
  );
  assert.deepEqual(findAncestors(items, 'b'), []);
});

const statuses = (items, locale) =>
  project(items, locale).map(i =>
    i.children.length ? [i.id, i.status, i.children.map(c => [c.id, c.status])] : [i.id, i.status]
  );

test('unchanged items have no status', () => {
  const items = markAsSaved([item('a', all), item('b', ['de'])]);
  assert.deepEqual(statuses(items, 'de'), [
    ['a', null],
    ['b', null],
  ]);
  assert.deepEqual(serialize(items), {
    items: [
      { id: 'a', source_id: undefined, changes: null, children: [] },
      { id: 'b', source_id: undefined, changes: null, children: [] },
    ],
    deleted: [],
  });
});

test('changed items are edited, until the change is reverted', () => {
  const [a] = markAsSaved([{ ...item('a', all), data: { x: 1, y: 2 } }]);
  a.name = 'A';
  assert.deepEqual(statuses([a], 'en'), [['a', 'edited']]);
  assert.equal(serialize([a]).items[0].changes.name, 'A');

  a.name = undefined;
  a.data = { y: 2, x: 1 };
  a.locales = ['de', 'en'];
  assert.deepEqual(statuses([a], 'en'), [['a', null]]);
});

test('moved items are edited, until they are moved back', () => {
  const items = markAsSaved([item('a', all), item('b', all)]);
  drag(items, 'en', 'a', null, 1);
  assert.deepEqual(statuses(items, 'en'), [
    ['b', null],
    ['a', 'edited'],
  ]);
  drag(items, 'en', 'a', null, 0);
  assert.deepEqual(statuses(items, 'en'), [
    ['a', null],
    ['b', null],
  ]);
});

test('items are new in the locales that they were added to', () => {
  const [a] = markAsSaved([item('a', ['en'])]);
  a.locales = all;
  a.display.de = { name: 'a de' };
  assert.deepEqual(statuses([a], 'de'), [['a', 'new']]);
  assert.deepEqual(statuses([a], 'en'), [['a', 'edited']]);
  assert.deepEqual(statuses([{ ...item('n', all), isNew: true }], 'en'), [['n', 'new']]);
});

test('deleted items are displayed with their sub-items, and can be restored', () => {
  const items = markAsSaved([item('a', all, [item('a1', all), item('a2', ['de'])]), item('b', all)]);
  items[0].isDeleted = true;
  assert.deepEqual(statuses(items, 'en'), [
    ['a', 'deleted', [['a1', 'deleted']]],
    ['b', null],
  ]);
  assert.deepEqual(
    project(items, 'en').map(i => [i.canBeRestored, i.children.map(c => c.canBeRestored)]),
    [
      [true, [false]],
      [false, []],
    ]
  );
  assert.deepEqual(serialize(items).deleted, ['a', 'a1', 'a2']);
  assert.deepEqual(
    serialize(items).items.map(i => i.id),
    ['b']
  );

  restore(items[0], 'en');
  assert.deepEqual(statuses(items, 'en'), [
    ['a', null, [['a1', null]]],
    ['b', null],
  ]);
  assert.deepEqual(serialize(items).deleted, []);
});

test('items removed from a locale are displayed there, and can be restored', () => {
  const items = markAsSaved([item('a', all, [item('a1', all), item('a2', ['de'])])]);
  const [a] = items;
  [a, ...a.children].forEach(i => (i.locales = i.locales.filter(l => l !== 'de')));
  delete a.display.de;

  assert.deepEqual(statuses(items, 'de'), [
    [
      'a',
      'deleted',
      [
        ['a1', 'deleted'],
        ['a2', 'deleted'],
      ],
    ],
  ]);
  assert.deepEqual(statuses(items, 'en'), [['a', 'edited', [['a1', 'edited']]]]);
  assert.equal(project(items, 'de')[0].name, 'a de');
  assert.deepEqual(serialize(items).deleted, ['a2']); // Not in any other locale

  restore(a, 'de');
  assert.deepEqual(statuses(items, 'de'), [
    [
      'a',
      null,
      [
        ['a1', null],
        ['a2', null],
      ],
    ],
  ]);
  assert.deepEqual(serialize(items).deleted, []);
});

test('duplicates only have changes if they differ from the original', () => {
  const [a] = markAsSaved([item('a', all)]);
  const copy = { ...structuredClone(a), id: 'new-1', isNew: true, source_id: 'a' };
  assert.deepEqual(serialize([copy]).items[0], { id: null, source_id: 'a', changes: null, children: [] });
  copy.name = 'Copy';
  assert.equal(serialize([copy]).items[0].changes.name, 'Copy');

  // Not saved yet, so there's nothing to delete
  copy.isDeleted = true;
  assert.deepEqual(serialize([copy]), { items: [], deleted: [] });
});
