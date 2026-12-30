// Behaviour of every help button (InfoPopover.vue and <x-help-popover>): opens on mouse hover, click,
// tap, Enter or Space. A hover preview closes when the mouse leaves both the button and the popover;
// a click pins it until a second click, a click outside, Escape, or tabbing away. One delegated set
// of listeners, so markup rendered later (Vue, DataTables) needs no initialisation.

const TRIGGER = '[data-help-content]';

// Time to move the mouse across the gap from the button into the popover
const HOVER_CLOSE_DELAY = 150;

let open = null;
let closeTimer = null;

export function closeHelpPopover(trigger = open?.trigger) {
  if (!open || open.trigger !== trigger) {
    return;
  }

  clearTimeout(closeTimer);
  const { popover, describedBy } = open;
  open = null;

  // Disposing a popover that holds the focus would drop it to the body; when the focus is
  // elsewhere, leave it alone
  if (popover.tip?.contains(document.activeElement)) {
    trigger.focus();
  }

  popover.dispose();

  trigger.setAttribute('aria-expanded', 'false');
  // Bootstrap overwrites aria-describedby while the popover is shown
  if (describedBy) {
    trigger.setAttribute('aria-describedby', describedBy);
  }
}

function openHelpPopover(trigger, pinned) {
  // Bootstrap shows nothing for empty content, so there is nothing to track either
  if (!trigger.dataset.helpContent) {
    return;
  }

  const describedBy = trigger.getAttribute('aria-describedby');
  const popover = new window.bootstrap.Popover(trigger, {
    content: trigger.dataset.helpContent,
    placement: trigger.dataset.helpPlacement || 'top',
    // Inside a modal the popover has to stay within its focus trap
    container: trigger.closest('.modal') || document.body,
    customClass: 'help-popover',
    trigger: 'manual',
    // Disposing in the middle of a fade throws in Bootstrap
    animation: false,
  });

  popover.show();
  // Focusable by script and mouse, so that clicking into the text is not "focus left the help"
  popover.tip.setAttribute('tabindex', '-1');
  trigger.setAttribute('aria-expanded', 'true');
  open = { trigger, popover, describedBy, pinned };
}

export function installHelpPopovers() {
  // Capture phase: a help button in a clickable card header must not also toggle the card
  document.addEventListener(
    'click',
    (event) => {
      const trigger = event.target.closest(TRIGGER);

      if (!trigger) {
        if (!event.target.closest('.help-popover')) {
          closeHelpPopover();
        }
        return;
      }

      event.preventDefault();
      event.stopPropagation();

      if (open?.trigger === trigger && !open.pinned) {
        clearTimeout(closeTimer);
        open.pinned = true;
        return;
      }

      const wasOpen = open?.trigger === trigger;
      closeHelpPopover();
      if (!wasOpen) {
        openHelpPopover(trigger, true);
      }
    },
    true,
  );

  const isOnOpenHelp = (element) =>
    Boolean(element) &&
    (open?.trigger.contains(element) ||
      Boolean(element.closest('.help-popover')));

  // Hover is for the mouse only: touch and pen go through the click listener
  document.addEventListener('pointerover', (event) => {
    if (event.pointerType !== 'mouse') {
      return;
    }

    if (isOnOpenHelp(event.target)) {
      clearTimeout(closeTimer);
      return;
    }

    const trigger = event.target.closest(TRIGGER);

    // Moving between the button and its icon is not a new hover (it would undo Escape)
    if (!trigger || trigger.contains(event.relatedTarget) || open?.pinned) {
      return;
    }

    closeHelpPopover();
    openHelpPopover(trigger, false);
  });

  document.addEventListener('pointerout', (event) => {
    if (
      event.pointerType !== 'mouse' ||
      !open ||
      open.pinned ||
      !isOnOpenHelp(event.target) ||
      isOnOpenHelp(event.relatedTarget)
    ) {
      return;
    }

    clearTimeout(closeTimer);
    closeTimer = setTimeout(() => closeHelpPopover(), HOVER_CLOSE_DELAY);
  });

  // Capture phase: Escape closes the popover only, not the modal around it
  document.addEventListener(
    'keydown',
    (event) => {
      if (event.key === 'Escape' && open) {
        event.stopPropagation();
        closeHelpPopover();
      }
    },
    true,
  );

  // relatedTarget is null when the focus goes nowhere: that is leaving too
  document.addEventListener('focusout', (event) => {
    if (
      open &&
      isOnOpenHelp(event.target) &&
      !isOnOpenHelp(event.relatedTarget)
    ) {
      closeHelpPopover();
    }
  });

  // A modal can be closed from code, which none of the above would notice
  document.addEventListener('hidden.coreui.modal', (event) => {
    if (open && event.target.contains(open.trigger)) {
      closeHelpPopover();
    }
  });
}
