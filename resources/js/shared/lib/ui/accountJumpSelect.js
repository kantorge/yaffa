import { __ } from '@/shared/lib/i18n/translate';
import {
  accountUsage,
  activeAccountOptions,
  loadSelectData,
} from '@/shared/lib/select-data';
import { createLocalSelect } from '@/shared/lib/tom-select';

/**
 * Make the "Select account to open" select of the sidebar searchable, with the most used accounts first.
 * Opening the account is left to the change listener of the <select> (app.js), which Tom Select keeps in sync.
 */
export function initializeAccountJumpSelect(element) {
  // The accounts rendered by the server, for when the usage data cannot be loaded
  const unranked = {
    accounts: [...element.options]
      .filter((option) => option.value)
      .map((option) => ({
        id: Number(option.value),
        name: option.text,
        active: true,
      })),
    usage: { standard: [], investment: [] },
  };
  let data = null;

  const select = createLocalSelect(element, {
    ...activeAccountOptions(() => data, accountUsage, { total: Infinity }),
    placeholder: __('Select account to open'),
    allowClear: false,
    emptyText: () => (data ? __('No results found') : __('Loading accounts…')),
  });

  // This select is on every page, so its data is only requested once it is used
  const load = async () => {
    const loaded = await loadSelectData().catch(() => unranked);
    if (loaded === data) {
      return;
    }
    data = loaded;
    if (select.isOpen) {
      select.load(select.inputValue());
      select.refreshOptions(false);
    }
  };
  select.on('dropdown_open', load);

  // Coming back with the browser's Back button: the account can be picked again
  window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
      select.clear(true);
    }
  });
}
