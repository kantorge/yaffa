<template>
  <span class="help-popover-wrap">
    <button
      ref="trigger"
      type="button"
      class="help-popover-trigger"
      :aria-label="buttonLabel"
      :aria-describedby="descriptionId"
      aria-expanded="false"
      :data-help-content="content"
      :data-help-placement="placement"
    >
      <i class="fa" :class="icon" aria-hidden="true"></i>
    </button>
    <!-- Lets assistive technology read the help from the button and from the field -->
    <span :id="descriptionId" class="visually-hidden">{{ content }}</span>
  </span>
</template>

<script>
  import { __ } from '@/shared/lib/i18n';
  import { closeHelpPopover } from '@/shared/lib/help/popover';

  export default {
    name: 'InfoPopover',
    props: {
      content: { type: String, required: true },
      // Name of the thing being explained, used in the button's accessible name
      subject: { type: String, default: '' },
      // Set it to point a field's aria-describedby at the help text
      id: { type: String, default: '' },
      placement: { type: String, default: 'top' },
      // For status explanations, e.g. 'fa-triangle-exclamation text-warning'
      icon: { type: String, default: 'fa-circle-info' },
    },
    computed: {
      descriptionId() {
        return this.id || `help-popover-${this.$.uid}`;
      },
      buttonLabel() {
        return this.subject
          ? __('Help: :subject', { subject: this.subject })
          : __('More information');
      },
    },
    watch: {
      // An open popover holds the text it was opened with
      content() {
        closeHelpPopover(this.$refs.trigger);
      },
    },
    beforeUnmount() {
      closeHelpPopover(this.$refs.trigger);
    },
  };
</script>
