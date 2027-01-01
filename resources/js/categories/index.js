import 'datatables.net-bs5';

import {
  booleanToTableIcon,
  genericDataTablesActionButton,
  renderDeleteAssetButton,
  initializeActiveFilter,
  initializeDeleteAssetButtonListener,
  initializeStandardExternalSearch,
} from '@/shared/lib/datatable';

import {
  __,
  getDataTablesLanguageOptions,
  toFormattedDate,
} from '@/shared/lib/i18n';
import { escapeHtml, initializeBootstrapTooltips } from '@/shared/lib/helpers';
import * as toastHelpers from '@/shared/lib/toast';

const dataTableSelector = '#table';

// Matches the categories[]=<id> preset-filter URL convention used by the budget chart and
// schedules/budgets reports (see resources/js/reports/budgetchart.js).
function categoryFilteredReportUrl(baseUrl, categoryId) {
  const url = new URL(baseUrl);
  url.searchParams.append('categories[]', categoryId);
  return url.toString();
}

function recalculateChildrenCounts(categories) {
  const childrenCountByParentId = {};

  categories.forEach(function (category) {
    if (!category.parent || !category.parent.id) {
      return;
    }

    if (!childrenCountByParentId[category.parent.id]) {
      childrenCountByParentId[category.parent.id] = 0;
    }

    childrenCountByParentId[category.parent.id]++;
  });

  categories.forEach(function (category) {
    category.children_count = childrenCountByParentId[category.id] || 0;
  });
}

// Loop categories and prepare data for datatable
window.categories = window.categories.map(function (category) {
  // Parse first date if it exists
  if (category.transactions_min_date) {
    category.transactions_min_date = new Date(category.transactions_min_date);
  }
  // Parse last date if it exists
  if (category.transactions_max_date) {
    category.transactions_max_date = new Date(category.transactions_max_date);
  }

  return category;
});

/**
 * Define the conditions for the delete button, as required by the DataTables helper.
 */
const deleteButtonConditions = [
  {
    property: 'transactions_count_regular',
    value: 0,
    negate: false,
    errorMessage: __('It is already used in transactions.'),
  },
  {
    property: 'transactions_count_with_schedule',
    value: 0,
    negate: false,
    errorMessage: __('It is used in scheduled transactions.'),
  },
  {
    property: 'children_count',
    value: 0,
    negate: false,
    errorMessage: __('It has subcategories assigned.'),
  },
  {
    property: 'payees_defaulting_count',
    value: 0,
    negate: false,
    errorMessage: __('It is used as default category by some payees.'),
  },
  {
    property: 'payees_preferring_count',
    value: 0,
    negate: false,
    errorMessage: __('It is used as preferred category by some payees.'),
  },
  {
    property: 'payees_not_preferring_count',
    value: 0,
    negate: false,
    errorMessage: __('It is used as not preferred category by some payees.'),
  },
  {
    property: 'budgets_count',
    value: 0,
    negate: false,
    errorMessage: __('It is used by one or more budgets.'),
  },
];

window.table = $(dataTableSelector).DataTable({
  language: getDataTablesLanguageOptions() || undefined,
  data: window.categories,
  columns: [
    {
      data: 'name',
      title: __('Name'),
      render: function (data, type, row) {
        if (type !== 'display') {
          return data;
        }

        const link = `<a href="${escapeHtml(route('categories.show', { category: row.id }))}">${escapeHtml(data)}</a>`;

        if (!row.description) {
          return link;
        }

        const description = escapeHtml(row.description);

        return `${link} <button type="button" class="help-popover-trigger" aria-label="${escapeHtml(__('Help: :subject', { subject: row.name }))}" data-help-content="${description}"><i class="fa fa-circle-info" aria-hidden="true"></i></button>`;
      },
    },
    {
      data: 'parent',
      title: __('Parent category'),
      render: function (data, type) {
        if (type === 'filter') {
          return data ? '_child_' + data.name : '_parent_';
        }
        return data ? data.name : __('Not set');
      },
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
      data: 'tag_requirement',
      title: __('Tag requirement'),
      // Only shown once a category requires a tag
      visible: window.categories.some(
        (category) =>
          category.tag_requirement && category.tag_requirement !== 'none',
      ),
      render: function (data, type) {
        if (type !== 'display') {
          return data;
        }
        if (data === 'required') {
          return `<span class="badge bg-info">${__('Remind me to tag')}</span>`;
        }
        if (data === 'required_nil') {
          return `<span class="badge bg-info">${__('Tag as a claim (should balance to zero)')}</span>`;
        }
        return '';
      },
      className: 'text-center',
    },
    {
      // Display count of associated transactions, linking to the find-transactions
      // report filtered to this category
      data: 'transactions_count_regular',
      title: __('Transactions'),
      createdCell: function (td, _cellData, rowData) {
        $(td).toggleClass('not-set', rowData.transactions_count_regular === 0);
      },
      render: function (data, type, row) {
        if (type !== 'display') {
          return data;
        }
        if (!(data > 0)) {
          return __('Never used');
        }

        return `<a href="${categoryFilteredReportUrl(route('reports.transactions'), row.id)}">${data}</a>`;
      },
      type: 'num',
    },
    {
      // Display count of associated budgets (active or inactive), linking to the
      // schedules and budgets report filtered to this category
      data: 'budgets_count',
      title: __('Budgets'),
      createdCell: function (td, _cellData, rowData) {
        $(td).toggleClass('not-set', rowData.budgets_count === 0);
      },
      render: function (data, type, row) {
        if (type !== 'display') {
          return data;
        }
        if (!(data > 0)) {
          return __('None');
        }

        return `<a href="${categoryFilteredReportUrl(route('report.schedules'), row.id)}">${data}</a>`;
      },
      type: 'num',
    },
    {
      // Display first transaction date
      data: 'transactions_min_date',
      title: __('First transaction'),
      createdCell: function (td, _cellData, rowData) {
        $(td).toggleClass('not-set', !rowData.transactions_min_date);
      },
      render: function (data, type) {
        if (type === 'display') {
          return toFormattedDate(
            data,
            window.YAFFA.userSettings.locale,
            __('Never used'),
          );
        }

        return data || null;
      },
      type: 'date',
    },
    {
      // Display last transaction date
      data: 'transactions_max_date',
      title: __('Last transaction'),
      createdCell: function (td, _cellData, rowData) {
        $(td).toggleClass('not-set', !rowData.transactions_max_date);
      },
      render: function (data, type) {
        if (type === 'display') {
          return toFormattedDate(
            data,
            window.YAFFA.userSettings.locale,
            __('Never used'),
          );
        }

        return data || null;
      },
      type: 'date',
    },
    {
      data: 'id',
      title: __('Actions'),
      render: function (data, _type, row) {
        return (
          genericDataTablesActionButton(data, 'edit', 'categories.edit') +
          renderDeleteAssetButton(
            row,
            deleteButtonConditions,
            __('This category cannot be deleted.'),
          ) +
          '<a href="' +
          route('categories.merge.form', { categorySource: data }) +
          '" class="btn btn-xs btn-primary" title="' +
          __('Merge into another category') +
          '"><i class="fa fa-random"></i></a> '
        );
      },
      className: 'dt-nowrap',
      orderable: false,
      searchable: false,
    },
  ],
  createdRow: function (row, data) {
    if (!data.parent) {
      $('td:eq(1)', row).addClass('not-set');
    }
  },
  order: [[0, 'asc']],
  deferRender: true,
  scrollY: '500px',
  scrollCollapse: true,
  stateSave: false,
  processing: true,
  paging: false,
  drawCallback: function () {
    initializeBootstrapTooltips(document.querySelector(dataTableSelector));
  },
  initComplete: function (settings) {
    initializeBootstrapTooltips(document.querySelector(dataTableSelector));

    $(settings.table).on('click', 'td.activeIcon > i', function () {
      var row = $(settings.table).DataTable().row($(this).parents('tr'));

      // Do not request change if previous request is still in progress
      if ($(this).hasClass('fa-spinner')) {
        return false;
      }

      // Change icon to spinner
      $(this).removeClass().addClass('fa fa-spinner fa-spin');

      // Send request to change account active state
      $.ajax({
        type: 'PATCH',
        url: window.route('api.v1.categories.patch-active', row.data().id),
        data: JSON.stringify({
          _token: csrfToken,
          active: !row.data().active,
        }),
        contentType: 'application/json',
        context: this,
        success: function (data) {
          // Update row in table data source
          categories.filter((category) => category.id === data.id)[0].active =
            data.active;

          toastHelpers.showSuccessToast(__('Category active state changed'));
        },
        error: function (_data) {
          toastHelpers.showErrorToast(
            __('Could not change the active state of the category.'),
          );
        },
        complete: function (_data) {
          // Re-render row
          row.invalidate().draw(false);
        },
      });
    });
  },
});

// Listener for delete button. A full invalidate+redraw (rather than removing just the deleted
// row) is needed because deleting a category also changes children_count on its parent's other
// rows, which the delete button's own enabled/disabled state depends on.
initializeDeleteAssetButtonListener(
  dataTableSelector,
  'api.v1.categories.destroy',
  __('Category deleted'),
  function (id, tr) {
    window.categories = window.categories.filter(
      (category) => category.id !== id,
    );
    recalculateChildrenCounts(window.categories);
    table.row(tr).remove();
    table.rows().invalidate().draw(false);
  },
);

// Listeners for filters
initializeActiveFilter(table, 2);
initializeStandardExternalSearch(table);

$('input[name=table_filter_category_level]').on('change', function () {
  // If parents are needed, then exclude categories without parent
  if (this.value === 'parents') {
    table.column(1).search('_parent_').draw();
  }
  // If children are needed, then exclude categories with parent
  else if (this.value === 'children') {
    table.column(1).search('_child_').draw();
  } else {
    table.column(1).search('').draw();
  }
});
