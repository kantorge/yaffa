import '../sass/app.scss';
import './bootstrap';
import { initializeDataTablesI18n } from '@/shared/lib/i18n/datatables';
import { initializeSidebarVisibilityPersistence } from '@/shared/lib/ui/sidebarVisibilityPersistence';
import { initializeColorMode } from '@/shared/lib/ui/colorMode';
import { confirmAction } from '@/shared/lib/confirm';
import { installHelpPopovers } from '@/shared/lib/help/popover';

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
  '!./shared/lib/ui/colorMode.js',
  '!./shared/lib/ui/sidebarVisibilityPersistence.js',
  '!./shared/lib/help/**/*.js',
]);

// Delegated listeners on document: safe to install before the DOM is ready
installHelpPopovers();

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

const routeMap = new Map([
  ['home', 'dashboard/index'],
  ['account-groups.index', 'account-groups/index'],
  ['payees.merge.form', 'payee/merge'],
  ['payees.auto-record-candidates', 'payee/candidates'],
  ['account.history', 'account/history'],
  ['categories.index', 'categories/index'],
  ['categories.show', 'categories/show'],
  ['ai-hints.index', 'ai-hints/index'],
  ['category-learning.index', 'category-learning/index'],
  ['categories.create', 'categories/form'],
  ['categories.edit', 'categories/form'],
  ['categories.merge.form', 'categories/merge'],
  ['currencies.index', 'currencies/index'],
  ['currency-rate.index', 'currency-rates/index'],
  ['inflation-rates.index', 'inflation-rates/index'],
  ['investment-groups.index', 'investment-groups/index'],
  ['investments.index', 'investments/index'],
  ['investments.create', 'investments/form'],
  ['investments.edit', 'investments/form'],
  ['investments.show', 'investments/show'],
  ['investment-price.list', 'investment-price/list'],
  ['report.schedules', 'reports/schedules'],
  ['reports.cashflow', 'reports/cashflow'],
  ['reports.budgetchart', 'reports/budgetchart'],
  ['reports.transactions', 'reports/transactions'],
  ['reports.investment_timeline', 'reports/investment-timeline'],
  ['search', 'search/search'],
  ['import.index', 'import/index'],
  ['ai-documents.index', 'ai-documents/index'],
  ['ai-documents.show', 'ai-documents/show'],
  ['register', 'auth/register'],
  ['login', 'auth/login'],
  ['tags.index', 'tags/index'],
  ['transaction-templates.index', 'transaction-templates/index'],
  ['user.settings', 'user/settings'],
  ['user.ai-settings', 'user/settings'],
  ['user.investment-provider-settings', 'user/settings'],
  ['user.maintenance', 'user/maintenance'],
]);

// Generic loader
const current = route().current();
if (routeMap.has(current)) {
  loadModule(routeMap.get(current));
}

// More specific loaders
const createFromDraftPath = new URL(
  route('transactions.createFromDraft'),
  window.location.origin,
).pathname;
const currentPath = window.location.pathname;

if (currentPath === createFromDraftPath) {
  if (document.querySelector('transaction-container-investment')) {
    loadModule('transactions/investment');
  } else {
    loadModule('transactions/standard');
  }
}

if (
  current === 'account-entity.index' &&
  ['account', 'payee'].includes(route().params.type)
) {
  loadModule(`${route().params.type}/index`);
}

if (current === 'account-entity.show') {
  loadModule(
    document.getElementById('payeeShow') ? 'payee/show' : 'account/show',
  );
}

if (
  (current === 'account-entity.create' || current === 'account-entity.edit') &&
  route().params.type === 'account'
) {
  loadModule('account/form');
}

if (
  current === 'transaction.create' &&
  ['standard', 'investment'].includes(route().params.type)
) {
  loadModule(`transactions/${route().params.type}`);
}

if (
  current === 'transaction.open' &&
  ['edit', 'clone', 'enter', 'replace', 'template'].includes(
    route().params.action,
  )
) {
  loadModule(`transactions/${window.transaction.config_type}`);
}

if (
  current === 'transaction-templates.create' &&
  ['standard', 'investment'].includes(route().params.type)
) {
  loadModule(`transactions/${route().params.type}`);
}

if (current === 'transaction-templates.edit') {
  loadModule(`transactions/${window.transaction.config_type}`);
}

if (
  current === 'transaction.open' &&
  ['show'].includes(route().params.action)
) {
  loadModule('transactions/show');
}

if (document.readyState === 'loading') {
  document.addEventListener(
    'DOMContentLoaded',
    initializeSidebarVisibilityPersistence,
  );
  document.addEventListener('DOMContentLoaded', initializeColorMode);
} else {
  initializeSidebarVisibilityPersistence();
  initializeColorMode();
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

/**
 * The scripts below are needed only if the application is in sandbox mode, or configured to use related features.
 */
if (window.YAFFA.config.sandbox_mode) {
  if (current !== 'login') {
    loadModule('sandbox-components/reset-timer');
  } else {
    loadModule('sandbox-components/login-helper');
  }
}
