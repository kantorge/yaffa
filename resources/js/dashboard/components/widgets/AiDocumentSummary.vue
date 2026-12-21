<template>
  <widget-card
    id="widgetAiDocumentSummary"
    :title="__('widget.aiDocumentSummary.cardTitle')"
    :state="state"
    :message="
      state === 'empty' ? __('widget.aiDocumentSummary.noProvider') : null
    "
  >
    <template #empty-action>
      <a :href="settingsUrl" class="btn btn-sm btn-outline-primary">
        {{ __('AI provider settings') }}
      </a>
    </template>

    <ul class="list-group list-group-flush">
      <li
        class="list-group-item d-flex justify-content-between align-items-center"
      >
        <a :href="indexUrl()" class="text-decoration-none text-body">
          {{ __('widget.aiDocumentSummary.total') }}
        </a>
        <span class="badge bg-secondary rounded-pill">{{ summary.total }}</span>
      </li>
      <li
        class="list-group-item d-flex justify-content-between align-items-center"
      >
        <a
          :href="indexUrl('ready_for_review')"
          class="text-decoration-none text-body"
        >
          {{ __('widget.aiDocumentSummary.readyForReview') }}
        </a>
        <span
          class="badge rounded-pill"
          :class="summary.ready_for_review > 0 ? 'bg-warning' : 'bg-secondary'"
        >
          {{ summary.ready_for_review }}
        </span>
      </li>
      <li
        class="list-group-item d-flex justify-content-between align-items-center"
      >
        <a
          :href="indexUrl('processing_failed')"
          class="text-decoration-none text-body"
        >
          {{ __('widget.aiDocumentSummary.processingFailed') }}
        </a>
        <span
          class="badge rounded-pill"
          :class="summary.processing_failed > 0 ? 'bg-danger' : 'bg-secondary'"
        >
          {{ summary.processing_failed }}
        </span>
      </li>
      <li
        class="list-group-item d-flex justify-content-between align-items-center"
      >
        <a
          :href="autoRecordedUrl"
          class="text-decoration-none text-body"
          :title="__('widget.aiDocumentSummary.autoRecordedToReviewTitle')"
        >
          {{ __('widget.aiDocumentSummary.autoRecordedToReview') }}
        </a>
        <span
          class="badge rounded-pill"
          :class="
            summary.auto_recorded_to_review > 0 ? 'bg-info' : 'bg-secondary'
          "
        >
          {{ summary.auto_recorded_to_review }}
        </span>
      </li>
      <li
        v-if="summary.auto_dismissed_non_financial > 0"
        class="list-group-item d-flex justify-content-between align-items-center"
      >
        <a
          :href="indexUrl('dismissed')"
          class="text-decoration-none text-body"
          :title="__('widget.aiDocumentSummary.autoDismissedTitle')"
        >
          {{ __('widget.aiDocumentSummary.autoDismissed') }}
        </a>
        <span class="badge rounded-pill bg-info">
          {{ summary.auto_dismissed_non_financial }}
        </span>
      </li>
      <li
        v-if="summary.oldest_created_at"
        class="list-group-item d-flex justify-content-between align-items-center"
      >
        <a
          :href="indexUrl('ready_for_review', oldestDateString)"
          class="text-decoration-none text-body"
          :title="__('widget.aiDocumentSummary.oldestDocumentTitle')"
        >
          {{ __('widget.aiDocumentSummary.oldestDocument') }}
        </a>
        <span class="small">
          {{ oldestDateLabel }}
        </span>
      </li>
    </ul>

    <template v-if="state === 'ready'" #footer>
      <div class="text-end">
        <a :href="indexUrl()" class="btn btn-sm btn-outline-primary">
          {{ __('widget.aiDocumentSummary.viewDocuments') }}
        </a>
      </div>
    </template>
  </widget-card>
</template>

<script>
  import { __, toFormattedDate } from '@/shared/lib/i18n';
  import WidgetCard from '@/shared/ui/WidgetCard.vue';

  export default {
    name: 'AiDocumentSummary',

    components: {
      WidgetCard,
    },

    props: {
      // False if it is known in advance that there is no AI provider
      hasProvider: {
        type: Boolean,
        default: true,
      },
    },

    data() {
      return {
        settingsUrl: window.route('user.ai-settings'),
        // State of WidgetCard
        state: 'loading',
        summary: {
          total: 0,
          ready_for_review: 0,
          processing_failed: 0,
          auto_recorded_to_review: 0,
          auto_dismissed_non_financial: 0,
          oldest_created_at: null,
        },
        locale: window.YAFFA.userSettings.locale || 'en',
      };
    },

    computed: {
      autoRecordedUrl() {
        return `${window.route('ai-documents.index')}?review=auto-recorded`;
      },

      oldestDateString() {
        if (!this.summary.oldest_created_at) {
          return null;
        }
        return new Date(this.summary.oldest_created_at)
          .toISOString()
          .slice(0, 10);
      },

      oldestDateLabel() {
        if (!this.summary.oldest_created_at) {
          return null;
        }
        return toFormattedDate(
          new Date(this.summary.oldest_created_at),
          this.locale,
          null,
        );
      },
    },

    created() {
      if (!this.hasProvider) {
        this.state = 'empty';
        return;
      }

      axios
        .get(window.route('api.v1.documents.summary'))
        .then((response) => {
          if (!response.data.active_provider) {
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

      indexUrl(status = null, dateFrom = null) {
        const params = new URLSearchParams();

        if (status) {
          params.set('status', status);
        }

        if (dateFrom) {
          params.set('date_from', dateFrom);
        }

        const query = params.toString();
        const base = window.route('ai-documents.index');

        return query ? `${base}?${query}` : base;
      },
    },
  };
</script>
