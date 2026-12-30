import { __ } from '@/shared/lib/i18n';
import AccountBalance from './components/widgets/AccountBalance.vue';
import AiDocumentSummary from './components/widgets/AiDocumentSummary.vue';
import CategoryWaterfall from './components/widgets/CategoryWaterfall.vue';
import CurrentMonth from './components/widgets/CurrentMonth.vue';
import FreeCash from './components/widgets/FreeCash.vue';
import InvestmentPortfolio from './components/widgets/InvestmentPortfolio.vue';
import OnboardingCard from './components/widgets/OnboardingCard.vue';
import PortfolioBreakdown from './components/widgets/PortfolioBreakdown.vue';
import PayeeCategoryRecommendation from './components/widgets/PayeeCategoryRecommendation.vue';
import RechargeSummary from './components/widgets/RechargeSummary.vue';
import ScheduleCalendar from './components/widgets/ScheduleCalendar.vue';
import TransactionTemplates from './components/widgets/TransactionTemplates.vue';

/**
 * Every widget of the dashboard, by the type stored in the layout (never rename a type).
 *
 * - title, description: functions, as the texts are translated
 * - minW, defaultW: width in columns, out of 12
 * - usualHeight: in pixels, measured with the demo data. Reserved while the widget loads.
 * - props: function, extra props of the component
 * - grows: set it if the height depends on how much data the user has
 * - announce: set it on widgets added later, to mark them as new until the user has seen them in
 *   the gallery
 * - available: function, set it on widgets that only make sense for some users. While it returns
 *   false, the gallery does not offer the widget and it is not marked as new.
 */
export const WIDGETS = {
  onboarding: {
    component: OnboardingCard,
    title: () => __('Welcome to YAFFA!'),
    description: () => __('widget.onboardingCard.description'),
    icon: 'fa-list-check',
    minW: 4,
    defaultW: 5,
    usualHeight: 440,
    props: () => ({
      cardTitle: __('Welcome to YAFFA!'),
      cardBody: __('Complete these steps to get started with YAFFA.'),
      completedMessage: __(
        'Congratulations! Keep using YAFFA. You can dismiss this widget.',
      ),
      topic: 'dashboard',
      ignoreDismissal: true,
    }),
  },
  accountBalance: {
    component: AccountBalance,
    title: () => __('widget.accountBalance.cardTitle'),
    description: () => __('widget.accountBalance.description'),
    icon: 'fa-wallet',
    minW: 4,
    defaultW: 5,
    usualHeight: 240,
    grows: true,
  },
  payeeCategoryRecommendation: {
    component: PayeeCategoryRecommendation,
    title: () => __('widget.payeeCategoryRecommendation.cardTitle'),
    description: () => __('widget.payeeCategoryRecommendation.description'),
    icon: 'fa-lightbulb',
    minW: 4,
    defaultW: 5,
    usualHeight: 190,
  },
  transactionTemplates: {
    component: TransactionTemplates,
    title: () => __('widget.transactionTemplates.cardTitle'),
    description: () => __('widget.transactionTemplates.description'),
    icon: 'fa-bolt',
    minW: 4,
    defaultW: 5,
    usualHeight: 270,
    grows: true,
  },
  aiDocumentSummary: {
    component: AiDocumentSummary,
    title: () => __('widget.aiDocumentSummary.cardTitle'),
    description: () => __('widget.aiDocumentSummary.description'),
    icon: 'fa-robot',
    minW: 4,
    defaultW: 5,
    usualHeight: 315,
    // Set by DashboardController
    props: () => ({ hasProvider: window.dashboard.hasAiProvider }),
  },
  categoryWaterfall: {
    component: CategoryWaterfall,
    title: () => __('widget.categoryWaterfall.cardTitle'),
    description: () => __('widget.categoryWaterfall.description'),
    icon: 'fa-chart-column',
    minW: 5,
    defaultW: 7,
    usualHeight: 520,
  },
  scheduleCalendar: {
    component: ScheduleCalendar,
    title: () => __('widget.scheduleCalendar.cardTitle'),
    description: () => __('widget.scheduleCalendar.description'),
    icon: 'fa-calendar-days',
    minW: 5,
    defaultW: 7,
    usualHeight: 615,
  },
  currentMonth: {
    component: CurrentMonth,
    title: () => __('This month'),
    description: () => __('widget.currentMonth.description'),
    icon: 'fa-scale-balanced',
    minW: 3,
    defaultW: 5,
    usualHeight: 205,
    announce: true,
  },
  investmentPortfolio: {
    component: InvestmentPortfolio,
    title: () => __('widget.investmentPortfolio.cardTitle'),
    description: () => __('widget.investmentPortfolio.description'),
    icon: 'fa-briefcase',
    minW: 4,
    defaultW: 5,
    usualHeight: 195,
    grows: true,
    announce: true,
  },
  investmentPortfolioChart: {
    component: PortfolioBreakdown,
    title: () => __('widget.investmentPortfolioChart.cardTitle'),
    description: () => __('widget.investmentPortfolioChart.description'),
    icon: 'fa-chart-pie',
    minW: 4,
    defaultW: 5,
    usualHeight: 355,
    announce: true,
    props: () => ({ by: 'investment' }),
  },
  portfolioByGroup: {
    component: PortfolioBreakdown,
    title: () => __('widget.portfolioByGroup.cardTitle'),
    description: () => __('widget.portfolioByGroup.description'),
    icon: 'fa-layer-group',
    minW: 4,
    defaultW: 5,
    usualHeight: 355,
    announce: true,
    props: () => ({ by: 'group' }),
  },
  portfolioByAccount: {
    component: PortfolioBreakdown,
    title: () => __('widget.portfolioByAccount.cardTitle'),
    description: () => __('widget.portfolioByAccount.description'),
    icon: 'fa-building-columns',
    minW: 4,
    defaultW: 5,
    usualHeight: 355,
    announce: true,
    props: () => ({ by: 'account' }),
  },
  freeCash: {
    component: FreeCash,
    title: () => __('widget.freeCash.cardTitle'),
    description: () => __('widget.freeCash.description'),
    icon: 'fa-coins',
    minW: 4,
    defaultW: 5,
    usualHeight: 155,
    grows: true,
    announce: true,
  },
  rechargeSummary: {
    component: RechargeSummary,
    title: () => __('Recharges'),
    description: () => __('widget.rechargeSummary.description'),
    icon: 'fa-hand-holding-dollar',
    minW: 3,
    defaultW: 5,
    usualHeight: 175,
    announce: true,
    // Set by DashboardController
    available: () => window.dashboard.hasTagRequiredCategories,
  },
};

export const DEFAULT_LAYOUT = [
  { type: 'onboarding', x: 0, w: 5 },
  { type: 'accountBalance', x: 0, w: 5 },
  { type: 'payeeCategoryRecommendation', x: 0, w: 5 },
  { type: 'transactionTemplates', x: 0, w: 5 },
  { type: 'aiDocumentSummary', x: 0, w: 5 },
  { type: 'categoryWaterfall', x: 5, w: 7 },
  { type: 'scheduleCalendar', x: 5, w: 7 },
];

/** The "usual height" hint of the gallery and the phone view */
export function heightLabel({ usualHeight, grows }) {
  let height = __('dashboard.customize.heightTall');
  if (usualHeight < 250) {
    height = __('dashboard.customize.heightShort');
  } else if (usualHeight < 450) {
    height = __('dashboard.customize.heightMedium');
  }

  return grows ? __('dashboard.customize.heightGrows', { height }) : height;
}
