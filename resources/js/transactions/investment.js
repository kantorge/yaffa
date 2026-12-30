import { createApp } from 'vue';
import { installRouteGlobal } from '@/shared/lib/vue/installRouteGlobal';
import { __ } from '@/shared/lib/i18n';
import OnboardingCard from '@/dashboard/components/widgets/OnboardingCard.vue';

// Steps of the guided tour in the onboarding card
window.onboardingTourSteps = [
  {
    element: '#transaction-type-card',
    popover: {
      title: __('Transaction type'),
      description: __(
        'Choose the type first, because it decides which fields are shown. The type and the schedule setting cannot be changed after saving.',
      ),
    },
  },
  {
    element: '#transaction-properties-card',
    popover: {
      title: __('Properties'),
      description: __(
        'Select the account, the investment and the date. The account and the investment must have the same currency.',
      ),
    },
  },
  {
    element: '#transaction-amounts-card',
    popover: {
      title: __('Amounts'),
      description: __(
        'The transaction type decides which of these fields you can fill in. You can also store the price as the price of the investment on that date.',
      ),
    },
  },
  {
    element: '#transaction-form-footer',
    popover: {
      title: __('Check and save'),
      description: __(
        'See the total effect on your account, and choose where to continue after saving.',
      ),
    },
  },
];

const app = createApp({});
app.component('OnboardingCard', OnboardingCard);

// Add global translator function
app.config.globalProperties.__ = window.__;
installRouteGlobal(app);

import TransactionContainerInvestment from './components/form/ContainerInvestment.vue';
app.component('TransactionContainerInvestment', TransactionContainerInvestment);

app.mount('#app');
