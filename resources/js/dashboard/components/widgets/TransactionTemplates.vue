<template>
  <widget-card
    id="widgetTransactionTemplates"
    :title="__('widget.transactionTemplates.cardTitle')"
    :state="state"
    :message="
      state === 'empty' ? __('widget.transactionTemplates.empty') : null
    "
    :min-body-height="MIN_BODY_HEIGHT"
  >
    <ul class="list-group list-group-flush">
      <li
        v-for="template in templates"
        :key="template.id"
        class="list-group-item d-flex justify-content-between align-items-center"
      >
        <div class="text-truncate me-2">
          <div class="fw-semibold text-truncate">{{ template.name }}</div>
          <small v-if="template.payee_name" class="text-muted">
            {{ template.payee_name }}
          </small>
        </div>
        <button
          class="btn btn-sm btn-primary flex-shrink-0"
          type="button"
          :data-testid="'use-template-' + template.id"
          :disabled="busyId === template.id"
          @click="use(template)"
        >
          {{ __('widget.transactionTemplates.use') }}
        </button>
      </li>
    </ul>

    <template #footer>
      <div class="text-end">
        <a :href="indexUrl" class="btn btn-sm btn-outline-primary">
          {{ __('widget.transactionTemplates.manage') }}
        </a>
      </div>
    </template>
  </widget-card>
</template>

<script>
  import { __ } from '@/shared/lib/i18n';
  import WidgetCard from '@/shared/ui/WidgetCard.vue';
  import { useTemplate } from '@/transaction-templates/useTemplate';

  const LIMIT = 6;
  // Three rows with a payee
  const MIN_BODY_HEIGHT = 180;

  export default {
    name: 'TransactionTemplates',

    components: {
      WidgetCard,
    },

    data() {
      return {
        // State of WidgetCard
        state: 'loading',
        templates: [],
        busyId: null,
        indexUrl: window.route('transaction-templates.index'),
      };
    },

    created() {
      axios
        .get(
          window.route('api.v1.transaction-templates.index', {
            featured: 1,
            limit: LIMIT,
          }),
        )
        .then((response) => {
          this.templates = response.data;
          this.state = this.templates.length ? 'ready' : 'empty';
        })
        .catch(() => {
          this.state = 'error';
        });
    },

    beforeCreate() {
      this.MIN_BODY_HEIGHT = MIN_BODY_HEIGHT;
    },

    methods: {
      __,

      use(template) {
        this.busyId = template.id;
        useTemplate(template.id).finally(() => {
          this.busyId = null;
        });
      },
    },
  };
</script>
