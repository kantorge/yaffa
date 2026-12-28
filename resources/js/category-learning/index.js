import 'datatables.net-bs5';

import { createApp } from 'vue';
import CategoryLearningForm from './components/CategoryLearningForm.vue';
import OnboardingCard from '@/dashboard/components/widgets/OnboardingCard.vue';

import { __, getDataTablesLanguageOptions } from '@/shared/lib/i18n';
import { escapeHtml } from '@/shared/lib/helpers';
import {
  createRemoteSelect,
  setSelected,
  clearSelect,
} from '@/shared/lib/tom-select';
import { booleanToTableIcon } from '@/shared/lib/datatable';
import * as toastHelpers from '@/shared/lib/toast';
import { confirmDelete } from '@/shared/lib/confirm';

const dataTableSelector = '#table';

const toNumericId = (value) => {
  const parsedValue = Number(value);
  return Number.isNaN(parsedValue) ? null : parsedValue;
};

const normalizeLearning = (learning) => {
  const active = learning.active ?? learning.status === 'active';
  const status = learning.status || (active ? 'active' : 'inactive');

  return {
    ...learning,
    active,
    status,
    category_id: toNumericId(learning.category?.id),
    category_name:
      learning.category?.full_name || learning.category?.name || __('Not set'),
    active_filter: active ? __('Yes') : __('No'),
  };
};

const vueApp = createApp({
  components: {
    CategoryLearningForm,
    OnboardingCard,
  },
  methods: {
    onLearningUpserted(learning) {
      const normalizedLearning = normalizeLearning(learning);
      const normalizedId = toNumericId(normalizedLearning.id);

      const existingIndex = window.categoryLearnings.findIndex(
        (item) => toNumericId(item.id) === normalizedId,
      );

      if (existingIndex !== -1) {
        window.categoryLearnings[existingIndex] = normalizedLearning;

        const row = window.table.row(
          (_, data) => toNumericId(data.id) === normalizedId,
        );
        if (row.any()) {
          row.data(normalizedLearning).draw(false);
        }

        toastHelpers.showSuccessToast(__('Learned category updated'));

        return;
      }

      window.categoryLearnings.push(normalizedLearning);
      window.table.row.add(normalizedLearning).draw(false);
      toastHelpers.showSuccessToast(__('Learned category added'));
    },
    showNewModal() {
      this.$refs.learningFormNew.show();
    },
    showEditModal(learning) {
      this.$refs.learningFormEdit.show(learning);
    },
  },
});

const app = vueApp.mount('#categoryLearningIndex');

window.onboardingTourSteps = [
  {
    element: '#table',
    popover: {
      title: __('Learned categories'),
      description: __(
        'Each row stores how a transaction description was learned for a category. This helps future AI suggestions stay consistent.',
      ),
    },
  },
  {
    element: '#cardActions',
    popover: {
      title: __('Learned category actions'),
      description: __(
        'Add a learned category, or merge two that mean the same thing.',
      ),
    },
  },
  {
    element: '#cardFilters',
    popover: {
      title: __('Filters'),
      description: __(
        'Use active, category, and search filters to quickly find the entries you want to review.',
      ),
    },
  },
  {
    element: '#table_filter_active_yes',
    popover: {
      title: __('Active filter'),
      description: __(
        'Inactive learned categories stay available for review and can be reactivated later.',
      ),
    },
  },
  {
    element: '#table_filter_search_text',
    popover: {
      title: __('Search learned categories'),
      description: __(
        'Search by description, category, or usage to find a learned category.',
      ),
    },
  },
];

const mergeModalElement = document.getElementById('mergeCategoryLearningModal');
const mergeModal = new coreui.Modal(mergeModalElement);

const learningLabel = (description, categoryName) =>
  `${description} (${categoryName})`;

const createMergeSelect = (element, otherElement) =>
  createRemoteSelect(element, {
    url: () => route('api.v1.category-learning.index'),
    params: (term) => ({ search: term || undefined, status: 'all' }),
    mapResult: (item) => ({
      id: item.id,
      category_id: item.category?.id,
      text: learningLabel(
        item.item_description,
        item.category?.full_name || item.category?.name || __('Not set'),
      ),
    }),
    // Exclude the entry selected on the other side, and entries of other categories (only same-category
    // entries can be merged)
    filterResults: (results) => {
      const other = otherElement.tomselect.options[otherElement.value];

      return results.filter(
        (item) =>
          String(item.id) !== otherElement.value &&
          (!other || String(item.category_id) === String(other.category_id)),
      );
    },
    placeholder: __('Select learned category'),
  });

const mergeSourceElement = document.getElementById('merge_source_learning');
const mergeTargetElement = document.getElementById('merge_target_learning');
const mergeSourceSelect = createMergeSelect(
  mergeSourceElement,
  mergeTargetElement,
);
const mergeTargetSelect = createMergeSelect(
  mergeTargetElement,
  mergeSourceElement,
);

const openMergeModal = (sourceLearning = null) => {
  clearSelect(mergeSourceSelect, { silent: true });
  clearSelect(mergeTargetSelect, { silent: true });

  if (sourceLearning) {
    setSelected(
      mergeSourceSelect,
      {
        id: sourceLearning.id,
        category_id: sourceLearning.category_id,
        text: learningLabel(
          sourceLearning.item_description,
          sourceLearning.category_name,
        ),
      },
      { silent: true },
    );
  }

  mergeModal.show();
};

const buildTable = (rows) => {
  window.categoryLearnings = rows.map(normalizeLearning);

  window.table = $(dataTableSelector).DataTable({
    language: getDataTablesLanguageOptions() || undefined,
    data: window.categoryLearnings,
    columns: [
      {
        data: 'item_description',
        title: __('Description'),
        render: function (data, type) {
          if (type === 'display') {
            return `<span>${escapeHtml(data)}</span>`;
          }

          return data;
        },
      },
      {
        data: 'category_name',
        title: __('Category'),
      },
      {
        data: 'usage_count',
        title: __('Usage'),
        type: 'num',
      },
      {
        data: 'active',
        title: __('Active'),
        render: function (data, type) {
          return booleanToTableIcon(data, type);
        },
        className: 'text-center activeIcon',
      },
      {
        data: 'active_filter',
        title: __('Active filter'),
        visible: false,
        searchable: true,
      },
      {
        data: 'category_id',
        title: __('Category filter'),
        visible: false,
        searchable: true,
      },
      {
        data: 'id',
        title: __('Actions'),
        className: 'dt-nowrap',
        orderable: false,
        searchable: false,
        render: function (_data, _type, row) {
          return `<button class="btn btn-xs btn-primary button-edit-learning" data-id="${row.id}" title="${escapeHtml(__('Edit'))}"><i class="fa fa-edit"></i></button>
              <button class="btn btn-xs btn-info button-merge-learning-row" data-id="${row.id}" title="${escapeHtml(__('Merge learned categories'))}"><i class="fa fa-random"></i></button>
                  <button class="btn btn-xs btn-danger button-delete-learning" data-id="${row.id}" title="${escapeHtml(__('Delete'))}"><i class="fa fa-trash"></i></button>`;
        },
      },
    ],
    createdRow: function (row, data) {
      if (!data.active) {
        $(row).addClass('text-muted');
      }
    },
    order: [[0, 'asc']],
    deferRender: true,
    scrollY: '500px',
    scrollCollapse: true,
    stateSave: false,
    processing: true,
    paging: false,
    initComplete: function (settings) {
      const tableElement = $(settings.table);

      tableElement.on('click', '.button-edit-learning', function () {
        const id = Number($(this).data('id'));
        const row = window.table.row((_, data) => Number(data.id) === id);
        if (row.any()) {
          app.showEditModal(row.data());
        }
      });

      tableElement.on('click', '.button-merge-learning-row', function () {
        const id = Number($(this).data('id'));
        const row = window.table.row((_, data) => Number(data.id) === id);
        if (row.any()) {
          openMergeModal(row.data());
        }
      });

      tableElement.on('click', 'td.activeIcon > i', function () {
        const icon = $(this);
        const row = window.table.row(icon.parents('tr'));

        if (!row.any()) {
          return;
        }

        if (icon.hasClass('fa-spinner')) {
          return;
        }

        const learning = row.data();
        const routeName = learning.active
          ? 'api.v1.category-learning.deactivate'
          : 'api.v1.category-learning.activate';
        const errorMessage = learning.active
          ? __('Could not deactivate the learned category')
          : __('Could not activate the learned category');

        icon.removeClass().addClass('fa fa-spinner fa-spin');

        window.axios
          .post(route(routeName, { categoryLearning: learning.id }))
          .then((response) => app.onLearningUpserted(response.data))
          .catch(() => toastHelpers.showErrorToast(errorMessage))
          .finally(() => {
            row.invalidate().draw(false);
          });
      });

      tableElement.on('click', '.button-delete-learning', function () {
        const id = Number($(this).data('id'));

        confirmDelete(__('Are you sure you want to delete this item?')).then(
          (result) => {
            if (!result.isConfirmed) {
              return;
            }

            window.axios
              .delete(
                route('api.v1.category-learning.destroy', {
                  categoryLearning: id,
                }),
              )
              .then(() => {
                window.categoryLearnings = window.categoryLearnings.filter(
                  (item) => Number(item.id) !== id,
                );
                window.table
                  .row((_, data) => Number(data.id) === id)
                  .remove()
                  .draw(false);
                toastHelpers.showSuccessToast(__('Learned category deleted'));
              })
              .catch(() =>
                toastHelpers.showErrorToast(
                  __('Could not delete the learned category'),
                ),
              );
          },
        );
      });
    },
  });

  $('input[name=table_filter_active]').on('change', function () {
    window.table.column(4).search(this.value).draw();
  });

  $('#table_filter_search_text').on('input', function () {
    window.table.search($(this).val()).draw();
  });

  createRemoteSelect('#table_filter_category', {
    url: '/api/v1/categories',
    params: (term) => ({ q: term || '*', withInactive: true }),
    mapResult: (item) => ({ id: item.id, text: item.full_name }),
    placeholder: __('Any'),
    onChange: (value) => {
      if (!value) {
        window.table.column(5).search('').draw();
        return;
      }

      window.table.column(5).search(`^${value}$`, true, false).draw();
    },
  });

  $('#button-new-learning').on('click', function () {
    app.showNewModal();
  });

  $('#button-merge-learning').on('click', function () {
    openMergeModal();
  });
};

window.axios
  .get(route('api.v1.category-learning.index'), {
    params: {
      status: 'all',
    },
  })
  .then((response) => {
    const rows = Array.isArray(response.data) ? response.data : [];
    buildTable(rows);
  })
  .catch(() => {
    toastHelpers.showErrorToast(__('Could not load the learned categories'));
    buildTable([]);
  });

$('#button-submit-merge-learning').on('click', function () {
  const sourceId = mergeSourceElement.value;
  const targetId = mergeTargetElement.value;

  if (!sourceId || !targetId) {
    toastHelpers.showErrorToast(
      __('Please select both a source and a target learned category'),
    );
    return;
  }

  if (sourceId === targetId) {
    toastHelpers.showErrorToast(
      __('Please select different learned categories'),
    );
    return;
  }

  window.axios
    .post(route('api.v1.category-learning.merge'), {
      source_id: sourceId,
      target_id: targetId,
    })
    .then((response) => {
      const merged = normalizeLearning(response.data);
      const mergedId = Number(merged.id);

      window.categoryLearnings = window.categoryLearnings.filter(
        (item) =>
          Number(item.id) !== Number(sourceId) && Number(item.id) !== mergedId,
      );
      window.categoryLearnings.push(merged);

      window.table
        .rows(
          (_, data) =>
            Number(data.id) === Number(sourceId) ||
            Number(data.id) === mergedId,
        )
        .remove();
      window.table.row.add(merged).draw(false);

      mergeModal.hide();
      toastHelpers.showSuccessToast(__('Learned categories merged'));
    })
    .catch((error) => {
      const message =
        error.response?.data?.message ||
        __('Could not merge the learned categories');
      toastHelpers.showErrorToast(message);
    });
});
