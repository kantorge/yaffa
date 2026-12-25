/**
 * Keeps the column headers of vertically scrolling tables above their columns. DataTables puts them
 * in a table of their own, with a fixed width that is only updated on draw, or on resize if autoWidth
 * is on. The body can change its column widths later, too: on resize, or when the web font arrives.
 */
function realign(scroller) {
  const table = scroller.querySelector('.dt-scroll-body table');
  const row = table?.querySelector('tbody tr');
  const headers = [...scroller.querySelectorAll('.dt-scroll-head thead th')];

  // Hidden, without data (one cell for all columns), or with grouped headers
  if (!row?.offsetWidth || row.children.length !== headers.length) {
    return;
  }

  const isOff = headers.some(
    (header, index) =>
      Math.abs(
        header.getBoundingClientRect().left -
          row.children[index].getBoundingClientRect().left,
      ) > 1,
  );
  if (isOff) {
    $(table).DataTable().columns.adjust();
  }
}

export function installScrollHeaderAlignment() {
  const observer = new ResizeObserver((entries) =>
    // In the next frame, as the adjustment itself resizes the tables
    requestAnimationFrame(() =>
      new Set(
        entries.map(({ target }) => target.closest('.dt-scroll')),
      ).forEach((scroller) => scroller && realign(scroller)),
    ),
  );

  $(document).on('init.dt', ({ target }) => {
    if (target.closest('.dt-scroll-body')) {
      observer.observe(target);
    }
  });

  document.fonts.ready.then(() =>
    document.querySelectorAll('.dt-scroll').forEach(realign),
  );
}
