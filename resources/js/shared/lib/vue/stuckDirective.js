const cleanups = new WeakMap();

/**
 * Vue directive for a `position: sticky` element: sets the `data-stuck` attribute while the element is held at the
 * edge of the screen, so that it can be styled only then. The edge (top or bottom) and its offset come from the CSS,
 * and are read again when the window is resized, and when the focus enters or leaves the element (:focus-within).
 */
export const stuck = {
  mounted(el) {
    let observer;
    let observedEdge;

    const observe = () => {
      const style = getComputedStyle(el);
      const atBottom = style.bottom !== 'auto';
      const offset = parseFloat(atBottom ? style.bottom : style.top) || 0;
      // The observed area ends 1px before the position where the element sticks, and is endless on the other side
      const edge = `${-(offset + 1)}px`;

      if (edge === observedEdge) {
        return;
      }
      observedEdge = edge;
      observer?.disconnect();

      observer = new IntersectionObserver(
        ([entry]) => {
          const { boundingClientRect: box, rootBounds: area } = entry;

          el.toggleAttribute(
            'data-stuck',
            atBottom ? box.bottom > area.bottom : box.top < area.top,
          );
        },
        {
          rootMargin: atBottom
            ? `100000px 0px ${edge} 0px`
            : `${edge} 0px 100000px 0px`,
          threshold: [0, 1],
        },
      );
      observer.observe(el);
    };

    // Once the focus has settled: during focusout it is nowhere yet
    const observeAfterFocus = () =>
      requestAnimationFrame(() => el.isConnected && observe());

    observe();
    window.addEventListener('resize', observe);
    el.addEventListener('focusin', observeAfterFocus);
    el.addEventListener('focusout', observeAfterFocus);
    cleanups.set(el, () => {
      window.removeEventListener('resize', observe);
      observer.disconnect();
    });
  },

  unmounted(el) {
    cleanups.get(el)?.();
  },
};
