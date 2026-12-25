import { __ } from '@/shared/lib/i18n';
import { showErrorToast } from '@/shared/lib/toast';

// The theme is a look (modern/classic, one stylesheet each) and a mode (light/dark/system). The server
// renders both on <html>, and the inline script of master.blade.php sets the mode before the first paint.
const LEGACY_STORAGE_KEY = 'yaffa-color-mode';

const root = document.documentElement;
const systemDark = window.matchMedia('(prefers-color-scheme: dark)');

const applyMode = () => {
  let mode = root.dataset.themeMode;
  if (mode === 'system') {
    mode = systemDark.matches ? 'dark' : 'light';
  }
  root.setAttribute('data-coreui-theme', mode);
  // Charts redraw themselves in the colors of the new theme
  document.dispatchEvent(
    new CustomEvent('yaffa:colorModeChange', { detail: { mode } }),
  );
};

// Loads the stylesheet of a look without applying it: the current one stays in use
const loadLook = (look) =>
  new Promise((resolve, reject) => {
    const current = document.getElementById('theme-stylesheet');
    const next = current.cloneNode();
    next.media = 'not all';
    next.href = current.dataset[look];
    next.onload = () => resolve(next);
    next.onerror = () => {
      next.remove();
      reject(new Error(`Could not load the ${look} theme`));
    };
    current.after(next);
  });

const saveTheme = async (theme) => {
  await window.axios.put(window.route('api.v1.users.me.theme'), { theme });
  root.removeAttribute('data-theme-unset');
  try {
    localStorage.removeItem(LEGACY_STORAGE_KEY);
  } catch {
    // localStorage unavailable (e.g. private browsing): nothing was stored there either
  }
};

// The page changes only after both steps that can fail (loading and saving), so there is nothing to undo
const changeTheme = async (theme) => {
  const [look, mode] = theme.split('-');
  const current = document.getElementById('theme-stylesheet');
  const next = look === root.dataset.themeLook ? null : await loadLook(look);
  try {
    await saveTheme(theme);
  } catch (error) {
    next?.remove();
    throw error;
  }
  if (next) {
    next.removeAttribute('media');
    current.remove();
  }
  root.dataset.themeLook = look;
  root.dataset.themeMode = mode;
  applyMode();
};

// Before themes existed, the color mode was stored in the browser: it becomes the theme of the user
const adoptLegacyMode = async (select) => {
  let stored;
  try {
    stored = localStorage.getItem(LEGACY_STORAGE_KEY);
  } catch {
    return;
  }
  if (!['light', 'dark'].includes(stored)) {
    return;
  }
  select.value = `classic-${stored}`;
  // Not shown to the user: it is tried again on the next page
  await saveTheme(select.value).catch(() => {});
};

export const initializeTheme = () => {
  systemDark.addEventListener('change', () => {
    if (root.dataset.themeMode === 'system') {
      applyMode();
    }
  });

  const select = document.getElementById('theme-select');
  if (!select) {
    return;
  }

  const adoption = root.hasAttribute('data-theme-unset')
    ? adoptLegacyMode(select)
    : null;

  let saved = select.value;
  select.addEventListener('change', async () => {
    select.disabled = true;
    try {
      // The choice of the user has to be saved last
      await adoption;
      await changeTheme(select.value);
      saved = select.value;
    } catch {
      select.value = saved;
      showErrorToast(__('Could not change the theme.'));
    } finally {
      select.disabled = false;
      select.focus();
    }
  });
};
