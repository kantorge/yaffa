<template>
  <div class="row">
    <div class="col-md-5">
      <onboarding-card
        :card-title="__('Welcome to YAFFA!')"
        :card-body="
          __(
            'We recommend completing the following steps to have a great experience with YAFFA.',
          )
        "
        :completed-message="
          __('Congratulations! Keep using YAFFA. You can dismiss this widget.')
        "
        topic="dashboard"
        class="mb-4"
      ></onboarding-card>
      <account-balance :usual-height="240" class="mb-4"></account-balance>
      <payee-category-recommendation
        :usual-height="190"
        class="mb-4"
      ></payee-category-recommendation>
      <transaction-templates
        :usual-height="170"
        class="mb-4"
      ></transaction-templates>
      <ai-document-summary
        :usual-height="315"
        class="mb-4"
      ></ai-document-summary>
    </div>
    <!-- /.col -->

    <div class="col-md-7">
      <category-waterfall :usual-height="520" class="mb-4"></category-waterfall>
      <schedule-calendar :usual-height="615" class="mb-4"></schedule-calendar>
    </div>
    <!-- /.col -->
  </div>
  <!-- /.row -->
</template>

<script>
  import AccountBalance from './widgets/AccountBalance.vue';
  import CategoryWaterfall from './widgets/CategoryWaterfall.vue';
  import ScheduleCalendar from './widgets/ScheduleCalendar.vue';
  import PayeeCategoryRecommendation from './widgets/PayeeCategoryRecommendation.vue';
  import OnboardingCard from './widgets/OnboardingCard.vue';
  import AiDocumentSummary from './widgets/AiDocumentSummary.vue';
  import TransactionTemplates from './widgets/TransactionTemplates.vue';

  export default {
    components: {
      'account-balance': AccountBalance,
      'category-waterfall': CategoryWaterfall,
      'schedule-calendar': ScheduleCalendar,
      'payee-category-recommendation': PayeeCategoryRecommendation,
      'onboarding-card': OnboardingCard,
      'ai-document-summary': AiDocumentSummary,
      'transaction-templates': TransactionTemplates,
    },
  };
</script>
