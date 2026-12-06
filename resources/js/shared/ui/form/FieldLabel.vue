<template>
  <div class="field-label">
    <label :for="$props.for">{{ text }}<slot></slot></label>
    <info-popover
      v-if="help"
      :id="$props.for ? `${$props.for}-help` : ''"
      :content="help"
      :subject="text"
    ></info-popover>
  </div>
</template>

<script>
  import InfoPopover from '@/shared/ui/InfoPopover.vue';

  export default {
    name: 'FieldLabel',
    components: { InfoPopover },
    props: {
      // id of the labelled control; with `help` it also yields the id `<for>-help`
      for: { type: String, default: null },
      text: { type: String, required: true },
      help: { type: String, default: '' },
    },
  };
</script>
