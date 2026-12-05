<template>
  <FormModal
    :id="id"
    ref="formModal"
    :action="action"
    :new-title="__('Add new inflation rate')"
    :edit-title="__('Edit inflation rate')"
    :form="form"
    @submit="onSubmit"
  >
    <div class="row mb-3">
      <label :for="`${id}-year`" class="form-label col-sm-3">
        {{ __('Year') }}
      </label>
      <div class="col-sm-9">
        <input
          :id="`${id}-year`"
          v-model="form.year"
          class="form-control"
          type="number"
          min="1900"
          :max="currentYear"
          step="1"
          required
        />
        <HasError field="year" :form="form" />
      </div>
    </div>

    <div class="row mb-3">
      <label :for="`${id}-rate`" class="form-label col-sm-3">
        {{ __('Inflation') }}
      </label>
      <div class="col-sm-9">
        <div class="input-group">
          <input
            :id="`${id}-rate`"
            v-model="form.rate"
            class="form-control"
            type="number"
            min="-99.99"
            max="1000"
            step="0.01"
            required
          />
          <span class="input-group-text">%</span>
        </div>
        <HasError field="rate" :form="form" />
        <small class="form-text text-muted">
          {{
            __(
              'Average price change compared to the previous year. Use a negative number for deflation.',
            )
          }}
        </small>
      </div>
    </div>
  </FormModal>
</template>

<script>
  import Form from 'vform';
  import { HasError } from 'vform/src/components/bootstrap5';

  import FormModal from '@/shared/ui/FormModal.vue';
  import { __ } from '@/shared/lib/i18n';
  import { showErrorToast } from '@/shared/lib/toast';

  export default {
    name: 'InflationRateForm',

    components: {
      FormModal,
      HasError,
    },

    props: {
      action: {
        type: String,
        default: 'new',
      },
      id: {
        type: String,
        default: 'newInflationRateModal',
      },
    },

    emits: ['saved'],

    data() {
      return {
        form: new Form({
          year: '',
          rate: '',
        }),
        rateId: null,
        currentYear: new Date().getFullYear(),
      };
    },

    methods: {
      show(rate = null) {
        this.form.errors.clear();
        this.rateId = rate?.id ?? null;
        this.form.year = rate?.year ?? '';
        this.form.rate = rate ? Number(rate.rate) : '';

        // The freshly-loaded values are the "clean" baseline for the dirty check in FormModal
        this.form.originalData = JSON.parse(JSON.stringify(this.form.data()));

        this.$refs.formModal.show();
      },

      async onSubmit() {
        let response;

        try {
          response =
            this.action === 'new'
              ? await this.form.post(route('api.v1.inflation-rates.store'))
              : await this.form.patch(
                  route('api.v1.inflation-rates.update', {
                    inflationRate: this.rateId,
                  }),
                );
        } catch (error) {
          // Validation errors are displayed by the form, anything else needs a toast
          if (!error.response || !this.form.errors.any()) {
            showErrorToast(__('Error while saving inflation rate'));
          }
          return;
        }

        this.$emit('saved', response.data);

        this.$refs.formModal.hide();
      },

      __,
    },
  };
</script>
