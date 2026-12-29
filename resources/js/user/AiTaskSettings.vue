<template>
  <div id="aiTaskSettings" class="card h-100">
    <div class="card-header">
      <div class="card-title">
        {{ __('AI tasks') }}
        <info-popover
          v-if="!aiProcessingEnabled"
          icon="fa-triangle-exclamation text-warning"
          :subject="__('AI tasks')"
          :content="
            __(
              'These settings can be provided, but will not take effect until AI processing is enabled.',
            )
          "
        ></info-popover>
        <info-popover
          :subject="__('AI tasks')"
          :content="
            __(
              'Choose which provider does each task, and so receives the data it needs.',
            )
          "
        ></info-popover>
      </div>
    </div>

    <div v-if="sandbox_mode" class="card-body">
      <div class="alert alert-warning mb-0">
        {{ __('You are in sandbox mode. You cannot change the AI settings.') }}
      </div>
    </div>
    <div v-else-if="loading" class="card-body text-center" role="status">
      <i class="fa fa-spinner fa-spin" aria-hidden="true"></i>
      {{ __('Loading settings…') }}
    </div>
    <div v-else-if="loadFailed" class="card-body">
      <div class="alert alert-danger mb-0" role="alert">
        <p>{{ __('Could not load the AI tasks.') }}</p>
        <button
          type="button"
          class="btn btn-sm btn-outline-danger"
          @click="$emit('reload')"
        >
          {{ __('Try again') }}
        </button>
      </div>
    </div>
    <div v-else-if="providers.length === 0" class="card-body text-center">
      {{ __('Use "Add provider" first, then you can assign tasks to it.') }}
    </div>
    <form v-else class="d-flex flex-column flex-grow-1" @submit.prevent="save">
      <div class="card-body">
        <template v-for="group in groups" :key="group.title">
          <h6 class="text-muted mb-3">{{ group.title }}</h6>
          <div
            v-for="(task, index) in group.tasks"
            :key="task.task"
            class="row mb-3"
          >
            <field-label
              :for="`ai-task-${task.task}`"
              class="col-form-label col-sm-5"
              :text="
                group.numbered ? `${index + 1}. ${task.label}` : task.label
              "
              :help="task.description"
            ></field-label>
            <div class="col-sm-7">
              <select
                :id="`ai-task-${task.task}`"
                v-model="selected[task.task]"
                class="form-select"
                :class="{ 'is-invalid': errors[task.task] }"
                :aria-describedby="`ai-task-${task.task}-help ai-task-${task.task}-status`"
                @change="delete errors[task.task]"
              >
                <option
                  v-for="option in optionsFor(task.task)"
                  :key="option.value"
                  :value="option.value"
                  :disabled="option.disabled"
                >
                  {{ option.label }}
                </option>
              </select>
              <div :id="`ai-task-${task.task}-status`" aria-live="polite">
                <div v-if="errors[task.task]" class="text-danger small mt-1">
                  {{ errors[task.task] }}
                </div>
                <div
                  v-else-if="warningFor(task.task)"
                  class="text-danger small mt-1"
                >
                  <i class="fa fa-triangle-exclamation" aria-hidden="true"></i>
                  {{ warningFor(task.task) }}
                </div>
              </div>
            </div>
          </div>
        </template>
      </div>
      <div class="card-footer text-end mt-auto">
        <button
          type="submit"
          class="btn btn-primary"
          :disabled="saving || !hasChanges"
          dusk="button-save-ai-tasks"
        >
          <i
            class="fa me-1"
            :class="saving ? 'fa-spinner fa-spin' : 'fa-save'"
            aria-hidden="true"
          ></i
          >{{ __('Save changes') }}
        </button>
      </div>
    </form>
  </div>
</template>

<script>
  import FieldLabel from '@/shared/ui/form/FieldLabel.vue';
  import InfoPopover from '@/shared/ui/InfoPopover.vue';
  import { __ } from '@/shared/lib/i18n';
  import * as toastHelpers from '@/shared/lib/toast';
  import {
    changedAssignments,
    isModelAvailable,
    mergeAssignments,
    providerLabel,
  } from './aiProviders';

  const TESSERACT = 'tesseract';

  export default {
    name: 'AiTaskSettings',
    components: { FieldLabel, InfoPopover },
    props: {
      // As returned by GET /ai/providers and GET /ai/tasks
      providers: { type: Array, required: true },
      tasks: { type: Array, required: true },
      loading: { type: Boolean, default: false },
      loadFailed: { type: Boolean, default: false },
      tesseractAvailable: { type: Boolean, default: false },
      aiProcessingEnabled: { type: Boolean, default: true },
    },
    // `reload` asks the page to fetch the providers and the tasks again
    emits: ['reload'],
    data: () => ({
      // Task => null (not assigned), 'tesseract' or a provider ID
      selected: {},
      saved: {},
      errors: {},
      saving: false,
      sandbox_mode: window.YAFFA.config.sandbox_mode,
    }),
    computed: {
      groups() {
        const isImport = ({ task }) => task === 'import_profile_suggestion';

        return [
          {
            title: __('Processing documents'),
            tasks: this.tasks.filter((task) => !isImport(task)),
            // The numbers show the processing order
            numbered: true,
          },
          {
            title: __('Importing files'),
            tasks: this.tasks.filter(isImport),
            numbered: false,
          },
        ];
      },
      defaultProvider() {
        return this.providers.find(({ is_default }) => is_default);
      },
      hasChanges() {
        return (
          Object.keys(changedAssignments(this.selected, this.saved)).length > 0
        );
      },
      // What "Automatic" means for reading images now, in the order of use
      automaticLabel() {
        const provider = this.defaultProvider?.can_read_images
          ? providerLabel(this.defaultProvider)
          : null;

        if (this.tesseractAvailable && provider) {
          return __('Automatic (Tesseract, then :provider)', { provider });
        }

        if (this.tesseractAvailable || provider) {
          return __('Automatic (:provider)', {
            provider: provider || 'Tesseract',
          });
        }

        return __('Automatic');
      },
    },
    watch: {
      tasks: {
        immediate: true,
        handler(tasks) {
          const reloaded = Object.fromEntries(
            tasks.map(({ task, assignment }) => [task, assignment]),
          );
          this.selected = mergeAssignments(
            this.selected,
            this.saved,
            reloaded,
            this.providers,
          );
          this.saved = reloaded;
        },
      },
    },
    methods: {
      optionsFor(task) {
        const toOption = (provider) => ({
          value: provider.id,
          label: providerLabel(provider),
        });

        if (task !== 'ocr') {
          return [
            {
              value: null,
              label: __('Default (:provider)', {
                provider: this.defaultProvider
                  ? providerLabel(this.defaultProvider)
                  : '',
              }),
            },
            ...this.providers.map(toOption),
          ];
        }

        return [
          { value: null, label: this.automaticLabel },
          {
            value: TESSERACT,
            label: this.tesseractAvailable
              ? 'Tesseract'
              : __('Tesseract (not available on this server)'),
            disabled: !this.tesseractAvailable,
          },
          // An assigned provider stays listed when it can no longer read images
          ...this.providers
            .filter(
              ({ id, can_read_images }) =>
                can_read_images || id === this.selected.ocr,
            )
            .map((provider) => ({
              ...toOption(provider),
              disabled: !provider.can_read_images,
            })),
        ];
      },
      warningFor(task) {
        const assignment = this.selected[task];

        if (assignment === TESSERACT) {
          return this.tesseractAvailable
            ? ''
            : __('Tesseract is not available on this server.');
        }

        if (task === 'ocr' && assignment === null) {
          return this.tesseractAvailable ||
            this.defaultProvider?.can_read_images
            ? ''
            : __(
                'Images cannot be read: Tesseract is not available, and the default provider cannot read images.',
              );
        }

        const provider =
          assignment === null
            ? this.defaultProvider
            : this.providers.find(({ id }) => id === assignment);

        if (!provider) {
          return '';
        }

        if (!isModelAvailable(provider)) {
          return __(
            'The model of :provider is no longer available. Edit the provider to select another one.',
            { provider: providerLabel(provider) },
          );
        }

        return task === 'ocr' && !provider.can_read_images
          ? __('The selected AI provider cannot read images.')
          : '';
      },
      async save() {
        // Only the changes: the server checks everything it gets, so an unrelated
        // assignment that became invalid would block saving
        const assignments = changedAssignments(this.selected, this.saved);
        this.saving = true;
        this.errors = {};

        try {
          await axios.patch(this.route('api.v1.ai.tasks.update'), {
            assignments,
          });
          this.saved = { ...this.saved, ...assignments };
          toastHelpers.showSuccessToast(__('AI tasks updated'));
          this.$emit('reload');
        } catch (error) {
          const errors = error.response?.data?.errors;

          if (error.response?.status === 422 && errors) {
            this.errors = Object.fromEntries(
              Object.entries(errors).map(([field, messages]) => [
                field.replace('assignments.', ''),
                messages[0],
              ]),
            );
          }

          toastHelpers.showErrorToast(
            error.response?.status === 422
              ? __('Validation failed. Please check the form for errors.')
              : __('An error occurred. Please try again later.'),
          );
        } finally {
          this.saving = false;
        }
      },
      __,
    },
  };
</script>
