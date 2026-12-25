import './bootstrap';
import { initializeDataTablesI18n } from '@/shared/lib/i18n/datatables';
import { initializeSidebarVisibilityPersistence } from '@/shared/lib/ui/sidebarVisibilityPersistence';
import { initializeTheme } from '@/shared/lib/ui/theme';
import { confirmAction } from '@/shared/lib/confirm';
import { installHelpPopovers } from '@/shared/lib/help/popover';
import { installScrollHeaderAlignment } from '@/shared/lib/datatable/scrollHeaders';

// One glob map for all .js files under resources/js
// Exclude files that are statically imported to avoid redundant dynamic imports
const modules = import.meta.glob([
  './**/*.js',
  '!./**/*.test.js',
  '!./bootstrap.js',
  '!./shared/lib/i18n/**/*.js',
  '!./shared/lib/confirm/**/*.js',
  '!./shared/lib/toast/**/*.js',
  '!./shared/lib/vue/installRouteGlobal.js',
  '!./shared/lib/notifications/displayNotifications.js',
  '!./shared/lib/ui/theme.js',
  '!./shared/lib/ui/sidebarVisibilityPersistence.js',
  '!./shared/lib/help/**/*.js',
  '!./shared/lib/datatable/scrollHeaders.js',
]);

// Delegated listeners on document: safe to install before the DOM is ready
installHelpPopovers();
installScrollHeaderAlignment();

const dataTablesI18nReady = initializeDataTablesI18n(
  window.YAFFA?.userSettings?.language || window.YAFFA?.language,
).catch(() => null);

const loadModule = async (path) => {
  await dataTablesI18nReady;

  // normalize to "./foo/bar.js"
  const withDot = path.startsWith('./') ? path : `./${path}`;
  const key = withDot.endsWith('.js') ? withDot : `${withDot}.js`;
  if (modules[key]) {
    modules[key]();
  }
};

// The server decides which modules this page needs (see resources/js/page-modules.json and
// App\Support\PageModules) and preloads them, so they are usually downloaded by now.
document
  .querySelector('meta[name="yaffa-page-modules"]')
  ?.content.split(' ')
  .filter(Boolean)
  .forEach(loadModule);

if (document.readyState === 'loading') {
  document.addEventListener(
    'DOMContentLoaded',
    initializeSidebarVisibilityPersistence,
  );
  document.addEventListener('DOMContentLoaded', initializeTheme);
} else {
  initializeSidebarVisibilityPersistence();
  initializeTheme();
}

// Clear button of the shared sidebar table search (tablefilter-sidebar-search.blade.php).
// Firing input/keyup lets whatever search listener the page registered redraw its table.
document.addEventListener('click', (event) => {
  if (!event.target.closest('[data-table-search-clear]')) {
    return;
  }

  const input = document.getElementById('table_filter_search_text');
  if (!input) {
    return;
  }

  input.value = '';
  input.dispatchEvent(new Event('input', { bubbles: true }));
  input.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));
});

// The "pre-render" class (see master.blade.php and _layout.scss) disables the sidebar/
// wrapper layout transition for the very first style/layout pass, since geometry other CSS
// (and CoreUI's own JS) derives from .sidebar-family elements isn't stable until then. Two
// animation frames is enough for that first pass to settle before re-enabling the transition
// for later, user-triggered toggles.
requestAnimationFrame(() => {
  requestAnimationFrame(() => {
    document.body.classList.remove('pre-render');
  });
});

// Notifications
import '@/shared/lib/notifications/displayNotifications';

// jQuery handlers...
$(function () {
  // Generally available account selector
  $('#jump_to_account').on('change', function () {
    if (this.value === '') {
      return false;
    }
    window.location.href = route('account-entity.show', {
      account_entity: this.value,
    });
  });

  // Generally available cancel button with confirmation, only asked when the form is dirty
  $('.cancel.confirm-needed').each(function () {
    const $form = $(this).closest('form');
    if ($form.length) {
      $form.data('initialState', $form.serialize());
    }
  });

  $('.cancel.confirm-needed').on('click', function (event) {
    event.preventDefault();

    const href = this.href;
    const $form = $(this).closest('form');
    const isDirty =
      $form.length && $form.serialize() !== $form.data('initialState');

    if (!isDirty) {
      window.location.href = href;
      return;
    }

    confirmAction(__('Are you sure to abandon this form?'), {
      icon: 'warning',
    }).then((result) => {
      if (result.isConfirmed) {
        window.location.href = href;
      }
    });
  });
});

/**
 * Display current Bootstrap breakpoint in local environment
 */
if (import.meta.env.DEV) {
  (function () {
    const breakpointLabel = document.getElementById('breakpoint-label');
    if (!breakpointLabel) {
      return;
    }

    const getBreakpoint = () => {
      const width = window.innerWidth;
      if (width < 576) return 'xs';
      if (width < 768) return 'sm';
      if (width < 992) return 'md';
      if (width < 1200) return 'lg';
      if (width < 1400) return 'xl';
      return 'xxl';
    };

    const updateBreakpoint = () => {
      breakpointLabel.textContent = getBreakpoint();
    };

    updateBreakpoint();
    window.addEventListener('resize', updateBreakpoint);
  })();
}
