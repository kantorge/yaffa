<template>
  <widget-card
    id="widgetScheduleCalendar"
    :title="__('widget.scheduleCalendar.cardTitle')"
    :state="state"
    :message="state === 'empty' ? __('widget.scheduleCalendar.empty') : null"
    @close="disposeActivePopover"
  >
    <div class="card-body">
      <FullCalendar
        ref="calendar"
        class="custom-calendar"
        :options="calendarOptions"
      >
        <template #eventContent="arg">
          <i
            :class="
              getTransactionIconClasses(arg.event.extendedProps.transaction)
            "
          ></i>
        </template>
      </FullCalendar>
    </div>
  </widget-card>
</template>

<script>
  import {
    escapeHtml,
    escapeHtmlWithLineBreaks,
    getTransactionTypeConfig,
    parseIsoDate,
  } from '@/shared/lib/helpers';
  import {
    __,
    toFormattedCurrency,
    toFormattedNumber,
  } from '@/shared/lib/i18n';
  import * as toastHelpers from '@/shared/lib/toast';
  import WidgetCard from '@/shared/ui/WidgetCard.vue';
  import FullCalendar from '@fullcalendar/vue3';
  import dayGridPlugin from '@fullcalendar/daygrid';
  import esLocale from '@fullcalendar/core/locales/es';
  import frLocale from '@fullcalendar/core/locales/fr';
  import huLocale from '@fullcalendar/core/locales/hu';
  import plLocale from '@fullcalendar/core/locales/pl';

  const calendarLocales = [esLocale, frLocale, huLocale, plLocale];

  export default {
    components: {
      FullCalendar,
      WidgetCard,
    },

    props: {
      locale: {
        type: String,
        default: window.YAFFA.userSettings.locale,
      },
      language: {
        type: String,
        default: window.YAFFA.userSettings.language,
      },
    },

    data() {
      return {
        // State of WidgetCard
        state: 'loading',
        refreshing: false,
        latestRequestId: 0,
        transactions: [],
        minDate: null,
        maxDate: null,
        activePopover: null,
        activePopoverTrigger: null,
        popoverHideTimer: null,
        popoverHideDelayMs: 1500,
        skipInstanceBusy: false,
      };
    },

    computed: {
      // One FullCalendar "event" per matching transaction; FullCalendar
      // groups these by day itself, so no manual per-day aggregation is
      // needed the way the old day-content slot required.
      calendarEvents() {
        return this.transactions.map((item) => ({
          id: String(item.key),
          start: item.dates,
          allDay: true,
          extendedProps: {
            transaction: item.customData,
          },
        }));
      },

      // FullCalendar's validRange.end is exclusive, while maxDate (see
      // updateCalendarRange) is the last calendar day of the target month -
      // push the boundary one day later so that day stays reachable.
      validRange() {
        if (!this.minDate || !this.maxDate) {
          return undefined;
        }

        return {
          start: this.minDate,
          end: new Date(
            this.maxDate.getFullYear(),
            this.maxDate.getMonth(),
            this.maxDate.getDate() + 1,
          ),
        };
      },

      calendarOptions() {
        return {
          plugins: [dayGridPlugin],
          initialView: 'dayGridMonth',
          headerToolbar: {
            left: 'prev',
            center: 'title',
            right: 'next',
          },
          firstDay: 1,
          height: 'auto',
          // Always six weeks, so the height does not change with the month
          fixedWeekCount: true,
          dayMaxEvents: false,
          dayHeaderFormat: { weekday: 'short' },
          locale: this.language,
          locales: calendarLocales,
          events: this.calendarEvents,
          validRange: this.validRange,
          datesSet: this.onDatesSet,
          eventClick: this.onEventClick,
          eventDidMount: this.onEventDidMount,
        };
      },
    },

    created() {
      this.loadTransactions();
      window.addEventListener(
        'transaction-created',
        this.handleTransactionCreated,
      );
    },

    beforeUnmount() {
      window.removeEventListener(
        'transaction-created',
        this.handleTransactionCreated,
      );
      this.disposeActivePopover();
    },

    methods: {
      getTransactionIconClasses(transaction) {
        if (!transaction) {
          return [];
        }

        const typeConfig = getTransactionTypeConfig(
          transaction.transaction_type,
        );

        if (typeConfig.category === 'standard') {
          if (transaction.transaction_type === 'withdrawal') {
            return ['fa', 'fa-circle-minus', 'text-danger'];
          }
          if (transaction.transaction_type === 'deposit') {
            return ['fa', 'fa-circle-plus', 'text-success'];
          }
          if (transaction.transaction_type === 'transfer') {
            return ['fa', 'fa-exchange-alt', 'text-primary'];
          }
        }

        if (typeConfig.category === 'investment') {
          return ['fa', 'fa-chart-line', 'text-primary'];
        }

        return ['fa', 'fa-circle', 'text-muted'];
      },
      getTransactionById(id) {
        const transactionId = Number(id);

        return (
          this.transactions.find(
            (attribute) => Number(attribute.customData?.id) === transactionId,
          )?.customData || null
        );
      },
      getTransactionLabel(transaction) {
        if (!transaction) {
          return '';
        }

        if (transaction.config_type === 'standard') {
          const type =
            transaction.transaction_type.charAt(0).toUpperCase() +
            transaction.transaction_type.slice(1);

          return this.__('widget.scheduleCalendar.transactionLabel', {
            type: __(type),
            amount: toFormattedCurrency(
              transaction.config.amount_to,
              this.locale,
              transaction.transaction_currency,
            ),
            fromAccount: transaction.config.account_from.name,
            toAccount: transaction.config.account_to.name,
          });
        }

        if (transaction.config_type === 'investment') {
          const typeConfig = getTransactionTypeConfig(
            transaction.transaction_type,
          );
          const investmentName = transaction.config?.investment?.name;
          const accountName = transaction.config?.account?.name;
          const quantity = transaction.config?.quantity;

          let label = `${this.__(typeConfig.label)}: ${investmentName || this.__('Not set')}`;

          if (accountName) {
            label += `\n${this.__('Account')}: ${accountName}`;
          }

          if (quantity !== null && quantity !== undefined) {
            label += `\n${this.__('Quantity')}: ${toFormattedNumber(quantity, this.locale)}`;
          }

          return label;
        }

        return '';
      },
      getPopoverContent(transaction) {
        const label = escapeHtmlWithLineBreaks(
          this.getTransactionLabel(transaction),
        );

        return `
      <div class="schedule-calendar-popover-content">
        <div class="schedule-calendar-popover-header">
          <button
            type="button"
            class="btn-close btn-close-white schedule-calendar-popover-close"
            data-schedule-calendar-action="close"
            title="${escapeHtml(this.__('Close'))}"
            aria-label="${escapeHtml(this.__('Close'))}"
          ></button>
        </div>
        <div class="schedule-calendar-popover-label">${label}</div>
        <div class="schedule-calendar-popover-actions">
          <button
            type="button"
            class="btn btn-sm btn-warning"
            data-schedule-calendar-action="skip"
            data-transaction-id="${transaction.id}"
            title="${escapeHtml(this.__('Skip schedule instance'))}"
          >
            <i class="fa fa-fw fa-fast-forward"></i>
          </button>
          <button
            type="button"
            class="btn btn-sm btn-success"
            data-schedule-calendar-action="enter"
            data-transaction-id="${transaction.id}"
            title="${escapeHtml(this.__('Enter schedule instance'))}"
          >
            <i class="fa fa-fw fa-calendar-plus"></i>
          </button>
        </div>
      </div>
    `;
      },
      clearPopoverHideTimer() {
        if (!this.popoverHideTimer) {
          return;
        }

        clearTimeout(this.popoverHideTimer);
        this.popoverHideTimer = null;
      },
      schedulePopoverHide() {
        this.clearPopoverHideTimer();
        this.popoverHideTimer = setTimeout(() => {
          this.disposeActivePopover();
        }, this.popoverHideDelayMs);
      },
      detachPopoverListeners() {
        const tip = this.getPopoverTipElement();
        if (!tip) {
          return;
        }

        tip.removeEventListener('click', this.onPopoverActionClick);
        tip.removeEventListener('mouseenter', this.clearPopoverHideTimer);
        tip.removeEventListener('mouseleave', this.schedulePopoverHide);
        tip.removeEventListener('focusin', this.clearPopoverHideTimer);
        tip.removeEventListener('focusout', this.schedulePopoverHide);
      },
      // The only way the popover is closed. Bootstrap's hide() is not used, because it is
      // animated: its deferred callback throws if the instance is disposed in the meantime (e.g.
      // when the list is reloaded right after skipping an instance).
      disposeActivePopover() {
        this.clearPopoverHideTimer();

        if (!this.activePopover) {
          return;
        }

        this.detachPopoverListeners();
        this.activePopover.dispose();
        this.activePopover = null;
        this.activePopoverTrigger = null;
      },
      showPopover(triggerElement, transaction) {
        // While the list is reloading, the items on screen can be outdated (e.g. just skipped)
        if (!triggerElement || !transaction || this.refreshing) {
          return;
        }

        const shouldRecreatePopover =
          !this.activePopover || this.activePopoverTrigger !== triggerElement;

        this.clearPopoverHideTimer();

        if (shouldRecreatePopover) {
          this.disposeActivePopover();

          this.activePopover = new window.bootstrap.Popover(triggerElement, {
            container: 'body',
            content: this.getPopoverContent(transaction),
            customClass: 'schedule-calendar-popover',
            html: true,
            placement: 'top',
            fallbackPlacements: ['top', 'right', 'left', 'bottom'],
            popperConfig(defaultBsPopperConfig) {
              return {
                ...defaultBsPopperConfig,
                modifiers: [
                  ...(defaultBsPopperConfig?.modifiers || []),
                  {
                    name: 'offset',
                    options: {
                      offset: [0, 8],
                    },
                  },
                ],
              };
            },
            sanitize: false,
            trigger: 'manual',
          });
          this.activePopoverTrigger = triggerElement;
        } else if (this.getPopoverTipElement()?.classList.contains('show')) {
          // Already open: hover, focus and click all end up here, and a repeated show() makes
          // Bootstrap close the popover.
          return;
        }

        this.activePopover.show();

        const tip = this.getPopoverTipElement();
        if (tip) {
          tip.addEventListener('click', this.onPopoverActionClick);
          tip.addEventListener('mouseenter', this.clearPopoverHideTimer);
          tip.addEventListener('mouseleave', this.schedulePopoverHide);
          tip.addEventListener('focusin', this.clearPopoverHideTimer);
          tip.addEventListener('focusout', this.schedulePopoverHide);
        }
      },
      getPopoverTipElement() {
        if (!this.activePopover) {
          return null;
        }

        if (typeof this.activePopover.getTipElement === 'function') {
          return this.activePopover.getTipElement();
        }

        return this.activePopover.tip || null;
      },
      // FullCalendar's own click handling for the event wrapper - the
      // eventContent slot renders a plain, non-interactive icon (see template)
      // so there's no nested interactive element inside FullCalendar's own
      // <a> wrapper.
      onEventClick(clickInfo) {
        this.showPopover(
          clickInfo.el,
          clickInfo.event.extendedProps.transaction,
        );
      },
      // Gives the FullCalendar-rendered event wrapper a single accessible
      // label and keyboard operability, since FullCalendar itself doesn't
      // add either by default.
      onEventDidMount(info) {
        const transaction = info.event.extendedProps.transaction;
        if (!transaction) {
          return;
        }

        info.el.setAttribute(
          'aria-label',
          this.getTransactionLabel(transaction),
        );
        info.el.setAttribute('tabindex', '0');
        info.el.addEventListener('keydown', (event) => {
          if (event.key !== 'Enter' && event.key !== ' ') {
            return;
          }

          event.preventDefault();
          this.showPopover(info.el, transaction);
        });

        // Hover/focus opens the popover immediately, like the rest of the
        // app's tooltips - eventClick above covers touch/mouse-click too.
        info.el.addEventListener('mouseenter', () => {
          this.showPopover(info.el, transaction);
        });
        info.el.addEventListener('mouseleave', () => {
          this.schedulePopoverHide();
        });
        info.el.addEventListener('focus', () => {
          this.showPopover(info.el, transaction);
        });
        info.el.addEventListener('blur', () => {
          this.schedulePopoverHide();
        });
      },
      async skipInstance(transactionId, buttonElement = null) {
        if (this.skipInstanceBusy) {
          return;
        }

        this.skipInstanceBusy = true;
        const id = Number(transactionId);
        const originalButtonContent = buttonElement?.innerHTML || null;

        try {
          if (buttonElement) {
            buttonElement.disabled = true;
            buttonElement.innerHTML =
              '<i class="fa fa-fw fa-spinner fa-spin"></i>';
          }

          await axios.patch(
            this.route('api.v1.transactions.skip', {
              transaction: id,
            }),
          );

          toastHelpers.showSuccessToast(this.__('Schedule instance skipped.'));

          this.disposeActivePopover();
          await this.loadTransactions();
        } catch (error) {
          toastHelpers.showErrorToast(
            error?.response?.data?.message ||
              error?.message ||
              this.__('Could not skip the schedule instance.'),
          );
        } finally {
          if (buttonElement) {
            buttonElement.disabled = false;
            buttonElement.innerHTML = originalButtonContent;
          }

          this.skipInstanceBusy = false;
        }
      },
      enterInstance(transactionId) {
        const transaction = this.getTransactionById(transactionId);

        if (!transaction) {
          return;
        }

        const draft = {
          ...transaction,
          schedule: false,
          date: parseIsoDate(transaction.transaction_schedule?.next_date),
        };

        const event = new CustomEvent('initiateEnterInstance', {
          detail: {
            transaction: draft,
          },
        });
        window.dispatchEvent(event);

        this.disposeActivePopover();
      },
      onPopoverActionClick(event) {
        if (!(event.target instanceof Element)) {
          return;
        }

        const button = event.target.closest('[data-schedule-calendar-action]');
        if (!button) {
          return;
        }

        const tip = this.getPopoverTipElement();
        if (!tip || !tip.contains(button)) {
          return;
        }

        event.preventDefault();
        event.stopPropagation();

        const action = button.dataset.scheduleCalendarAction;

        if (action === 'close') {
          this.disposeActivePopover();
          return;
        }

        const transactionId = Number(button.dataset.transactionId);

        if (!transactionId) {
          return;
        }

        if (action === 'skip') {
          this.skipInstance(transactionId, button);
          return;
        }

        if (action === 'enter') {
          this.enterInstance(transactionId);
        }
      },
      // Fires on initial render and whenever the visible range changes (navigation, or a
      // reactive option update such as a new validRange)
      onDatesSet() {
        this.disposeActivePopover();
      },
      updateCalendarRange() {
        if (this.transactions.length > 1) {
          const minDate = this.transactions
            .map((transaction) => transaction.dates)
            .reduce(function (a, b) {
              return a < b ? a : b;
            });

          this.minDate = new Date(minDate.getFullYear(), minDate.getMonth(), 1);

          const maxDate = this.transactions
            .map((transaction) => transaction.dates)
            .reduce(function (a, b) {
              return a > b ? a : b;
            });

          this.maxDate = new Date(
            maxDate.getFullYear(),
            maxDate.getMonth() + 1,
            0,
          );
          return;
        }

        if (this.transactions.length === 1) {
          const date = new Date(this.transactions[0].dates);
          this.minDate = new Date(date.getFullYear(), date.getMonth(), 1);
          this.maxDate = new Date(date.getFullYear(), date.getMonth() + 1, 0);
          return;
        }

        const date = new Date();
        this.minDate = new Date(date.getFullYear(), date.getMonth(), 1);
        this.maxDate = new Date(date.getFullYear(), date.getMonth() + 1, 0);
      },
      // Also used to refresh the list after a change. The calendar stays mounted meanwhile (no
      // `loading` state), because that is what keeps it on the month the user is looking at.
      async loadTransactions() {
        this.refreshing = true;
        this.disposeActivePopover();

        // Only the latest request counts, as reloads can overlap and answers can arrive out of order
        const requestId = ++this.latestRequestId;

        try {
          const response = await axios.get(
            '/api/v1/transactions/scheduled-items?type=schedule&includeItemDetails=0',
          );

          if (requestId !== this.latestRequestId) {
            return;
          }

          this.transactions = response.data.transactions
            .filter(
              (transaction) =>
                transaction.transaction_schedule &&
                transaction.transaction_schedule.next_date,
            )
            .map(function (transaction, index) {
              return {
                key: index + 1,
                customData: transaction,
                dates: parseIsoDate(transaction.transaction_schedule.next_date),
              };
            });

          this.updateCalendarRange();
          this.state = this.transactions.length ? 'ready' : 'empty';
        } catch (_error) {
          if (requestId === this.latestRequestId) {
            this.state = 'error';
          }
        } finally {
          if (requestId === this.latestRequestId) {
            this.refreshing = false;
          }
        }
      },
      handleTransactionCreated() {
        this.loadTransactions();
      },
      __,
      toFormattedCurrency,
    },
  };
</script>

<style>
  .custom-calendar.fc {
    max-width: 100%;
  }

  .custom-calendar .fc-toolbar {
    margin-bottom: 10px;
  }

  .custom-calendar .fc-toolbar-title {
    font-size: 1.1rem;
  }

  /* Reskin FullCalendar's default blue prev/next buttons to match the
     app's neutral Bootstrap outline buttons, via its own CSS custom
     properties rather than fighting .fc-button specificity. */
  .custom-calendar {
    --fc-button-bg-color: transparent;
    --fc-button-border-color: var(--cui-border-color, #b8c2cc);
    --fc-button-text-color: var(--cui-body-color, #212529);
    --fc-button-hover-bg-color: var(--cui-tertiary-bg, #f8fafc);
    --fc-button-hover-border-color: var(--cui-border-color, #b8c2cc);
    --fc-button-active-bg-color: var(--cui-secondary-bg, #eaeaea);
    --fc-button-active-border-color: var(--cui-border-color, #b8c2cc);
  }

  /* Disabled prev/next (at the edge of validRange) reads as plainly
     inactive - no border/box, faint icon - instead of just a slightly
     lighter copy of the enabled button. */
  .custom-calendar .fc-button:disabled {
    opacity: 0.3;
    background-color: transparent;
    border-color: transparent;
    cursor: default;
  }

  /* Day numbers render as <a> tags with no click handler attached - style
     them as plain text instead of the app's default link color/underline. */
  .custom-calendar .fc-daygrid-day-number {
    color: inherit;
    text-decoration: none;
    cursor: default;
  }

  .custom-calendar .fc-col-header-cell {
    background-color: #f8fafc;
    border-top: 1px solid #eaeaea;
    border-bottom: 1px solid #eaeaea;
  }

  /* Also an <a> with no click handler attached - same treatment as
     fc-daygrid-day-number below. */
  .custom-calendar .fc-col-header-cell-cushion {
    display: block;
    padding: 5px 0;
    color: inherit;
    text-decoration: none;
    cursor: default;
  }

  [data-coreui-theme='dark'] .custom-calendar .fc-col-header-cell {
    background-color: var(--cui-secondary-bg);
    border-color: var(--cui-border-color);
  }

  .custom-calendar .fc-daygrid-day {
    border-color: #b8c2cc;
  }

  [data-coreui-theme='dark'] .custom-calendar .fc-daygrid-day {
    border-color: var(--cui-border-color);
  }

  .custom-calendar .fc-daygrid-day-frame {
    min-height: 65px;
    padding: 0 5px 3px 5px;
    background-color: white;
  }

  [data-coreui-theme='dark'] .custom-calendar .fc-daygrid-day-frame {
    background-color: var(--cui-body-bg);
  }

  /* Lay the day's transaction icons out in a row, like the old
     v-calendar day-content slot, instead of FullCalendar's default of
     one event per row. */
  .custom-calendar .fc-daygrid-day-events {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    line-height: normal;
    min-height: 0;
    margin: 0;
  }

  .custom-calendar .fc-daygrid-event-harness {
    width: auto;
    margin: 0;
  }

  /* FullCalendar wraps each event in its own <a> (href-less, so it has no
     default browser action); it - not a nested control - is the single
     interactive/focusable element, activated via eventClick/keydown. */
  .custom-calendar .fc-daygrid-event-harness .fc-event {
    background: none;
    border: none;
    padding: 0;
    margin: 0 1px;
    text-decoration: none;
    cursor: pointer;
  }

  .custom-calendar .fc-daygrid-event-harness .fc-event:focus {
    outline: 2px solid var(--cui-primary);
    outline-offset: 2px;
    box-shadow: none;
  }

  /* Light mode: intentionally dark tooltip for contrast against the white calendar */
  .schedule-calendar-popover {
    --schedule-popover-bg: #1f2937;
    --schedule-popover-color: #f8fafc;
    --schedule-popover-border: transparent;
    --bs-popover-bg: var(--schedule-popover-bg);
    --bs-popover-body-bg: var(--schedule-popover-bg);
    --bs-popover-border-color: var(--schedule-popover-border);
    --bs-popover-arrow-border: var(--schedule-popover-border);
    --cui-popover-bg: var(--schedule-popover-bg);
    --cui-popover-body-bg: var(--schedule-popover-bg);
    --cui-popover-border-color: var(--schedule-popover-border);
    --cui-popover-arrow-border: var(--schedule-popover-border);
    background-color: transparent;
  }

  /* Dark mode: flipped to light background for contrast against the dark page */
  [data-coreui-theme='dark'] .schedule-calendar-popover {
    --schedule-popover-bg: #f8fafc;
    --schedule-popover-color: #1e293b;
    --schedule-popover-border: rgba(0, 0, 0, 0.15);
  }

  .popover.schedule-calendar-popover {
    background-color: var(--schedule-popover-bg);
    border-color: var(--schedule-popover-border);
  }

  .schedule-calendar-popover .popover-body {
    min-width: 230px;
    background-color: var(--schedule-popover-bg);
    color: var(--schedule-popover-color);
  }

  .schedule-calendar-popover .popover-arrow::before {
    display: none;
  }

  /* In dark mode the close button uses btn-close-white (invert filter) — neutralise
     it so the icon appears dark against the light popover background. */
  [data-coreui-theme='dark'] .schedule-calendar-popover .btn-close-white {
    filter: none;
  }

  .popover.schedule-calendar-popover[data-popper-placement^='top']
    > .popover-arrow::after {
    border-top-color: var(--schedule-popover-bg);
  }

  .popover.schedule-calendar-popover[data-popper-placement^='bottom']
    > .popover-arrow::after {
    border-bottom-color: var(--schedule-popover-bg);
  }

  .popover.schedule-calendar-popover[data-popper-placement^='left']
    > .popover-arrow::after {
    border-left-color: var(--schedule-popover-bg);
  }

  .popover.schedule-calendar-popover[data-popper-placement^='right']
    > .popover-arrow::after {
    border-right-color: var(--schedule-popover-bg);
  }

  .schedule-calendar-popover-content {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  .schedule-calendar-popover-header {
    display: flex;
    justify-content: flex-end;
  }

  .schedule-calendar-popover-close {
    transform: scale(0.82);
    transform-origin: top right;
    opacity: 0.65;
  }

  .schedule-calendar-popover-close:hover {
    opacity: 0.85;
  }

  .schedule-calendar-popover-label {
    white-space: normal;
  }

  .schedule-calendar-popover-actions {
    display: flex;
    gap: 0.5rem;
    justify-content: flex-end;
  }
</style>
