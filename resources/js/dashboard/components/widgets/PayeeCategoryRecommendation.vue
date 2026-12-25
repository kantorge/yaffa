<template>
  <widget-card
    id="widgetPayeeCategoryRecommendation"
    ref="card"
    :title="__('widget.payeeCategoryRecommendation.cardTitle')"
    :state="state"
    :message="
      state === 'empty' ? __('widget.payeeCategoryRecommendation.empty') : null
    "
    :min-body-height="suggestion ? null : 112"
  >
    <div class="card-body">
      <p v-html="paragraph"></p>
      <div v-if="!success">
        <button
          type="button"
          class="btn btn-success me-2"
          :title="__('widget.payeeCategoryRecommendation.acceptTitle')"
          :disabled="busy"
          @click="accept"
        >
          {{ __('widget.payeeCategoryRecommendation.acceptButton') }}
        </button>
        <button
          type="button"
          class="btn btn-primary me-2"
          :title="__('widget.payeeCategoryRecommendation.maybeLaterTitle')"
          :disabled="busy"
          @click="$refs.card.close()"
        >
          {{ __('widget.payeeCategoryRecommendation.maybeLaterButton') }}
        </button>
        <button
          type="button"
          class="btn btn-outline-secondary me-2"
          :title="__('widget.payeeCategoryRecommendation.dismissTitle')"
          :disabled="busy"
          @click="dismiss"
        >
          {{ __('widget.payeeCategoryRecommendation.dismissButton') }}
        </button>
      </div>
    </div>

    <template v-if="error || success" #footer>
      <span v-if="error" class="text-danger">{{
        __('widget.payeeCategoryRecommendation.error')
      }}</span>
      <span v-if="success" class="text-success">{{
        __('widget.payeeCategoryRecommendation.success')
      }}</span>
    </template>
  </widget-card>
</template>

<script>
  import { __ } from '@/shared/lib/i18n';
  import WidgetCard from '@/shared/ui/WidgetCard.vue';

  export default {
    components: {
      WidgetCard,
    },

    props: {
      // A ready suggestion of one payee (payee page). Without it, the widget asks the
      // API for a random pending suggestion (dashboard).
      suggestion: {
        type: Object,
        default: null,
      },
    },
    emits: ['accepted'],
    data() {
      return {
        payeeSuggestion: this.suggestion,
        // State of WidgetCard
        state: this.suggestion ? 'ready' : 'loading',
        error: false,
        busy: false,
        success: false,
      };
    },

    computed: {
      payeePageLink() {
        return this.route('account-entity.show', {
          account_entity: this.payeeSuggestion.payee_id,
        });
      },

      paragraph() {
        if (!this.payeeSuggestion) {
          return '';
        }

        return __('widget.payeeCategoryRecommendation.paragraph', {
          payeeLink: this.payeeLink,
          categoryText: this.categoryText,
          maxCount: this.payeeSuggestion.max,
          totalCount: this.payeeSuggestion.sum,
        });
      },

      payeeLink() {
        return `<strong><a href="${this.payeePageLink}">${this.escapeHtml(this.payeeSuggestion.payee)}</a></strong>`;
      },

      categoryText() {
        return `<strong>${this.escapeHtml(this.payeeSuggestion.category)}</strong>`;
      },
    },

    created() {
      if (this.suggestion) {
        return;
      }

      axios
        .get('/api/v1/payees/category-suggestions/default')
        .then((response) => {
          // The response is empty if there is nothing to suggest
          this.payeeSuggestion = response.data || null;
          this.state = this.payeeSuggestion ? 'ready' : 'empty';
        })
        .catch(() => {
          this.state = 'error';
        });
    },

    methods: {
      accept() {
        this.busy = true;
        let vue = this;

        axios
          .post(
            '/api/v1/payees/' +
              this.payeeSuggestion.payee_id +
              '/category-suggestions/accept/' +
              this.payeeSuggestion.max_category_id,
          )
          .then(function () {
            vue.success = true;
            vue.error = false;
            vue.$emit('accepted', vue.payeeSuggestion);
          })
          .catch(function () {
            vue.success = false;
            vue.error = true;
          })
          .finally(() => (vue.busy = false));
      },

      dismiss() {
        this.busy = true;

        axios
          .post(
            '/api/v1/payees/' +
              this.payeeSuggestion.payee_id +
              '/category-suggestions/dismiss',
          )
          .then(() => this.$refs.card.close())
          .catch(() => (this.error = true))
          .finally(() => (this.busy = false));
      },

      escapeHtml(value) {
        const textNode = document.createElement('div');
        textNode.textContent = value;

        return textNode.innerHTML;
      },
      __,
    },
  };
</script>
