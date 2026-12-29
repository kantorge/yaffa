<template>
  <div id="aiProviderSettings" class="card h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
      <div class="card-title">
        {{ __('AI providers') }}
        <info-popover
          v-if="!aiProcessingEnabled"
          icon="fa-triangle-exclamation text-warning"
          :subject="__('AI providers')"
          :content="
            __(
              'These settings can be provided, but will not take effect until AI processing is enabled.',
            )
          "
        ></info-popover>
      </div>
      <button
        v-if="!sandbox_mode"
        ref="addButton"
        type="button"
        class="btn btn-sm btn-success"
        :disabled="loading || loadFailed"
        dusk="button-add-ai-provider"
        @click="$refs.form.show()"
      >
        <i class="fa fa-plus me-1" aria-hidden="true"></i
        >{{ __('Add provider') }}
      </button>
    </div>

    <div v-if="sandbox_mode" class="card-body">
      <div class="alert alert-warning mb-0">
        {{
          __(
            'You are in sandbox mode. You cannot change the AI provider settings.',
          )
        }}
      </div>
    </div>
    <div v-else-if="loading" class="card-body text-center" role="status">
      <i class="fa fa-spinner fa-spin" aria-hidden="true"></i>
      {{ __('Loading settings…') }}
    </div>
    <div v-else-if="loadFailed" class="card-body">
      <div class="alert alert-danger mb-0" role="alert">
        <p>{{ __('Could not load the AI providers.') }}</p>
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
      {{ __('No AI provider configured yet.') }}
    </div>
    <ul v-else class="list-group list-group-flush border-bottom-0">
      <li
        v-for="provider in providers"
        :key="provider.id"
        class="list-group-item py-3"
        :data-provider-id="provider.id"
      >
        <div :id="`ai-provider-${provider.id}`" class="text-break">
          <strong>{{ providerLabel(provider) }}</strong>
          <span v-if="provider.is_default" class="badge text-bg-primary ms-2">{{
            __('Default')
          }}</span>
        </div>
        <div v-if="provider.name" class="text-body-secondary text-break">
          {{ providerDescription(provider) }}
        </div>
        <div v-if="provider.tasks.length > 0">
          {{
            __('Assigned tasks: :tasks', {
              tasks: provider.tasks.map(taskLabel).join(', '),
            })
          }}
        </div>
        <div v-if="!isModelAvailable(provider)" class="text-danger">
          <i class="fa fa-triangle-exclamation" aria-hidden="true"></i>
          {{ __('This model is no longer available. Select another one.') }}
        </div>

        <div class="d-flex flex-wrap justify-content-end gap-2 mt-2">
          <button
            v-if="!provider.is_default"
            type="button"
            class="btn btn-sm btn-outline-secondary"
            :disabled="busy"
            :aria-describedby="`ai-provider-${provider.id}`"
            dusk="button-default-ai-provider"
            @click="makeDefault(provider)"
          >
            {{ __('Set as default') }}
          </button>
          <button
            :id="`ai-provider-${provider.id}-test`"
            type="button"
            class="btn btn-sm btn-outline-primary"
            :disabled="tests[provider.id]?.running"
            :aria-describedby="`ai-provider-${provider.id}`"
            dusk="button-test-ai-provider"
            @click="testConnection(provider)"
          >
            <i
              class="fa me-1"
              :class="
                tests[provider.id]?.running ? 'fa-spinner fa-spin' : 'fa-plug'
              "
              aria-hidden="true"
            ></i
            >{{ __('Test connection') }}
          </button>
          <button
            type="button"
            class="btn btn-sm btn-outline-primary"
            :disabled="busy"
            :aria-describedby="`ai-provider-${provider.id}`"
            dusk="button-edit-ai-provider"
            @click="$refs.form.show(provider)"
          >
            <i class="fa fa-edit me-1" aria-hidden="true"></i>{{ __('Edit') }}
          </button>
          <!-- A disabled button gets no hover or focus, so its wrapper has the tooltip -->
          <span
            v-tooltip="deleteBlockedReason(provider)"
            class="d-inline-block"
            :tabindex="isDefaultInUse(provider) ? 0 : null"
          >
            <button
              type="button"
              class="btn btn-sm btn-outline-danger"
              :disabled="busy || isDefaultInUse(provider)"
              :aria-describedby="`ai-provider-${provider.id}`"
              dusk="button-delete-ai-provider"
              @click="deleteProvider(provider)"
            >
              <i class="fa fa-trash me-1" aria-hidden="true"></i
              >{{ __('Delete') }}
            </button>
          </span>
        </div>

        <div aria-live="polite">
          <div
            v-if="tests[provider.id]?.message"
            class="mt-2 text-break"
            :class="tests[provider.id].success ? 'text-success' : 'text-danger'"
          >
            <i
              class="fa"
              :class="
                tests[provider.id].success
                  ? 'fa-check-circle'
                  : 'fa-times-circle'
              "
              aria-hidden="true"
            ></i>
            {{ tests[provider.id].message }}
          </div>
        </div>
      </li>
    </ul>

    <ai-provider-form
      v-if="!sandbox_mode"
      ref="form"
      @saved="onSaved"
    ></ai-provider-form>
  </div>
</template>

<script>
  import AiProviderForm from './AiProviderForm.vue';
  import InfoPopover from '@/shared/ui/InfoPopover.vue';
  import { confirmDelete } from '@/shared/lib/confirm';
  import { __ } from '@/shared/lib/i18n';
  import * as toastHelpers from '@/shared/lib/toast';
  import {
    isModelAvailable,
    providerDescription,
    providerLabel,
    testProvider,
  } from './aiProviders';

  const setTooltip = (element, { value, oldValue }) => {
    if (value !== oldValue) {
      window.coreui.Tooltip.getInstance(element)?.dispose();

      if (value) {
        new window.coreui.Tooltip(element, { title: value });
      }
    }
  };

  export default {
    name: 'AiProviderSettings',
    components: { AiProviderForm, InfoPopover },
    directives: {
      tooltip: {
        mounted: setTooltip,
        updated: setTooltip,
        beforeUnmount: (element) =>
          window.coreui.Tooltip.getInstance(element)?.dispose(),
      },
    },
    props: {
      // As returned by GET /ai/providers and GET /ai/tasks
      providers: { type: Array, required: true },
      tasks: { type: Array, required: true },
      loading: { type: Boolean, default: false },
      loadFailed: { type: Boolean, default: false },
      aiProcessingEnabled: { type: Boolean, default: true },
    },
    // `reload` asks the page to fetch the providers and the tasks again
    emits: ['reload'],
    data: () => ({
      busy: false,
      rowDeleted: false,
      // Provider ID => { running } or { success, message }
      tests: {},
      sandbox_mode: window.YAFFA.config.sandbox_mode,
    }),
    watch: {
      providers: {
        flush: 'post',
        // Only once the row is gone: until then, the closing confirm dialog gives the focus
        // back to its delete button
        handler() {
          if (this.rowDeleted) {
            this.rowDeleted = false;
            this.$refs.addButton.focus();
          }
        },
      },
    },
    methods: {
      isDefaultInUse(provider) {
        return provider.is_default && this.providers.length > 1;
      },
      deleteBlockedReason(provider) {
        return this.isDefaultInUse(provider)
          ? __(
              'The default provider cannot be deleted while you have other providers. Set another one as default first.',
            )
          : '';
      },
      taskLabel(task) {
        return this.tasks.find((item) => item.task === task)?.label || task;
      },
      onSaved(provider) {
        // The result belongs to the previous values
        delete this.tests[provider.id];
        this.$emit('reload');
      },
      async testConnection(provider) {
        const test = { running: true };
        this.tests[provider.id] = test;
        // Compared later through the reactive object, which wraps the plain one
        const current = this.tests[provider.id];

        const result = await testProvider({
          provider: provider.provider,
          model: provider.model,
          base_url: provider.base_url,
          config_id: provider.id,
        });

        // Skipped if the provider was changed or deleted meanwhile
        if (this.tests[provider.id] === current) {
          this.tests[provider.id] = result;
        }
      },
      async makeDefault(provider) {
        this.busy = true;

        try {
          await axios.patch(
            this.route('api.v1.ai.providers.update', {
              aiProviderConfig: provider.id,
            }),
            { is_default: true },
          );
          toastHelpers.showSuccessToast(__('Default AI provider changed'));
          // The clicked button disappears
          document.getElementById(`ai-provider-${provider.id}-test`)?.focus();
          this.$emit('reload');
        } catch (error) {
          this.showError(error);
        } finally {
          this.busy = false;
        }
      },
      deleteMessage(provider) {
        const parts = [
          __('Are you sure you want to delete :name?', {
            name: providerLabel(provider),
          }),
        ];

        if (this.providers.length === 1) {
          parts.push(
            __(
              'This is your only provider. Without one, the AI cannot process documents.',
            ),
          );
        } else {
          const defaultProvider = this.providers.find(
            ({ is_default }) => is_default,
          );

          provider.tasks.forEach((task) => {
            parts.push(
              task === 'ocr'
                ? __(':task will be set to Automatic.', {
                    task: this.taskLabel(task),
                  })
                : __(':task will use the default provider, :provider.', {
                    task: this.taskLabel(task),
                    provider: providerLabel(defaultProvider),
                  }),
            );
          });
        }

        return parts.join(' ');
      },
      async deleteProvider(provider) {
        const { isConfirmed } = await confirmDelete(
          this.deleteMessage(provider),
          { confirmButtonText: __('Delete') },
        );

        if (!isConfirmed) {
          return;
        }

        this.busy = true;

        try {
          await axios.delete(
            this.route('api.v1.ai.providers.destroy', {
              aiProviderConfig: provider.id,
            }),
          );
          delete this.tests[provider.id];
          toastHelpers.showSuccessToast(
            __('AI provider configuration deleted'),
          );
          this.rowDeleted = true;
          this.$emit('reload');
        } catch (error) {
          this.showError(error);
        } finally {
          this.busy = false;
        }
      },
      showError(error) {
        toastHelpers.showErrorToast(
          error.response?.data?.error?.message ||
            __('An error occurred. Please try again later.'),
        );
      },
      isModelAvailable,
      providerDescription,
      providerLabel,
      __,
    },
  };
</script>
