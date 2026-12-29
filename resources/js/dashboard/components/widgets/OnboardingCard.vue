<template>
  <widget-card ref="card" :title="cardTitle" :state="state">
    <div v-if="cardBody" class="card-body">
      {{ cardBody }}
    </div>
    <ul class="list-group list-group-flush">
      <li
        v-for="(step, index) in onboardingSteps"
        :key="index"
        class="list-group-item"
      >
        <div class="d-flex justify-content-between">
          <span>
            <i
              v-if="!step.complete"
              class="text-primary fa-regular fa-square me-2"
            ></i>
            <i
              v-if="step.complete"
              class="text-success fa-regular fa-square-check me-2"
            ></i>
            {{ step.title }}
          </span>
          <span v-show="!step.complete" class="text-end">
            <a v-if="step.link && step.cta" :href="step.link">{{ step.cta }}</a>
            <a v-if="step.link && step.icon" :href="step.link">
              <button class="btn btn-sm btn-outline-primary">
                <i :class="step.icon"></i>
              </button>
            </a>
            <button
              v-if="step.tour && step.icon"
              type="button"
              class="btn btn-sm btn-outline-primary"
              @click="startTour"
            >
              <i :class="step.icon"></i>
            </button>
          </span>
        </div>
      </li>
    </ul>

    <template v-if="state === 'ready'" #footer>
      <div class="d-flex justify-content-between">
        <div>
          <span v-show="onboardingComplete">
            {{ completedMessage }}
          </span>
        </div>
        <button
          class="btn btn-sm btn-outline-primary"
          data-testid="dismiss-onboarding"
          :disabled="busy"
          :title="__('widget.onboardingCard.dismissTitle')"
          type="button"
          @click="dismiss"
        >
          {{ __('widget.onboardingCard.dismissButton') }}
        </button>
      </div>
    </template>
  </widget-card>
</template>

<script>
  import { __ } from '@/shared/lib/i18n';
  import WidgetCard from '@/shared/ui/WidgetCard.vue';
  import { driver } from 'driver.js';
  import 'driver.js/dist/driver.css';

  export default {
    name: 'OnboardingCard',

    components: {
      WidgetCard,
    },

    // Not an event: the dashboard can replace the card while the request is pending, and Vue drops the
    // events of unmounted components. Other pages do not provide it.
    inject: {
      onOnboardingDismissed: { default: null },
    },

    props: {
      cardTitle: {
        type: String,
      },
      cardBody: {
        type: String,
      },
      completedMessage: {
        type: String,
      },
      topic: {
        type: String,
      },
      // Show the card even if it was dismissed. The dashboard decides in advance whether it is shown.
      // Elsewhere it appears only once it is known that it was not dismissed, so it does not flash.
      ignoreDismissal: {
        type: Boolean,
        default: false,
      },
    },

    data() {
      return {
        onboardingSteps: [],
        busy: false,
        // State of WidgetCard
        state: this.ignoreDismissal ? 'loading' : 'hidden',
        tourData: undefined,
      };
    },

    computed: {
      onboardingComplete() {
        return (
          this.onboardingSteps
            /**
             * @param {Object} step
             * @property {Boolean} step.complete
             */
            .filter((step) => !step.complete)
            /**
             * @param {Object} step
             * @property {Boolean} step.excluded
             */
            .filter((step) => !step.excluded).length === 0
        );
      },
    },

    created() {
      let vue = this;

      axios
        .get('/api/v1/onboarding/' + this.topic)
        .then((response) => {
          if (response.data.dismissed && !vue.ignoreDismissal) {
            return;
          }

          vue.onboardingSteps = response.data.steps;

          // Define the onboarding tour for the first step with a tour
          const tourData = response.data.steps.find((step) => step.tour);
          if (tourData && window.onboardingTourSteps) {
            vue.tourData = driver({
              showProgress: true,
              steps: window.onboardingTourSteps,
              onDestroyStarted: () => {
                if (!vue.tourData.hasNextStep()) {
                  axios
                    .post(`/api/v1/onboarding/${vue.topic}/complete-tour`)
                    .then(() => {
                      vue.onboardingSteps.forEach((step) => {
                        if (step.tour) {
                          step.complete = true;
                        }
                      });
                    });
                  vue.tourData.destroy();
                } else {
                  vue.tourData.destroy();
                }
              },
            });
          }

          vue.state = 'ready';
        })
        .catch(() => {
          vue.state = 'error';
        });
    },

    methods: {
      startTour() {
        // What is on the page can change after the card was loaded
        this.tourData?.setSteps(
          window.onboardingTourSteps.filter(
            (step) =>
              !step.skipIfMissing || document.querySelector(step.element),
          ),
        );
        this.tourData?.drive();
      },

      dismiss() {
        this.busy = true;
        axios
          .post(`/api/v1/onboarding/${this.topic}/dismiss`)
          .then(() => {
            this.onOnboardingDismissed?.();
            this.$refs.card?.close();
          })
          .finally(() => (this.busy = false));
      },
      __,
    },
  };
</script>
