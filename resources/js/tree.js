// The tree contains the items of all locales. An item is only displayed in a locale
// if its ancestors are too, so items that are hidden in a locale have no visible sub-items.

export const walk = (items, callback) => {
  items.forEach(item => {
    callback(item);
    walk(item.children || [], callback);
  });
};

// The attributes that are sent to the server. Those of the locales are only combined there.
export const getAttributes = ({
  name,
  class: type,
  value,
  target,
  enabled,
  nestable,
  data,
  locales,
  translations,
}) => ({
  name,
  class: type,
  value,
  target,
  enabled,
  nestable,
  data,
  locales,
  translations,
});

const sortKeys = (key, value) =>
  value && typeof value === 'object' && !Array.isArray(value)
    ? Object.fromEntries(Object.entries(value).sort())
    : value;

// The order of locales and custom fields doesn't matter
const stringify = item => JSON.stringify({ ...getAttributes(item), locales: [...item.locales].sort() }, sortKeys);

// Remembers what's in the database, must be called before items are changed
export const markAsSaved = items => {
  walk(items, item => {
    item.saved = { attributes: stringify(item), locales: [...item.locales], display: { ...item.display } };
  });

  return items;
};

// Duplicates are also compared to the item that they're a duplicate of
export const isChanged = item => !item.saved || stringify(item) !== item.saved.attributes;

// Removed items are kept until the menu is saved, so that they're displayed and can be restored
export const isRemoved = item => !!item.isDeleted || !item.locales.length;

export const getSavedLocales = item => (item.isNew || !item.saved ? [] : item.saved.locales);

// Same as walk(), but without removed items and their sub-items
export const walkRemaining = (items, callback) => {
  items
    .filter(item => !isRemoved(item))
    .forEach(item => {
      callback(item);
      walkRemaining(item.children || [], callback);
    });
};

// Returns the changes that are sent to the server
export const serialize = items => {
  const deleted = [];

  const serializeItems = items =>
    items
      .filter(item => {
        if (isRemoved(item)) walk([item], ({ id, isNew }) => !isNew && deleted.push(id));
        return !isRemoved(item);
      })
      .map(item => ({
        id: item.isNew ? null : item.id,
        source_id: item.source_id,
        changes: isChanged(item) ? getAttributes(item) : null,
        children: serializeItems(item.children || []),
      }));

  return { items: serializeItems(items), deleted };
};

// Returns what will happen to the item in the given locale when the menu is saved
const getStatus = (item, locale, isParentDeleted) => {
  if (isParentDeleted || item.isDeleted || !item.locales.includes(locale)) return 'deleted';
  if (!getSavedLocales(item).includes(locale)) return 'new';

  return isChanged(item) || item.movedFrom ? 'edited' : null;
};

// Returns the item's name in the given locale, or in any other that it has one in
export const getName = ({ display, name }, locale) => (display[locale] || Object.values(display)[0] || { name }).name;

// Returns the list that the item is in
export const findSiblings = (items, id) => {
  if (items.some(item => item.id === id)) return items;

  for (const item of items) {
    const siblings = findSiblings(item.children || [], id);
    if (siblings) return siblings;
  }
};

export const findItem = (items, id) => (findSiblings(items, id) || []).find(item => item.id === id);

// Returns the ancestors of the item, starting from the root
export const findAncestors = (items, id) => {
  for (const item of items) {
    if (item.id === id) return [];

    const ancestors = findAncestors(item.children || [], id);
    if (ancestors) return [item, ...ancestors];
  }
};

// Returns where the item is, relative to its parent and the sibling above it
export const locate = (items, id) => {
  const siblings = findSiblings(items, id);
  const previous = siblings[siblings.findIndex(item => item.id === id) - 1];
  const parent = findAncestors(items, id).pop();

  return { parentId: parent && parent.id, previousId: previous && previous.id };
};

const getDepth = item => 1 + Math.max(0, ...(item.children || []).map(getDepth));

// Returns the items as they're displayed in one locale, including those that will be removed from it
export const project = (items, locale, isParentDeleted = false) =>
  items
    .filter(item => item.locales.includes(locale) || getSavedLocales(item).includes(locale))
    .map(item => {
      const status = getStatus(item, locale, isParentDeleted);
      const isDeleted = status === 'deleted';

      return {
        ...item,
        ...(item.display[locale] || item.saved.display[locale]),
        status,
        canBeRestored: isDeleted && !isParentDeleted,
        depth: getDepth(item),
        children: project(item.children || [], locale, isDeleted),
      };
    });

// Moves an item to where it was dragged to in one locale. Siblings that are hidden in that locale stay where they are.
export const moveItem = (items, visibleItems, id, locale) => {
  const { parentId, previousId } = locate(visibleItems, id);
  const before = locate(project(items, locale), id);
  if (before.parentId === parentId && before.previousId === previousId) return false;

  const origin = locate(items, id);
  const siblings = findSiblings(items, id);
  const [item] = siblings.splice(
    siblings.findIndex(item => item.id === id),
    1
  );

  const target = parentId === void 0 ? items : findItem(items, parentId).children;
  target.splice(target.findIndex(item => item.id === previousId) + 1, 0, item);

  // Only used to display that it was moved, so it doesn't matter that its former siblings may have been moved too
  const movedFrom = item.movedFrom || origin;
  const now = locate(items, id);
  item.movedFrom = movedFrom.parentId === now.parentId && movedFrom.previousId === now.previousId ? null : movedFrom;

  return true;
};

// Reverts removing an item, or removing it and its sub-items from one locale
export const restore = (item, locale) => {
  item.isDeleted = false;

  walk([item], item => {
    if (item.locales.includes(locale) || !getSavedLocales(item).includes(locale)) return;

    item.locales = [...item.locales, locale];
    item.display = { ...item.display, [locale]: item.saved.display[locale] };
  });
};
