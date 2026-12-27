<template>
  <section id="transaction-history" class="mt-3">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
      <h2 class="h5 mb-0 me-auto">{{ __('Transaction history') }}</h2>
      <input
        v-model="search"
        type="search"
        class="form-control form-control-sm w-auto flex-grow-1 flex-md-grow-0"
        autocomplete="off"
        :placeholder="__('Search...')"
        :aria-label="__('Search')"
      />
      <a
        :href="newTransactionUrl"
        class="btn btn-success btn-sm"
        :title="__('New investment transaction')"
        :aria-label="__('New investment transaction')"
      >
        <i class="fa fa-plus"></i>
      </a>
    </div>
    <!-- A card with only a table: the theme removes its frame -->
    <div class="card mb-3">
      <div class="card-body no-datatable-search">
        <transaction-table
          :transactions="transactions"
          :busy="false"
          :is-active="true"
          :columns="tableColumns"
          :actions="rowActions"
          :action-params="rowActionParams"
          :search="search"
          scroll-y="max(20rem, calc(100dvh - 14rem))"
          @transaction-deleted="$emit('delete-transaction', $event)"
          @transaction-skipped="$emit('delete-transaction', $event)"
          @set-date-range="$emit('set-date-range', $event)"
        />
      </div>
    </div>
  </section>
</template>

<script>
  import 'datatables.net-bs5/css/dataTables.bootstrap5.min.css';

  import * as dataTableHelpers from '@/shared/lib/datatable';
  import { __, toFormattedNumber } from '@/shared/lib/i18n';
  import TransactionTable from '@/shared/ui/datatable/TransactionTable.vue';

  export default {
    name: 'TransactionHistoryCard',
    components: {
      TransactionTable,
    },
    props: {
      transactions: { type: Array, required: true },
      investment: { type: Object, required: true },
      locale: {
        type: String,
        default: () =>
          window.YAFFA ? window.YAFFA.userSettings.locale : navigator.language,
      },
    },
    emits: ['set-date-range', 'delete-transaction'],
    data() {
      return {
        search: '',
      };
    },
    computed: {
      newTransactionUrl() {
        if (!this.route) {
          return '#';
        }
        return this.route('transaction.create', {
          type: 'investment',
          investment: this.investment.id,
          callback: 'back',
        });
      },
      tableColumns() {
        const vm = this;
        return [
          dataTableHelpers.transactionColumnDefinition.dateFromCustomField(
            'date',
            __('Date'),
            this.locale,
          ),
          dataTableHelpers.transactionColumnDefinition.type(false),
          {
            data: 'config.quantity',
            title: __('Quantity'),
            render: function (data) {
              return data !== null && data !== ''
                ? toFormattedNumber(data, vm.locale)
                : '';
            },
          },
          {
            data: 'config.price',
            title: __('Price'),
            render: function (data, type) {
              return dataTableHelpers.toFormattedCurrency(
                type,
                data,
                vm.locale,
                vm.investment.currency,
                'detailed',
              );
            },
          },
          {
            data: 'config.dividend',
            title: __('Dividend'),
            render: function (data, type) {
              return dataTableHelpers.toFormattedCurrency(
                type,
                data,
                vm.locale,
                vm.investment.currency,
              );
            },
          },
          {
            data: 'config.commission',
            title: __('Commission'),
            render: function (data, type) {
              return dataTableHelpers.toFormattedCurrency(
                type,
                data,
                vm.locale,
                vm.investment.currency,
              );
            },
          },
          {
            data: 'config.tax',
            title: __('Tax'),
            render: function (data, type) {
              return dataTableHelpers.toFormattedCurrency(
                type,
                data,
                vm.locale,
                vm.investment.currency,
              );
            },
          },
          {
            data: 'cashflow_value',
            title: __('Cash flow value'),
            render: function (data, type) {
              return isNaN(data)
                ? 0
                : dataTableHelpers.toFormattedCurrency(
                    type,
                    data,
                    vm.locale,
                    vm.investment.currency,
                  );
            },
          },
        ];
      },
    },
    methods: {
      rowActions(row) {
        if (!row.schedule) {
          return ['setDateFrom', 'setDateTo', 'edit', 'clone', 'delete'];
        }

        return row.schedule_first_instance
          ? ['setDateFrom', 'setDateTo', 'edit', 'replace', 'enter', 'skip']
          : ['setDateFrom', 'setDateTo'];
      },
      rowActionParams(row) {
        return row.schedule ? { callback: 'back' } : {};
      },
    },
  };
</script>
