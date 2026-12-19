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
    },

    data() {
      return {
        onboardingSteps: [],
        busy: false,
        // State of WidgetCard. Not shown until it is known whether the user has dismissed the
        // card, so it does not flash on every page that uses it.
        state: 'unavailable',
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
          if (response.data.dismissed) {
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
        this.tourData?.drive();
      },

      dismiss() {
        this.busy = true;
        axios
          .post(`/api/v1/onboarding/${this.topic}/dismiss`)
          .then(() => this.$refs.card.close())
          .finally(() => (this.busy = false));
      },
      __,
    },
  };
</script>
