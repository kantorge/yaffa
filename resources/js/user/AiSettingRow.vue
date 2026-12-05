<template>
  <div class="row mb-3">
    <field-label
      :for="field.name"
      :text="field.label"
      :help="field.help"
      class="col-form-label col-sm-4"
    ></field-label>
    <div class="col-sm-8">
      <input
        :id="field.name"
        v-model="value"
        :type="field.type || 'number'"
        class="form-control"
        :name="field.name"
        :step="field.step"
        :min="field.min"
        :max="field.max"
        :maxlength="field.maxlength"
        :placeholder="field.placeholder"
        :aria-describedby="`${field.name}-help`"
      />
      <HasError :field="field.name" :form="form" />
    </div>
  </div>
</template>

<script>
  import { HasError } from 'vform/src/components/bootstrap5';
  import FieldLabel from '@/shared/ui/form/FieldLabel.vue';

  export default {
    name: 'AiSettingRow',
    components: { FieldLabel, HasError },
    props: {
      // { name, label, help, type?, step?, min?, max?, maxlength?, placeholder? }
      field: { type: Object, required: true },
      form: { type: Object, required: true },
      modelValue: { type: [String, Number], default: null },
    },
    emits: ['update:modelValue'],
    computed: {
      value: {
        get() {
          return this.modelValue;
        },
        set(value) {
          this.$emit('update:modelValue', value);
        },
      },
    },
  };
</script>
