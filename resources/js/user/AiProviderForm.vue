<template>
  <FormModal
    :id="id"
    ref="formModal"
    :action="config ? 'edit' : 'new'"
    :new-title="__('Add AI provider')"
    :edit-title="__('Edit AI provider')"
    size="lg"
    :form="form"
    v-on="{ 'hidden.coreui.modal': restoreFocus }"
    @submit="onSubmit"
  >
    <div class="row mb-3">
      <field-label
        :for="`${id}-name`"
        class="col-form-label col-sm-3"
        :text="__('Name (optional)')"
        :help="
          __(
            'Helps you tell your providers apart. If empty, the provider and the model are shown.',
          )
        "
      ></field-label>
      <div class="col-sm-9">
        <input
          :id="`${id}-name`"
          v-model="form.name"
          type="text"
          class="form-control"
          maxlength="255"
          :aria-describedby="`${id}-name-help`"
        />
        <HasError field="name" :form="form" />
      </div>
    </div>

    <div class="row mb-3">
      <label :for="`${id}-provider`" class="col-form-label col-sm-3">
        {{ __('Provider') }}
      </label>
      <div class="col-sm-9">
        <select
          :id="`${id}-provider`"
          v-model="form.provider"
          class="form-select"
          @change="onProviderChange"
        >
          <option value="">{{ __('Select provider…') }}</option>
          <option
            v-for="option in providerOptions"
            :key="option.key"
            :value="option.key"
            :disabled="!option.selectable"
          >
            {{ option.label }}
          </option>
        </select>
        <HasError field="provider" :form="form" />
      </div>
    </div>

    <div v-if="isCustomModelProvider" class="row mb-3">
      <label :for="`${id}-base_url`" class="col-form-label col-sm-3">
        {{ __('Base URL') }}
      </label>
      <div class="col-sm-9">
        <input
          :id="`${id}-base_url`"
          ref="baseUrl"
          v-model="form.base_url"
          type="url"
          class="form-control"
          maxlength="2048"
          placeholder="https://api.example.com/v1"
          :aria-describedby="`${id}-base_url-hint`"
        />
        <HasError field="base_url" :form="form" />
        <div :id="`${id}-base_url-hint`" class="form-text">
          {{
            __(
              'Base URL of an OpenAI-compatible API, including the version path (for example /v1). The server must support the Responses API (/v1/responses).',
            )
          }}
        </div>
      </div>
    </div>

    <div v-if="form.provider" class="row mb-3">
      <label :for="`${id}-model`" class="col-form-label col-sm-3">
        {{ __('Model') }}
      </label>
      <div class="col-sm-9">
        <input
          v-if="isCustomModelProvider"
          :id="`${id}-model`"
          v-model="form.model"
          type="text"
          class="form-control"
          maxlength="255"
          :placeholder="__('Model name')"
        />
        <select
          v-else
          :id="`${id}-model`"
          v-model="form.model"
          class="form-select"
          @change="onModelChange"
        >
          <option value="">{{ __('Select model…') }}</option>
          <option
            v-for="option in modelOptions"
            :key="option.key"
            :value="option.key"
            :disabled="!option.selectable"
          >
            {{ option.label }}
          </option>
        </select>
        <HasError field="model" :form="form" />
      </div>
    </div>

    <div v-if="selectionNotice" class="row mb-3">
      <div class="col-sm-9 offset-sm-3">
        <div class="alert alert-warning mb-0" role="alert">
          <i class="fa fa-exclamation-triangle me-2" aria-hidden="true"></i>
          {{ selectionNotice }}
        </div>
      </div>
    </div>

    <div v-if="canEnableVision" class="row mb-3">
      <div class="col-sm-9 offset-sm-3">
        <div class="form-check">
          <input
            :id="`${id}-vision_enabled`"
            v-model="form.vision_enabled"
            class="form-check-input"
            type="checkbox"
            :aria-describedby="`${id}-vision_enabled-hint`"
          />
          <label class="form-check-label" :for="`${id}-vision_enabled`">
            {{ __('Enable Vision AI for images') }}
          </label>
        </div>
        <HasError field="vision_enabled" :form="form" />
        <div :id="`${id}-vision_enabled-hint`" class="form-text">
          {{
            isCustomModelProvider
              ? __(
                  'Enable only if your model accepts image input, otherwise processing of images will fail.',
                )
              : __(
                  'Uses the selected model to process image-based documents. Additional AI costs apply.',
                )
          }}
        </div>
      </div>
    </div>

    <div v-if="form.provider" class="row mb-3">
      <label :for="`${id}-api_key`" class="col-form-label col-sm-3">
        {{ isCustomModelProvider ? __('API key (optional)') : __('API key') }}
      </label>
      <div class="col-sm-9">
        <input
          :id="`${id}-api_key`"
          v-model="form.api_key"
          type="password"
          class="form-control"
          autocomplete="new-password"
          maxlength="500"
          :disabled="form.remove_api_key"
          :placeholder="
            storedKeyApplies
              ? __('Leave blank to keep existing key')
              : __('Enter your API key')
          "
          :aria-describedby="`${id}-api_key-hint`"
        />
        <HasError field="api_key" :form="form" />
        <div :id="`${id}-api_key-hint`" class="form-text">{{ keyHint }}</div>
        <div
          v-if="isCustomModelProvider && storedKeyApplies"
          class="form-check"
        >
          <input
            :id="`${id}-remove_api_key`"
            v-model="form.remove_api_key"
            class="form-check-input"
            type="checkbox"
            @change="form.api_key = ''"
          />
          <label class="form-check-label" :for="`${id}-remove_api_key`">
            {{ __('Remove stored key') }}
          </label>
        </div>
        <HasError field="remove_api_key" :form="form" />
      </div>
    </div>

    <div aria-live="polite">
      <div
        v-if="testResult"
        class="alert mb-0 text-break"
        :class="testResult.success ? 'alert-success' : 'alert-danger'"
      >
        <i
          class="fa"
          :class="testResult.success ? 'fa-check-circle' : 'fa-times-circle'"
          aria-hidden="true"
        ></i>
        {{ testResult.message }}
      </div>
    </div>

    <template #footer>
      <button
        type="button"
        class="btn btn-outline-primary me-auto"
        :disabled="!canTest || testing || form.busy"
        dusk="button-test-connection"
        @click="testConnection"
      >
        <i
          class="fa me-1"
          :class="testing ? 'fa-spinner fa-spin' : 'fa-plug'"
          aria-hidden="true"
        ></i
        >{{ __('Test connection') }}
      </button>
    </template>
  </FormModal>
</template>

<script>
  import Form from 'vform';
  import { HasError } from 'vform/src/components/bootstrap5';
  import FieldLabel from '@/shared/ui/form/FieldLabel.vue';
  import FormModal from '@/shared/ui/FormModal.vue';
  import { __ } from '@/shared/lib/i18n';
  import * as toastHelpers from '@/shared/lib/toast';
  import { isModelAvailable, testProvider } from './aiProviders';

  const isSupported = (meta) => meta?.supported !== false;

  export default {
    name: 'AiProviderForm',
    components: { FieldLabel, FormModal, HasError },
    props: {
      id: { type: String, default: 'aiProviderModal' },
    },
    emits: ['saved'],
    data: () => ({
      catalogue: window.aiProviders || {},
      // The provider being edited, or null for a new one
      config: null,
      form: new Form({
        name: '',
        provider: '',
        model: '',
        base_url: '',
        vision_enabled: false,
        api_key: '',
        remove_api_key: false,
      }),
      testing: false,
      testResult: null,
      testRun: 0,
      opener: null,
    }),
    computed: {
      providerOptions() {
        return this.toOptions(
          Object.entries(this.catalogue),
          this.config?.provider,
          (key, meta) => meta.name,
        );
      },
      modelOptions() {
        const models = this.catalogue[this.form.provider]?.models || {};

        return this.toOptions(
          Array.isArray(models)
            ? models.map((name) => [name, {}])
            : Object.entries(models),
          this.keepsProvider ? this.config.model : null,
          (key) => key,
        );
      },
      isCustomModelProvider() {
        return Boolean(this.catalogue[this.form.provider]?.custom_models);
      },
      modelMeta() {
        return this.catalogue[this.form.provider]?.models?.[this.form.model];
      },
      canEnableVision() {
        return this.isCustomModelProvider || Boolean(this.modelMeta?.vision);
      },
      keepsProvider() {
        return this.config?.provider === this.form.provider;
      },
      selectionNotice() {
        if (!this.keepsProvider) {
          return '';
        }

        if (!isSupported(this.catalogue[this.form.provider])) {
          return __(
            'Your current provider is deprecated. You can keep it as-is, but once you change it, you cannot select it again.',
          );
        }

        if (!this.form.model && !isModelAvailable(this.config)) {
          return __('This model is no longer available. Select another one.');
        }

        return isSupported(this.modelMeta)
          ? ''
          : __(
              'Your current model is deprecated. You can keep it as-is, but once you change it, you cannot select it again.',
            );
      },
      // The server uses a stored key only for the provider and URL it was entered for
      storedKeyApplies() {
        return (
          this.keepsProvider &&
          this.config.has_api_key &&
          (this.config.base_url || '') === this.form.base_url
        );
      },
      keyHint() {
        if (this.storedKeyApplies) {
          return __(
            'Current key is hidden. Enter a new key only if you want to change it.',
          );
        }

        if (!this.config?.has_api_key) {
          return '';
        }

        return this.isCustomModelProvider
          ? __(
              'The stored key belongs to the previous provider or URL and will be removed. Enter a new one if the server needs it.',
            )
          : __('Changing the provider requires a new API key.');
      },
      canTest() {
        return Boolean(
          this.form.provider &&
          this.form.model &&
          (this.isCustomModelProvider
            ? this.form.base_url
            : this.form.api_key || this.storedKeyApplies),
        );
      },
      testedValues() {
        return JSON.stringify([
          this.form.provider,
          this.form.model,
          this.form.base_url,
          this.form.api_key,
          this.form.remove_api_key,
        ]);
      },
    },
    watch: {
      // A result, also one still on its way, is only valid for the values that were tested
      testedValues() {
        this.resetTest();
      },
      storedKeyApplies() {
        this.form.remove_api_key = false;
      },
    },
    methods: {
      show(config = null) {
        this.opener = document.activeElement;
        this.config = config;
        this.form.errors.clear();
        this.form.fill({
          name: config?.name || '',
          provider: config?.provider || '',
          model: config && isModelAvailable(config) ? config.model : '',
          base_url: config?.base_url || '',
          vision_enabled: Boolean(config?.vision_enabled),
          api_key: '',
          remove_api_key: false,
        });
        // The freshly-loaded values are the "clean" baseline for the dirty check in FormModal
        this.form.originalData = JSON.parse(JSON.stringify(this.form.data()));
        this.resetTest();

        this.$refs.formModal.show();
      },
      restoreFocus() {
        this.opener?.focus();
      },
      resetTest() {
        this.testRun++;
        this.testing = false;
        this.testResult = null;
      },
      // Deprecated entries can only be kept, not chosen
      toOptions(entries, current, label) {
        return entries.map(([key, meta]) => ({
          key,
          selectable: isSupported(meta) || key === current,
          label: isSupported(meta)
            ? label(key, meta)
            : `${label(key, meta)} (${__('Deprecated')})`,
        }));
      },
      onProviderChange() {
        this.form.model = '';
        this.form.base_url = '';
        this.form.vision_enabled = false;
      },
      onModelChange() {
        if (!this.canEnableVision) {
          this.form.vision_enabled = false;
        }
      },
      async testConnection() {
        this.resetTest();
        this.form.errors.clear();

        // The button does not submit the form, so trigger the native URL check here
        if (this.$refs.baseUrl && !this.$refs.baseUrl.reportValidity()) {
          return;
        }

        const run = this.testRun;
        this.testing = true;

        const result = await testProvider({
          ...this.form.data(),
          config_id: this.config?.id,
        });

        if (run !== this.testRun) {
          return;
        }

        this.testing = false;

        if (result.errors) {
          this.form.errors.set(result.errors);
        } else {
          this.testResult = result;
        }
      },
      async onSubmit() {
        const isNew = this.config === null;
        this.resetTest();

        let response;
        try {
          response = isNew
            ? await this.form.post(this.route('api.v1.ai.providers.store'))
            : await this.form.patch(
                this.route('api.v1.ai.providers.update', {
                  aiProviderConfig: this.config.id,
                }),
              );
        } catch (error) {
          // The form shows validation errors only
          if (error.response?.status !== 422) {
            this.form.errors.clear();
            toastHelpers.showErrorToast(
              __('An error occurred. Please try again later.'),
            );
          }
          return;
        }

        toastHelpers.showSuccessToast(
          isNew
            ? __('AI provider configuration created')
            : __('AI provider configuration updated'),
        );
        this.$emit('saved', response.data);
        this.$refs.formModal.hide();
      },
      __,
    },
  };
</script>
