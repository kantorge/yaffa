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
        'Enter where the money comes from, where it goes, when, and how much. For a transfer between accounts with different currencies, enter both amounts.',
      ),
    },
  },
  {
    element: '#transaction-items-card',
    // Transfers have no items
    skipMissingElement: true,
    popover: {
      title: __('Transaction items'),
      description: __(
        'Split the amount between categories, if you need to. What you leave unassigned goes to the default category of the payee, if it has one.',
      ),
    },
  },
  {
    element: '#transaction-form-footer',
    popover: {
      title: __('Check and save'),
      description: __(
        'See how much of the amount is assigned to items, and whether a similar transaction is already recorded. You can also choose where to continue after saving.',
      ),
    },
  },
];

const app = createApp({});
app.component('OnboardingCard', OnboardingCard);

// Add global translator function
app.config.globalProperties.__ = window.__;
installRouteGlobal(app);

import TransactionContainerStandard from './components/form/ContainerStandard.vue';
app.component('TransactionContainerStandard', TransactionContainerStandard);

app.mount('#app');
