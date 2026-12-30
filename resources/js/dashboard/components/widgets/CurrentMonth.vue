<template>
  <widget-card
    id="widgetCurrentMonth"
    :title="__('This month')"
    :state="state"
    :message="message"
  >
    <template #empty-action>
      <a
        :href="route('currencies.index')"
        class="btn btn-sm btn-outline-primary"
      >
        {{ __('widget.card.manageCurrencies') }}
      </a>
    </template>

    <ul class="list-group list-group-flush">
      <li class="list-group-item d-flex justify-content-between">
        <span>{{ __('widget.currentMonth.income') }}</span>
        <span data-testid="current-month-income">{{ format(income) }}</span>
      </li>
      <li class="list-group-item d-flex justify-content-between">
        <span>{{ __('widget.currentMonth.expense') }}</span>
        <span data-testid="current-month-expense">{{ format(expense) }}</span>
      </li>
      <li class="list-group-item d-flex justify-content-between fw-bold">
        <span>{{ __('widget.currentMonth.result') }}</span>
        <span
          data-testid="current-month-result"
          :class="{ 'text-danger': income < expense }"
        >
          {{ format(income - expense) }}
        </span>
      </li>
      <li
        v-if="budgeted > 0"
        class="list-group-item"
        data-testid="current-month-budget"
      >
        <div class="d-flex justify-content-between">
          <span class="pe-2">{{ __('widget.currentMonth.budget') }}</span>
          <span class="text-end" :class="{ 'text-danger': spent > budgeted }">
            {{ format(spent) }} / {{ format(budgeted) }}
          </span>
        </div>
        <div
          class="progress progress-thin mt-2"
          role="progressbar"
          :aria-label="__('widget.currentMonth.budget')"
          :aria-valuenow="spentPercent"
          aria-valuemin="0"
          aria-valuemax="100"
        >
          <div
            class="progress-bar"
            :class="spent > budgeted ? 'bg-danger' : 'bg-success'"
            :style="{ width: `${spentPercent}%` }"
          ></div>
        </div>
      </li>
    </ul>
  </widget-card>
</template>

<script>
  import { __, toFormattedCurrency } from '@/shared/lib/i18n';
  import { pollUntilReady } from '@/shared/lib/busyPoll';
  import WidgetCard from '@/shared/ui/WidgetCard.vue';

  export default {
    name: 'CurrentMonth',

    components: {
      WidgetCard,
    },

    data() {
      return {
        baseCurrency: window.YAFFA.userSettings.baseCurrency,
        locale: window.YAFFA.userSettings.locale,
        income: 0,
        expense: 0,
        budgeted: 0,
        spent: 0,
        // State of WidgetCard
        state: 'loading',
        message: null,
        cancelPoll: null,
      };
    },

    computed: {
      spentPercent() {
        return Math.min(
          Math.max(Math.round((this.spent / this.budgeted) * 100), 0),
          100,
        );
      },
    },

    created() {
      // Verify if base currency is set. Without this, there is nothing to calculate.
      if (!this.baseCurrency) {
        this.message = __('widget.card.noBaseCurrency');
        this.state = 'empty';
        return;
      }

      this.cancelPoll = pollUntilReady(
        () =>
          axios
            .get(this.route('api.v1.summary'))
            .then((response) => response.data),
        {
          onBusy: (message) => {
            this.message = message;
          },
          onReady: ({ month, budget }) => {
            this.income = Number(month.income);
            this.expense = Number(month.expense);
            this.budgeted = Number(budget.budgeted);
            this.spent = Number(budget.spent);
            this.message = null;
            this.state = 'ready';
          },
          onError: (error) => {
            // What the user can fix is not an error, but an explanation with a link
            this.message =
              {
                NO_BASE_CURRENCY: __('widget.card.noBaseCurrency'),
                MISSING_CURRENCY_RATE: __('widget.currentMonth.missingRate'),
              }[error.response?.data?.error?.code] ?? null;
            this.state = this.message ? 'empty' : 'error';
          },
        },
      );
    },

    beforeUnmount() {
      // Cancel any pending retry when the component is destroyed
      this.cancelPoll?.();
    },

    methods: {
      format(amount) {
        return toFormattedCurrency(amount, this.locale, this.baseCurrency);
      },

      __,
    },
  };
</script>
