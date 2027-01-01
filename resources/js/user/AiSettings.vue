<template>
  <div class="card border-info border-top-3 mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
      <div class="card-title">
        {{ __('AI processing environment') }}
      </div>
      <info-popover
        :subject="__('AI processing environment')"
        :content="
          __(
            'These settings are provided by the system administrator, and displayed for informational purposes only.',
          )
        "
      ></info-popover>
    </div>
    <div class="card-body">
      <div class="row g-3">
        <div class="col-12 col-lg-6">
          <h4 class="mb-2">{{ __('Store incoming emails') }}</h4>
          <div class="mb-1">
            <strong>{{ __('Enabled') }}: </strong>
            <span
              :class="incomingEmail.enabled ? 'text-success' : 'text-danger'"
            >
              {{ incomingEmail.enabled ? __('Yes') : __('No') }}
            </span>
          </div>
          <div class="mb-1">
            <strong>{{ __('Configured') }}: </strong>
            <span
              :class="incomingEmail.configured ? 'text-success' : 'text-danger'"
            >
              {{ incomingEmail.configured ? __('Yes') : __('No') }}
            </span>
          </div>
          <div>
            <strong>{{ __('Recipient') }}: </strong>
            <span class="font-monospace">{{ incomingEmailRecipient }}</span>
          </div>
        </div>

        <div class="col-12 col-lg-6">
          <h4 class="mb-2">{{ __('Local OCR (Tesseract)') }}</h4>
          <div class="mb-1">
            <strong>{{ __('Enabled') }}: </strong>
            <span
              :class="ocr.tesseract_enabled ? 'text-success' : 'text-danger'"
            >
              {{ ocr.tesseract_enabled ? __('Yes') : __('No') }}
            </span>
          </div>
          <div class="mb-1">
            <strong>{{ __('Mode') }}: </strong>
            <span>{{ ocrModeLabel }}</span>
          </div>
          <div>
            <strong>{{ __('Available') }}: </strong>
            <span
              :class="ocr.tesseract_available ? 'text-success' : 'text-danger'"
            >
              {{ ocr.tesseract_available ? __('Yes') : __('No') }}
            </span>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="row">
    <div class="col-xl-6 mb-3">
      <ai-provider-settings
        :providers="providers"
        :tasks="tasks"
        :loading="loading"
        :load-failed="loadFailed"
        :ai-processing-enabled="aiProcessingEnabled"
        @reload="loadProvidersAndTasks"
      ></ai-provider-settings>
    </div>
    <div class="col-xl-6 mb-3">
      <ai-task-settings
        :providers="providers"
        :tasks="tasks"
        :loading="loading"
        :load-failed="loadFailed"
        :tesseract-available="ocr.tesseract_available"
        :ai-processing-enabled="aiProcessingEnabled"
        @reload="loadProvidersAndTasks"
      ></ai-task-settings>
    </div>
  </div>
  <div class="row">
    <div class="col-12 mb-3">
      <google-drive-settings
        :ai-processing-enabled="aiProcessingEnabled"
      ></google-drive-settings>
    </div>
  </div>
  <div class="row">
    <div class="col-12 mb-3">
      <ai-behavior-settings
        :tesseract-available="ocr.tesseract_available"
        @ai-processing-changed="onAiProcessingChanged"
      ></ai-behavior-settings>
    </div>
  </div>
</template>

<script>
  import AiProviderSettings from './AiProviderSettings.vue';
  import AiTaskSettings from './AiTaskSettings.vue';
  import GoogleDriveSettings from './GoogleDriveSettings.vue';
  import AiBehaviorSettings from './AiBehaviorSettings.vue';
  import InfoPopover from '@/shared/ui/InfoPopover.vue';

  export default {
    name: 'AiSettings',
    components: {
      InfoPopover,
      'ai-provider-settings': AiProviderSettings,
      'ai-task-settings': AiTaskSettings,
      'google-drive-settings': GoogleDriveSettings,
      'ai-behavior-settings': AiBehaviorSettings,
    },
    data: () => ({
      aiProcessingEnabled: true,
      // Shared by the provider and the task card, as each shows data of the other
      providers: [],
      tasks: [],
      loading: true,
      loadFailed: false,
      loadRun: 0,
      incomingEmail: window.aiSettingsPageMeta?.incoming_email || {
        enabled: false,
        configured: false,
        recipient: null,
      },
      ocr: window.aiSettingsPageMeta?.ocr || {
        tesseract_enabled: false,
        tesseract_available: false,
        tesseract_mode: 'binary',
      },
    }),
    computed: {
      incomingEmailRecipient() {
        return this.incomingEmail.recipient || __('Not configured');
      },
      ocrModeLabel() {
        return this.ocr.tesseract_mode === 'http'
          ? __('HTTP service')
          : __('Local binary');
      },
    },
    mounted() {
      this.loadAiSettingsState();

      if (!window.YAFFA.config.sandbox_mode) {
        this.loadProvidersAndTasks();
      }
    },
    methods: {
      async loadProvidersAndTasks() {
        const run = ++this.loadRun;
        // Only when retrying: after a change, the cards stay visible and keep the focus
        if (this.loadFailed) {
          this.loading = true;
        }

        try {
          const [providers, tasks] = await Promise.all([
            axios.get(this.route('api.v1.ai.providers.index')),
            axios.get(this.route('api.v1.ai.tasks.index')),
          ]);

          // A later change has already started a newer load
          if (run === this.loadRun) {
            this.providers = providers.data;
            this.tasks = tasks.data;
            this.loadFailed = false;
          }
        } catch (error) {
          console.error('Failed to load AI providers and tasks:', error);

          if (run === this.loadRun) {
            this.loadFailed = true;
          }
        } finally {
          if (run === this.loadRun) {
            this.loading = false;
          }
        }
      },
      loadAiSettingsState() {
        axios
          .get(this.route('api.v1.ai.settings.show'))
          .then((response) => {
            this.aiProcessingEnabled = Boolean(response.data?.ai_enabled);
          })
          .catch(() => {
            this.aiProcessingEnabled = false;
          });
      },
      onAiProcessingChanged(aiProcessingEnabled) {
        this.aiProcessingEnabled = Boolean(aiProcessingEnabled);
      },
      __,
    },
  };
</script>
