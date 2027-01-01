import Decimal from 'decimal.js';
import 'datatables.net-bs5';
import 'datatables.net-select-bs5';
import 'datatables-contextual-actions';

import * as dataTableHelpers from '@/shared/lib/datatable';
import * as helpers from '@/shared/lib/helpers';
import {
  getDataTablesLanguageOptions,
  toFormattedCurrency,
} from '@/shared/lib/i18n';
import * as toastHelpers from '@/shared/lib/toast';
import { fetchTransactions } from '@/shared/lib/transactions';
import { initializeTwoColumnLeftControlPanelToggle } from '@/shared/lib/ui/leftControlPanelToggle';
import { pollUntilReady } from '@/shared/lib/busyPoll';
import DateRangeFilterCard from '@/shared/ui/date/DateRangeFilterCard.vue';

const selectorScheduleTable = '#scheduleTable';
const selectorHistoryTable = '#historyTable';
const selectorLeftControlPanel = '#accountLeftControlPanel';
const selectorMainContent = '#accountMainContent';
const selectorLeftControlPanelToggleButton =
  '#toggleAccountLeftControlPanelButton';

let currentDateFilters = {
  dateFrom: window.filters?.date_from || null,
  dateTo: window.filters?.date_to || null,
  preset: window.filters?.date_preset || null,
};

const hasInitialFilters =
  !!currentDateFilters.dateFrom ||
  !!currentDateFilters.dateTo ||
  (!!currentDateFilters.preset && currentDateFilters.preset !== 'none');

/**
 * Helper function to get adjusted cash flow in the context of the current account
 * @param transaction
 * @property {string} transaction.config_type
 * @property {number} transaction.cashflow_value
 * @return {*}
 */
const processTransaction = function (transaction) {
  if (transaction.config_type === 'standard') {
    // If the cashflow value is a number, use it
    if (typeof transaction.cashflow_value === 'number') {
      transaction.current_cash_flow = transaction.cashflow_value;
    } else {
      // Otherwise this is a transfer, and we need to decide based on the input account
      if (transaction.config.account_from_id === window.account.id) {
        transaction.current_cash_flow = -transaction.config.amount_from;
      } else {
        transaction.current_cash_flow = transaction.config.amount_to;
      }
    }
  } else if (transaction.config_type === 'investment') {
    transaction.current_cash_flow = transaction.cashflow_value ?? 0;
  }
  return transaction;
};

let initialLoad = true;
let historyRequestCounter = 0;

let dtHistory = $(selectorHistoryTable).DataTable({
  language: getDataTablesLanguageOptions() || undefined,
  ajax: function (_data, callback, _settings) {
    if (initialLoad) {
      initialLoad = false;
      callback({ data: [] }); // Don't fire ajax, just return empty set
      return;
    }

    const requestId = ++historyRequestCounter;
    // False once a newer range selection superseded this request
    const isCurrent = () => requestId === historyRequestCounter;

    // Ajax will now only fire programmatically, via ajax.reload()
    fetchTransactions(
      {
        accounts: [account.id],
        // Empty dates are null, which axios leaves out
        date_from: currentDateFilters.dateFrom,
        date_to: currentDateFilters.dateTo,
      },
      isCurrent,
    )
      .then((transactions) => {
        if (!isCurrent()) {
          return;
        }

        document
          .getElementById('transactionsNotLoaded')
          .classList.toggle('d-none', transactions !== null);
        callback({
          data: (transactions ?? [])
            .map(helpers.processTransaction)
            .map(processTransaction),
        });
      })
      .catch((error) => {
        if (!isCurrent()) {
          return;
        }

        toastHelpers.showErrorToast(
          __('Could not load the transactions: :error', { error }),
        );
        callback({ data: [] });
      });
  },
  columns: [
    dataTableHelpers.transactionColumnDefinition.dateFromCustomField(
      'date',
      __('Date'),
      window.YAFFA.userSettings.locale,
    ),
    {
      data: 'reconciled',
      title: '<span title="' + __('Reconciled') + '">R</span>',
      className: 'text-center',
      render: function (_data, type, row) {
        if (type === 'filter') {
          return !row.schedule &&
            (row.config_type === 'standard' || row.config_type === 'investment')
            ? row.reconciled
              ? __('Reconciled')
              : __('Unreconciled')
            : __('Unavailable');
        }
        return !row.schedule &&
          (row.config_type === 'standard' || row.config_type === 'investment')
          ? row.reconciled
            ? '<i class="fa fa-check-circle text-success reconcile" data-reconciled="true" data-id="' +
              row.id +
              '"></i>'
            : '<i class="fa fa-circle text-info reconcile" data-reconciled="false" data-id="' +
              row.id +
              '"></i>'
          : '<i class="fa fa-circle text-muted"></i>';
      },
      orderable: false,
    },
    dataTableHelpers.transactionColumnDefinition.payee,
    dataTableHelpers.transactionColumnDefinition.category,
    dataTableHelpers.transactionColumnDefinition.amountCustom,
    dataTableHelpers.transactionColumnDefinition.comment,
    dataTableHelpers.transactionColumnDefinition.tags,
    {
      title: __('Actions'),
      defaultContent: '',
      // See resources/js/account/history.js's historyTable for the reference shape: the
      // actual actions are defined once in the contextualActions() call below and shown
      // on demand in a context menu - this cell only needs to render a trigger icon.
      render: function (_data, _type, _row) {
        return (
          '<i class="hover-icon fa fa-fw fa-ellipsis-vertical" title="' +
          __('Actions') +
          '"></i>'
        );
      },
      className: 'text-center dt-shrink',
      orderable: false,
      searchable: false,
    },
  ],
  /**
   * Callback for every row created: row and column specific formatting.
   *
   * @param {Node} row
   * @param {Object} data
   * @property {Number} data.current_cash_flow
   * @returns {void}
   */
  createdRow: function (row, data) {
    $(row).attr('data-id', data.id);

    // Color coding for the amount column
    if (data.current_cash_flow > 0) {
      $('td', row).eq(4).addClass('text-success');
    } else if (data.current_cash_flow < 0) {
      $('td', row).eq(4).addClass('text-danger');
    }

    // Mute category cell with 'not set' value
    if (data.config_type === 'standard' && data.categories.length === 0) {
      $('td', row).eq(3).addClass('not-set');
    }
  },
  initComplete: function () {
    // Get the Datatable API instance
    var api = this.api();
    setTimeout(function () {
      api.columns.adjust().draw();
    }, 2000);
  },
  order: [[0, 'asc']],
  // Required so the contextualActions plugin below has row selection to work with; info:false
  // suppresses the extra "(1 row selected)" text it would otherwise append.
  select: {
    select: true,
    info: false,
    style: 'os',
  },
  deferRender: true,
  scrollY: '400px',
  scrollCollapse: true,
  stateSave: false,
  processing: true,
  paging: false,
});

// Contextual actions for dtHistory, replacing the always-rendered per-row action buttons
// (see the Actions column's render() above). Items mirror exactly what those buttons used to do.
dtHistory.contextualActions({
  contextMenuClasses: ['text-primary'],
  deselectAfterAction: true,
  contextMenu: {
    enabled: true,
    isMulti: false,
    headerRenderer: false,
    triggerButtonSelector: '.hover-icon',
  },
  buttonList: {
    enabled: false,
  },
  items: [
    {
      type: 'option',
      title: __('Quick view'),
      iconClass: 'fa fa-eye',
      contextMenuClasses: ['text-success'],
      action: function (row) {
        dataTableHelpers.triggerTransactionQuickView(row[0].id);
      },
    },
    {
      type: 'option',
      title: __('View details'),
      iconClass: 'fa fa-search',
      contextMenuClasses: ['text-success'],
      action: function (row) {
        window.location.href = route('transaction.open', {
          transaction: row[0].id,
          action: 'show',
        });
      },
    },
    {
      type: 'option',
      title: __('Edit'),
      iconClass: 'fa fa-edit',
      contextMenuClasses: ['text-primary'],
      action: function (row) {
        window.location.href = route('transaction.open', {
          transaction: row[0].id,
          action: 'edit',
        });
      },
    },
    {
      type: 'option',
      title: __('Clone'),
      iconClass: 'fa fa-clone',
      contextMenuClasses: ['text-primary'],
      action: function (row) {
        window.location.href = route('transaction.open', {
          transaction: row[0].id,
          action: 'clone',
        });
      },
    },
    {
      type: 'divider',
    },
    {
      type: 'option',
      title: __('Delete'),
      iconClass: 'fa fa-trash',
      contextMenuClasses: ['text-danger'],
      action: function (row) {
        dataTableHelpers
          .deleteTransactionRow(selectorHistoryTable, row[0].id)
          .then(() => {
            getAccountBalance();
            getInvestmentHoldings();
          })
          .catch(() => {});
      },
    },
  ],
});

let dtSchedule = $(selectorScheduleTable).DataTable({
  language: getDataTablesLanguageOptions() || undefined,
  ajax: {
    url:
      '/api/v1/transactions/scheduled-items?type=schedule' +
      '&accountEntity=' +
      window.account.id +
      '&accountSelection=selected',
    type: 'GET',
    dataSrc: function (data) {
      return data.transactions
        .map(helpers.processTransaction)
        .map(processTransaction)
        .filter((transaction) => transaction.transaction_schedule.next_date);
    },
    deferRender: true,
  },
  columns: [
    dataTableHelpers.transactionColumnDefinition.dateFromCustomField(
      'transaction_schedule.next_date',
      __('Next date'),
      window.YAFFA.userSettings.locale,
    ),
    dataTableHelpers.transactionColumnDefinition.payee,
    dataTableHelpers.transactionColumnDefinition.category,
    dataTableHelpers.transactionColumnDefinition.amountCustom,
    dataTableHelpers.transactionColumnDefinition.comment,
    dataTableHelpers.transactionColumnDefinition.tags,
    {
      title: __('Actions'),
      defaultContent: '',
      render: function (_data, _type, _row) {
        return (
          '<i class="hover-icon fa fa-fw fa-ellipsis-vertical" title="' +
          __('Actions') +
          '"></i>'
        );
      },
      className: 'text-center dt-shrink',
      orderable: false,
      searchable: false,
    },
  ],
  /**
   * Callback for every row draw: colorize the row by next date.
   * Runs on each draw (unlike createdRow), so classes stay correct after a row's data changes.
   *
   * @param {Node} row
   * @param {Object} data
   * @property {Object} data.transaction_schedule
   * @property {Date} data.transaction_schedule.next_date
   * @returns {void}
   */
  rowCallback: function (row, data) {
    const $row = $(row).removeClass('table-danger table-warning');

    // This data is required, but just to be on the safe side, let's validate it
    if (data.transaction_schedule.next_date) {
      if (
        data.transaction_schedule.next_date <
        new Date(new Date().setHours(0, 0, 0, 0))
      ) {
        $row.addClass('table-danger');
      } else if (
        data.transaction_schedule.next_date <
        new Date(new Date().setHours(24, 0, 0, 0))
      ) {
        $row.addClass('table-warning');
      }
    }
  },
  /**
   * Callback for every row created: row and column specific formatting.
   *
   * @param {Node} row
   * @param {Object} data
   * @returns {void}
   */
  createdRow: function (row, data) {
    $(row).attr('data-id', data.id);

    // Color coding for the amount column
    if (data.current_cash_flow > 0) {
      $('td', row).eq(3).addClass('text-success');
    } else if (data.current_cash_flow < 0) {
      $('td', row).eq(3).addClass('text-danger');
    }

    // Mute category cell with 'not set' value
    if (data.config_type === 'standard' && data.categories.length === 0) {
      $('td', row).eq(2).addClass('not-set');
    }
  },
  initComplete: function () {
    // Get the Datatable API instance
    const api = this.api();
    setTimeout(function () {
      api.columns.adjust().draw();
    }, 2000);
  },
  order: [
    // Next date is the first column
    [0, 'asc'],
  ],
  // Required so the contextualActions plugin below has row selection to work with; info:false
  // suppresses the extra "(1 row selected)" text it would otherwise append.
  select: {
    select: true,
    info: false,
    style: 'os',
  },
  deferRender: true,
  scrollY: '500px',
  scrollCollapse: true,
  stateSave: false,
  processing: true,
  paging: false,
});

// Contextual actions for dtSchedule, replacing the always-rendered per-row action buttons
// (see the Actions column's render() above). Items mirror exactly what those buttons/delegated
// click handlers used to do - same "adjust and enter instance" draft event, same AJAX skip/delete.
dtSchedule.contextualActions({
  contextMenuClasses: ['text-primary'],
  deselectAfterAction: true,
  contextMenu: {
    enabled: true,
    isMulti: false,
    headerRenderer: false,
    triggerButtonSelector: '.hover-icon',
  },
  buttonList: {
    enabled: false,
  },
  items: [
    {
      type: 'option',
      title: __('Adjust and enter instance'),
      iconClass: 'fa fa-calendar-plus',
      contextMenuClasses: ['text-success fw-bold'],
      action: function (row) {
        // TODO: should this data be passed back and forth instead of storing it?
        recentTransactionDraftId = Number(row[0].id);

        const transaction = { ...row[0] };

        // Remove schedule data
        transaction.schedule = false;

        // Adjust the date to the next scheduled date
        transaction.date = transaction.transaction_schedule.next_date;

        // Dispatch event
        const event = new CustomEvent('initiateEnterInstance', {
          detail: {
            transaction: transaction,
          },
        });
        window.dispatchEvent(event);
      },
    },
    {
      type: 'option',
      title: __('Skip current schedule'),
      iconClass: 'fa fa-forward',
      contextMenuClasses: ['text-warning fw-bold'],
      action: function (row) {
        const id = row[0].id;

        axios
          .patch('/api/v1/transactions/' + id + '/skip')
          .then(function (response) {
            // Find and update original row in schedule table
            let scheduleRow = dtSchedule.row(function (_idx, data, _node) {
              return Number(data.id) === id;
            });

            let data = scheduleRow.data();
            let newNextDate =
              response.data.transaction.transaction_schedule.next_date;
            // If next date exists, update the row. Otherwise remove it.
            if (newNextDate) {
              data.transaction_schedule.next_date =
                helpers.parseIsoDate(newNextDate);
              scheduleRow.data(data).draw();

              toastHelpers.showToast(
                __('Success'),
                __('Schedule instance skipped.'),
                'bg-success',
                {
                  headerSmall: helpers.transactionLink(
                    id,
                    __('Go to transaction'),
                  ),
                },
              );
            } else {
              scheduleRow.remove().draw();

              toastHelpers.showToast(
                __('Success'),
                __('Schedule instance skipped. This schedule has ended.'),
                'bg-success',
                {
                  headerSmall: helpers.transactionLink(
                    id,
                    __('Go to transaction'),
                  ),
                },
              );
            }
          })
          .catch(function (error) {
            toastHelpers.showErrorToast(
              __('Could not skip the transaction (#:transactionId): :error', {
                transactionId: id,
                error: error,
              }),
            );
          });
      },
    },
    {
      type: 'option',
      title: __('Edit'),
      iconClass: 'fa fa-edit',
      contextMenuClasses: ['text-primary'],
      action: function (row) {
        window.location.href = route('transaction.open', {
          transaction: row[0].id,
          action: 'edit',
        });
      },
    },
    {
      type: 'option',
      title: __('Clone'),
      iconClass: 'fa fa-clone',
      contextMenuClasses: ['text-primary'],
      action: function (row) {
        window.location.href = route('transaction.open', {
          transaction: row[0].id,
          action: 'clone',
        });
      },
    },
    {
      type: 'option',
      title: __('Edit and create new schedule'),
      iconClass: 'fa fa-calendar',
      contextMenuClasses: ['text-primary'],
      action: function (row) {
        window.location.href = route('transaction.open', {
          transaction: row[0].id,
          action: 'replace',
        });
      },
    },
    {
      type: 'divider',
    },
    {
      type: 'option',
      title: __('Delete'),
      iconClass: 'fa fa-trash',
      contextMenuClasses: ['text-danger'],
      action: function (row) {
        dataTableHelpers.deleteTransactionRow(selectorScheduleTable, row[0].id);
      },
    },
  ],
});

// Define and run a function to get the account balance
let getAccountBalance = function () {
  // Get the balance related elements
  let elementOpeningBalance = document.getElementById('overviewOpeningBalance');
  let elementCurrentCash = document.getElementById('overviewCurrentCash');
  let elementCurrentBalance = document.getElementById('overviewCurrentBalance');

  // Ensure that spinner icon is shown for all elements
  elementOpeningBalance.innerHTML =
    elementCurrentCash.innerHTML =
    elementCurrentBalance.innerHTML =
      '<i class="fa fa-fw fa-spinner fa-spin"></i>';

  pollUntilReady(
    () =>
      axios
        .get('/api/v1/accounts/' + window.account.id + '/balance')
        .then((response) => response.data),
    {
      onBusy: function (message) {
        elementOpeningBalance.innerHTML =
          elementCurrentCash.innerHTML =
          elementCurrentBalance.innerHTML =
            `<i
                                 class="text-warning fa-solid fa-triangle-exclamation"
                                 title="${message}"
                         ></i>`;
      },
      onReady: function (data) {
        let balance = data.accountBalanceData[0];

        elementOpeningBalance.innerText = toFormattedCurrency(
          balance.config.opening_balance,
          window.YAFFA.userSettings.locale,
          balance.config.currency,
        );

        elementCurrentCash.innerText = toFormattedCurrency(
          balance.cash,
          window.YAFFA.userSettings.locale,
          window.YAFFA.userSettings.baseCurrency,
        );

        if (Object.hasOwn(balance, 'cash_foreign')) {
          elementCurrentCash.innerText +=
            ' / ' +
            toFormattedCurrency(
              balance.cash_foreign,
              window.YAFFA.userSettings.locale,
              balance.config.currency,
            );
        }

        elementCurrentBalance.innerText = toFormattedCurrency(
          balance.sum,
          window.YAFFA.userSettings.locale,
          window.YAFFA.userSettings.baseCurrency,
        );

        if (Object.hasOwn(balance, 'sum_foreign')) {
          elementCurrentBalance.innerText +=
            ' / ' +
            toFormattedCurrency(
              balance.sum_foreign,
              window.YAFFA.userSettings.locale,
              balance.config.currency,
            );
        }
      },
      onError: function (error) {
        elementOpeningBalance.innerHTML =
          elementCurrentCash.innerHTML =
          elementCurrentBalance.innerHTML =
            `<i
                                 class="text-danger fa-solid fa-triangle-exclamation"
                                 title="${__('Could not load the data')}"
                         ></i>`;

        toastHelpers.showErrorToast(error.message);
      },
    },
  );
};
getAccountBalance();
// Investment holdings card: hidden unless the account has holdings
let holdingsRequestId = 0;
const getInvestmentHoldings = function () {
  const card = document.getElementById('investmentHoldingsCard');
  const list = document.getElementById('investmentHoldingsList');
  const total = document.getElementById('investmentHoldingsTotal');
  const locale = window.YAFFA.userSettings.locale;

  list.innerHTML =
    '<li class="list-group-item"><i class="fa fa-fw fa-spinner fa-spin"></i></li>';

  // Ignore responses of superseded requests
  const requestId = ++holdingsRequestId;

  axios
    .get(window.route('api.v1.accounts.investments', window.account.id))
    .then((response) => {
      if (requestId !== holdingsRequestId) return;
      list.replaceChildren();
      // Display-only sum; rows without a price are excluded
      total.textContent = toFormattedCurrency(
        response.data
          .reduce((sum, item) => sum.plus(item.value ?? 0), new Decimal(0))
          .toString(),
        locale,
        window.account.config.currency,
      );
      card.classList.toggle('d-none', response.data.length === 0);

      response.data.forEach((item) => {
        const li = document.createElement('li');
        li.className =
          'list-group-item d-flex justify-content-between align-items-start';

        const link = document.createElement('a');
        link.href = window.route('investments.show', {
          investment: item.investment_id,
          account: window.account.id,
        });
        link.textContent = item.name;

        const value = document.createElement('span');
        if (item.value === null) {
          value.className = 'not-set';
          value.textContent = __('Not set');
        } else {
          value.textContent = toFormattedCurrency(
            item.value,
            locale,
            window.account.config.currency,
          );
        }

        li.append(link, value);
        list.append(li);
      });
    })
    .catch((error) => {
      if (requestId !== holdingsRequestId) return;
      total.textContent = '';
      card.classList.remove('d-none');
      list.innerHTML = `<li class="list-group-item"><i class="text-danger fa-solid fa-triangle-exclamation" title="${__('Could not load the data')}"></i></li>`;
      toastHelpers.showErrorToast(error.message);
    });
};
getInvestmentHoldings();

// Reconciled button listener
$(selectorHistoryTable).on('click', 'i.reconcile', function () {
  if ($(this).hasClass('fa-spinner')) {
    return false;
  }

  const currentState = $(this).data('reconciled');
  const currentId = Number($(this).data('id'));

  $(this).removeClass().addClass('fa fa-spinner fa-spin');

  $.ajax({
    type: 'PATCH',
    url: '/api/v1/transactions/' + currentId + '/reconciliation',
    data: JSON.stringify({
      reconciled: currentState ? false : true,
    }),
    contentType: 'application/json',
    headers: { 'X-CSRF-TOKEN': csrfToken },
    success: function (_data) {
      let row = $(selectorHistoryTable)
        .DataTable()
        .row(function (_idx, data, _node) {
          return Number(data.id) === currentId;
        });
      let data = row.data();

      data.reconciled = !currentState;

      row.data(data).draw();
    },
  });
});

// Reconciled flag search buttons
$('input[name=reconciled]').on('change', function () {
  $(selectorHistoryTable)
    .DataTable()
    .column(1)
    .search(this.value && `^${this.value}$`, true, false)
    .draw();
});

// Function to reload table data
function reloadTable() {
  dtHistory.ajax.reload(function () {
    // (Re-)Initialize tooltips in table
    helpers.initializeBootstrapTooltips();
  });
}

const handleDateRangeUpdated = ({ dateFrom, dateTo, preset }) => {
  currentDateFilters = {
    dateFrom: dateFrom || null,
    dateTo: dateTo || null,
    preset: preset || null,
  };

  reloadTable();
};

const dateRangeApp = createApp({
  components: {
    DateRangeFilterCard,
  },
  data() {
    return {
      initialDateFrom: currentDateFilters.dateFrom,
      initialDateTo: currentDateFilters.dateTo,
      initialPreset: currentDateFilters.preset,
    };
  },
  mounted() {
    if (hasInitialFilters && this.$refs.dateFilter?.emitDates) {
      this.$refs.dateFilter.emitDates();
    }
  },
  methods: {
    onDateRangeUpdated(payload) {
      handleDateRangeUpdated(payload);
    },
  },
});

installRouteGlobal(dateRangeApp);
dateRangeApp.mount('#account-date-range-filter');

// Set up event listener for new standard transaction button
$('#create-standard-transaction-button').on('click', function () {
  recentTransactionDraftId = undefined;

  // Create transaction daft
  const transaction = {
    transaction_type: 'withdrawal',
    schedule: false,
    date: new Date(),
    config: {
      account_from_id: account.id,
    },
  };

  // Dispatch event
  const event = new CustomEvent('initiateCreateFromDraft', {
    detail: {
      transaction: transaction,
      type: 'standard',
      action: 'create',
    },
  });
  window.dispatchEvent(event);
});

// The following variable is used to store the current transaction being created.
let recentTransactionDraftId;

// Set up event listener for new investment transaction button
$('#create-investment-transaction-button').on('click', function () {
  recentTransactionDraftId = undefined;

  // Create transaction daft
  const transaction = {
    transaction_type: 'buy',
    schedule: false,
    date: new Date(),
    config: {
      account_id: account.id,
    },
  };

  // Dispatch event
  const event = new CustomEvent('initiateCreateFromDraft', {
    detail: {
      transaction: transaction,
      type: 'investment',
      action: 'create',
    },
  });
  window.dispatchEvent(event);
});

// Set up an event listener for the recently created transaction
window.addEventListener('transaction-created', function (event) {
  // Transform incoming data — helpers.processTransaction() already converts dates
  let transaction = processTransaction(
    helpers.processTransaction(event.detail.transaction),
  );

  // Add the newly created transaction to the history table, regardless if the date range and account matches
  dtHistory.row.add(transaction).draw();

  // Holdings are computed live, so they can refresh immediately
  getInvestmentHoldings();

  // Reload the account balance with a static delay
  setTimeout(getAccountBalance, 15000);

  // Adjust columns
  setTimeout(function () {
    dtHistory.columns.adjust().draw();
  }, 2000);

  // If the transaction was created from a draft, then adjust the schedule
  if (!recentTransactionDraftId) {
    return;
  }

  // Reload the schedule table
  dtSchedule.ajax.reload();

  // TODO: is there a more efficient way to do this instead of reloading the entire table?
});

// Add event listener for the cache update button
document
  .getElementById('recalculateMonthlyCachedData')
  .addEventListener('click', function () {
    // Prevent running multiple times in parallel
    if (this.classList.contains('busy')) {
      return false;
    }

    this.classList.add('busy');
    const button = this;

    axios
      .post(
        window.route('api.v1.accounts.monthly-summary', {
          accountEntity: window.account.id,
        }),
      )
      .then(function (response) {
        const data = response.data;
        toastHelpers.showSuccessToast(data.message);

        // Reload the account balance with a static delay
        setTimeout(getAccountBalance, 5000);
      })
      .catch(function (error) {
        toastHelpers.showErrorToast(error.message);
      })
      .finally(function () {
        button.classList.remove('busy');
      });
  });

// Initialize Vue for the quick view
import { createApp, h, ref } from 'vue';
import { installRouteGlobal } from '@/shared/lib/vue/installRouteGlobal';

const app = createApp({});

// Add global translator function
app.config.globalProperties.__ = window.__;
installRouteGlobal(app);

import TransactionShowModal from '@/transactions/components/display/Modal.vue';
import CreateStandardTransactionModal from '@/transactions/components/form/ModalStandard.vue';
import CreateInvestmentTransactionModal from '@/transactions/components/form/ModalInvestment.vue';

app.component('TransactionShowModal', TransactionShowModal);
app.component('TransactionCreateStandardModal', CreateStandardTransactionModal);
app.component(
  'TransactionCreateInvestmentModal',
  CreateInvestmentTransactionModal,
);

app.mount('#app');

import AccountForm from './components/AccountForm.vue';
import { storeToast } from '@/shared/lib/notifications/handleNotifications';

const accountForm = createApp(AccountForm, {
  // The page is rendered with the account's name, currency and date range: load it again
  onSaved() {
    storeToast('success', __('Account updated'));
    window.location.reload();
  },
}).mount('#accountFormApp');

document
  .getElementById('button-edit-account')
  .addEventListener('click', () => accountForm.show(window.account.id));

import AccountAiDocuments from './components/AccountAiDocuments.vue';

// Free text filter of the account page, passed to the AI documents table
const aiDocumentsSearch = ref('');

const aiDocumentsApp = createApp({
  render: () =>
    h(AccountAiDocuments, {
      accountId: window.account.id,
      search: aiDocumentsSearch.value,
    }),
});
aiDocumentsApp.config.globalProperties.__ = window.__;
installRouteGlobal(aiDocumentsApp);
aiDocumentsApp.mount('#accountAiDocuments');

// Free text search, applied to all three tables
const applySearch = function (value) {
  dtHistory.search(value).draw();
  dtSchedule.search(value).draw();
  aiDocumentsSearch.value = value;
};

$('#accountSearch').on('input', function () {
  applySearch(this.value);
});

$('#accountSearchClear').on('click', function () {
  $('#accountSearch').val('');
  applySearch('');
});

// Initialize tooltips in table
$(document).ready(function () {
  helpers.initializeBootstrapTooltips();
  initializeTwoColumnLeftControlPanelToggle({
    leftControlPanelSelector: selectorLeftControlPanel,
    mainContentSelector: selectorMainContent,
    toggleButtonSelector: selectorLeftControlPanelToggleButton,
  });
});
