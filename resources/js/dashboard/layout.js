/**
 * Pure functions on the dashboard layout: an ordered list of `{type, x, w}` on 12 columns. There is
 * no vertical position, because it depends on the height of the content. Widgets are placed in list
 * order, each as high as the widgets before it allow.
 */
const COLUMNS = 12;

const overlaps = (a, b) => a.x < b.x + b.w && b.x < a.x + a.w;

/**
 * Keep only what can be shown: known widgets, once each, not narrower than their minimum width, and
 * within the columns. A dismissed onboarding card is dropped.
 *
 * @param {Array} layout
 * @param {Object} widgets Registry of the widgets by type
 * @param {boolean} onboardingDismissed
 * @returns {Array} A new list
 */
export function normalizeLayout(layout, widgets, onboardingDismissed = false) {
  const seen = new Set();

  return layout
    .filter(({ type }) => {
      const keep =
        Object.hasOwn(widgets, type) &&
        !seen.has(type) &&
        !(type === 'onboarding' && onboardingDismissed);
      seen.add(type);

      return keep;
    })
    .map(({ type, x, w }) => {
      const width = Math.min(Math.max(w, widgets[type].minW), COLUMNS);

      return { type, x: Math.min(Math.max(x, 0), COLUMNS - width), w: width };
    });
}

/**
 * Put back the stored widgets that this version does not know, so saving does not delete them.
 *
 * @param {Array} layout The edited layout, with known widgets only
 * @param {Array} stored
 * @param {Object} widgets Registry of the widgets by type
 * @returns {Array} A new list, with the unknown widgets at their stored index if possible
 */
export function keepUnknown(layout, stored, widgets) {
  return stored.reduce(
    (result, item, index) =>
      Object.hasOwn(widgets, item.type)
        ? result
        : result.toSpliced(index, 0, item),
    [...layout],
  );
}

/**
 * @param {Array} nodes Items of gridstack, with the widget type as id
 * @returns {Array} Layout, from top to bottom, then from left to right
 */
export function serializeNodes(nodes) {
  return [...nodes]
    .sort((a, b) => a.y - b.y || a.x - b.x)
    .map(({ id, x, w }) => ({ type: id, x, w }));
}

export function isSameLayout(a, b) {
  return (
    a.length === b.length &&
    a.every(
      (item, index) =>
        item.type === b[index].type &&
        item.x === b[index].x &&
        item.w === b[index].w,
    )
  );
}

/**
 * Whether two layouts look the same on the grid. The order of two widgets matters there only if they
 * share a column.
 */
export function isSameArrangement(a, b) {
  const inB = new Map(b.map((item, index) => [item.type, { ...item, index }]));

  return (
    a.length === b.length &&
    a.every((item, index) => {
      const other = inB.get(item.type);

      return (
        other?.x === item.x &&
        other.w === item.w &&
        a
          .slice(0, index)
          .every(
            (previous) =>
              !overlaps(previous, item) ||
              inB.get(previous.type).index < other.index,
          )
      );
    })
  );
}

/**
 * Swap a widget with its neighbour in the list (phone view).
 *
 * @param {number} offset -1 or 1
 */
export function moveInList(layout, type, offset) {
  const from = layout.findIndex((item) => item.type === type);
  const to = from + offset;
  if (from < 0 || to < 0 || to >= layout.length) {
    return layout;
  }

  const result = [...layout];
  [result[from], result[to]] = [result[to], result[from]];

  return result;
}

/**
 * Change a widget with the keyboard: arrows move it, Shift + left/right change its width.
 *
 * @param {Array} layout
 * @param {string} type
 * @param {{key: string, shiftKey: boolean}} event
 * @param {number} minW
 * @returns {Array|null} The new layout, or null if the key does nothing here
 */
export function applyKey(layout, type, { key, shiftKey }, minW) {
  const index = layout.findIndex((item) => item.type === type);
  const item = layout[index];
  const step = { ArrowLeft: -1, ArrowRight: 1 }[key];

  if (step) {
    const changed = shiftKey
      ? {
          ...item,
          w: Math.min(Math.max(item.w + step, minW), COLUMNS - item.x),
        }
      : {
          ...item,
          x: Math.min(Math.max(item.x + step, 0), COLUMNS - item.w),
        };

    return layout.with(index, changed);
  }

  if (shiftKey || !['ArrowUp', 'ArrowDown'].includes(key)) {
    return null;
  }

  // Jump over the closest widget that shares a column
  const isNeighbour = (other) => other !== item && overlaps(other, item);
  const target =
    key === 'ArrowUp'
      ? layout.slice(0, index).findLastIndex(isNeighbour)
      : layout.findIndex((other, i) => i > index && isNeighbour(other));

  return target < 0
    ? layout
    : layout.toSpliced(index, 1).toSpliced(target, 0, item);
}

/**
 * Whether the gallery offers a widget to this user.
 */
export function isAvailable(widget) {
  return widget.available?.() ?? true;
}

/**
 * Types of the widgets to mark as new: announced and available ones that the user has not seen in
 * the gallery yet.
 */
export function newWidgetTypes(widgets, seen) {
  return Object.keys(widgets).filter(
    (type) =>
      widgets[type].announce &&
      isAvailable(widgets[type]) &&
      !seen.includes(type),
  );
}
