import 'datatables.net-bs5';

import { createApp } from 'vue';
import InflationRateForm from './components/InflationRateForm.vue';
import OnboardingCard from '@/dashboard/components/widgets/OnboardingCard.vue';

import {
  __,
  getDataTablesLanguageOptions,
  toFormattedNumber,
} from '@/shared/lib/i18n';
import { escapeHtml } from '@/shared/lib/helpers';
import * as toastHelpers from '@/shared/lib/toast';
import { confirmDelete } from '@/shared/lib/confirm';

const rowById = (id) => window.table.row((_, data) => data.id === id);

// Steps of the guided tour in the onboarding card
window.onboardingTourSteps = [
  {
    element: '#table',
    popover: {
      title: __('Historical inflation rates'),
      description: __(
        'Record the inflation of each calendar year. Reports can then show past amounts in the prices of the year after the latest recorded one, so that they are easier to compare with recent ones.',
      ),
    },
  },
  {
    element: '#cardActions',
    popover: {
      title: __('New inflation rate'),
      description: __(
        'For example, a rate of 4.5% for 2025 converts amounts from 2025 to the prices of 2026. Use the inflation of your base currency. Years without a rate count as 0%, so older amounts may be understated.',
      ),
    },
  },
];

const vueApp = createApp({
  components: {
    InflationRateForm,
    OnboardingCard,
  },
  methods: {
    onSaved(rate) {
      const row = rowById(rate.id);

      if (row.any()) {
        row.data(rate).draw(false);
        toastHelpers.showSuccessToast(__('Inflation rate updated'));

        return;
      }

      window.table.row.add(rate).draw(false);
      toastHelpers.showSuccessToast(__('Inflation rate added'));
    },
    showNewModal() {
      this.$refs.formNew.show();
    },
    showEditModal(rate) {
      this.$refs.formEdit.show(rate);
    },
  },
});

// Mounting replaces the content of the page, so the table and buttons are set up afterwards
const app = vueApp.mount('#inflationRatesIndex');

window.table = $('#table').DataTable({
  language: getDataTablesLanguageOptions() || undefined,
  ajax: {
    url: route('api.v1.inflation-rates.index'),
    dataSrc: '',
    error: () => {
      toastHelpers.showErrorToast(__('Error while loading inflation rates'));
      // Replaces the loading message
      window.table.clear().draw();
    },
  },
  columns: [
    {
      data: 'year',
      title: __('Year'),
    },
    {
      data: 'rate',
      title: __('Inflation'),
      // The API returns a decimal string
      render: (data, type) =>
        type === 'display'
          ? toFormattedNumber(
              Number(data) / 100,
              window.YAFFA.userSettings.locale,
              { style: 'percent', maximumFractionDigits: 2 },
            )
          : Number(data),
    },
    {
      data: 'id',
      title: __('Actions'),
      className: 'dt-nowrap',
      orderable: false,
      searchable: false,
      render: (id) =>
        `<button class="btn btn-xs btn-primary button-edit" data-id="${id}" title="${escapeHtml(__('Edit'))}" aria-label="${escapeHtml(__('Edit'))}"><i class="fa fa-edit"></i></button>
         <button class="btn btn-xs btn-danger button-delete" data-id="${id}" title="${escapeHtml(__('Delete'))}" aria-label="${escapeHtml(__('Delete'))}"><i class="fa fa-trash"></i></button>`,
    },
  ],
  order: [[0, 'desc']],
  paging: false,
  stateSave: false,
});

$('#table').on('click', '.button-edit', function () {
  const row = rowById(Number($(this).data('id')));

  if (row.any()) {
    app.showEditModal(row.data());
  }
});

$('#table').on('click', '.button-delete', function () {
  const id = Number($(this).data('id'));

  confirmDelete(__('Are you sure you want to delete this item?')).then(
    (result) => {
      if (!result.isConfirmed) {
        return;
      }

      window.axios
        .delete(route('api.v1.inflation-rates.destroy', { inflationRate: id }))
        .then(() => {
          rowById(id).remove().draw(false);
          toastHelpers.showSuccessToast(__('Inflation rate deleted'));
        })
        .catch(() =>
          toastHelpers.showErrorToast(
            __('Error while deleting inflation rate'),
          ),
        );
    },
  );
});

$('#button-new-inflation-rate').on('click', () => app.showNewModal());
