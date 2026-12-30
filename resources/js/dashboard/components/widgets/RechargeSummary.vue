<template>
  <widget-card
    id="widgetRechargeSummary"
    :title="__('Recharges')"
    :state="state"
    :message="state === 'empty' ? __('widget.rechargeSummary.empty') : null"
  >
    <template #empty-action>
      <a
        :href="route('categories.index')"
        class="btn btn-sm btn-outline-primary"
      >
        {{ __('Categories') }}
      </a>
    </template>

    <ul class="list-group list-group-flush">
      <li
        class="list-group-item d-flex justify-content-between align-items-center"
      >
        <a
          :href="route('reports.recharges.untagged')"
          class="text-decoration-none text-body"
        >
          {{ __('Items missing a recharge tag') }}
        </a>
        <span
          class="badge rounded-pill"
          :class="summary.untagged_items > 0 ? 'bg-warning' : 'bg-secondary'"
          data-testid="recharge-untagged-count"
        >
          {{ summary.untagged_items }}
        </span>
      </li>
      <li
        class="list-group-item d-flex justify-content-between align-items-center"
      >
        <a
          :href="route('reports.recharges.open')"
          class="text-decoration-none text-body"
        >
          {{ __('Open recharge tags') }}
        </a>
        <span
          class="badge rounded-pill"
          :class="summary.open_tags > 0 ? 'bg-info' : 'bg-secondary'"
          data-testid="recharge-open-count"
        >
          {{ summary.open_tags }}
        </span>
      </li>
      <li
        v-if="summary.settled_active_tags > 0"
        class="list-group-item d-flex justify-content-between align-items-center"
      >
        <a
          :href="route('reports.recharges.open')"
          class="text-decoration-none text-body"
        >
          {{ __('Settled tags to deactivate') }}
        </a>
        <span
          class="badge rounded-pill bg-success"
          data-testid="recharge-settled-count"
        >
          {{ summary.settled_active_tags }}
        </span>
      </li>
    </ul>
  </widget-card>
</template>

<script>
  import { __ } from '@/shared/lib/i18n';
  import WidgetCard from '@/shared/ui/WidgetCard.vue';

  export default {
    name: 'RechargeSummary',

    components: {
      WidgetCard,
    },

    data() {
      return {
        // State of WidgetCard
        state: 'loading',
        summary: {
          untagged_items: 0,
          open_tags: 0,
          settled_active_tags: 0,
        },
      };
    },

    created() {
      axios
        .get(window.route('api.v1.reports.recharges.summary'))
        .then((response) => {
          // No category requires a tag (any more)
          if (!response.data.enabled) {
            this.state = 'empty';
            return;
          }

          this.summary = response.data;
          this.state = 'ready';
        })
        .catch(() => {
          this.state = 'error';
        });
    },

    methods: {
      __,
    },
  };
</script>
