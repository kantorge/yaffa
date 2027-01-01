<template>
  <div>
    <div class="row mb-3">
      <label for="investment_price_provider" class="col-form-label col-sm-3">
        {{ __('Price provider') }}
      </label>
      <div class="col-sm-9">
        <div class="input-group">
          <select
            id="investment_price_provider"
            v-model="selectedProvider"
            name="investment_price_provider"
            class="form-select"
            @change="onProviderChange"
          >
            <option value="">
              {{ __('< No price provider >') }}
            </option>
            <option
              v-for="provider in providerList"
              :key="provider.key"
              :value="provider.key"
            >
              {{ optionLabel(provider) }}
            </option>
          </select>
          <span v-if="selectedProvider" class="input-group-text">
            <info-popover
              :icon="selectedProviderStatusIconClass"
              :subject="__('Price provider')"
              :content="selectedProviderStatusTooltip"
            ></info-popover>
          </span>
        </div>
      </div>
    </div>

    <div v-if="selectedProvider" class="row mb-3">
      <div class="col-sm-3"></div>
      <div class="col-sm-9">
        <div class="border rounded p-3 bg-body-secondary">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="fw-semibold">
              {{ __('Provider settings') }}
            </div>
            <div>
              <button
                class="btn btn-sm btn-outline-primary"
                type="button"
                :disabled="testFetchInProgress"
                @click="testProviderFetch"
              >
                <i
                  :class="[
                    'fa',
                    testFetchInProgress ? 'fa-spinner fa-spin' : 'fa-plug',
                  ]"
                ></i>
                {{ __('Test fetch') }}
              </button>
            </div>
          </div>

          <p v-if="selectedSettingFields.length === 0" class="text-muted mb-0">
            {{ providerSettingsInfoMessage }}
          </p>

          <div v-else class="row g-3">
            <div
              v-for="field in selectedSettingFields"
              :key="field.key"
              class="col-12"
            >
              <field-label
                class="form-label"
                :for="fieldId(field.key)"
                :text="field.schema.label || humanizeField(field.key)"
                :help="field.schema.helpText"
              ></field-label>
              <input
                :id="fieldId(field.key)"
                v-model="selectedProviderSettings[field.key]"
                :type="fieldInputType(field.schema)"
                class="form-control"
                :required="isRequiredField(field.key)"
              />
            </div>
          </div>

          <div class="mt-3">
            <label for="provider_price_factor" class="form-label">
              {{ __('Provider quotes prices in') }}
            </label>
            <select
              id="provider_price_factor"
              v-model="priceFactor"
              name="provider_price_factor"
              class="form-select"
              aria-describedby="provider_price_factor_help"
              @change="clearTestFetchResult"
            >
              <option
                v-for="option in priceFactorOptions"
                :key="option.value"
                :value="option.value"
              >
                {{ option.label }}
              </option>
            </select>
            <div id="provider_price_factor_help" class="form-text">
              {{
                __(
                  'Downloaded prices are converted to the investment currency before they are saved. Prices that are already stored are not changed.',
                )
              }}
            </div>
          </div>

          <div
            v-if="testFetchResult.message"
            class="alert mt-3 mb-0"
            :class="'alert-' + testFetchResult.type"
            role="alert"
          >
            {{ testFetchResult.message }}
          </div>
        </div>
      </div>
    </div>

    <template
      v-for="field in selectedSettingFields"
      :key="`provider-setting-${field.key}`"
    >
      <input
        :name="`provider_settings[${field.key}]`"
        :value="selectedProviderSettings[field.key] || ''"
        type="hidden"
      />
    </template>
  </div>
</template>

<script>
  import InfoPopover from '@/shared/ui/InfoPopover.vue';
  import FieldLabel from '@/shared/ui/form/FieldLabel.vue';
  import { computed, onMounted, reactive, ref } from 'vue';
  import { __ } from '@/shared/lib/i18n';

  export default {
    name: 'InvestmentProviderForm',
    components: { InfoPopover, FieldLabel },
    props: {
      providerOptions: {
        type: Object,
        required: true,
      },
      currentInvestment: {
        type: Object,
        default: null,
      },
      oldInput: {
        type: Object,
        default: () => ({}),
      },
      symbolFieldId: {
        type: String,
        required: true,
      },
    },
    setup(props) {
      // After a failed validation the submitted values win, even if "no provider" was submitted (null)
      const initialValues =
        'investment_price_provider' in (props.oldInput ?? {})
          ? props.oldInput
          : props.currentInvestment;
      const selectedProvider = ref(
        initialValues?.investment_price_provider ?? '',
      );

      const priceFactorOptions = [
        { value: '1', label: __('Main currency unit (e.g. GBP, USD)') },
        { value: '0.01', label: __('1/100 of the currency (e.g. GBX pence)') },
        {
          value: '0.001',
          label: __('1/1000 of the currency (e.g. Kuwaiti fils)'),
        },
      ];
      // The stored factor is a decimal string like "0.010000", so compare it as a number
      const priceFactor = ref(
        priceFactorOptions.find(
          ({ value }) =>
            Number(value) === Number(initialValues?.provider_price_factor),
        )?.value ?? '1',
      );
      const providerAvailability = ref([]);
      const settingsByProvider = reactive({});
      const testFetchInProgress = ref(false);
      const testFetchResult = reactive({
        type: 'success',
        message: '',
      });

      // Identifies the latest test fetch, so a response for earlier settings is ignored
      let testFetchId = 0;
      const clearTestFetchResult = () => {
        testFetchId++;
        testFetchResult.message = '';
      };

      const initializeSettingsForProvider = (providerKey) => {
        if (!providerKey || settingsByProvider[providerKey]) {
          return;
        }

        const schema =
          props.providerOptions?.[providerKey]?.investmentSettingsSchema;
        const properties = schema?.properties || {};
        const baseSettings = {};

        Object.keys(properties).forEach((fieldKey) => {
          baseSettings[fieldKey] = '';
        });

        const oldProviderSettings = props.oldInput?.provider_settings || {};
        const currentProviderSettings =
          props.currentInvestment?.provider_settings || {};
        const mergedSettings = {
          ...baseSettings,
          ...(selectedProvider.value === providerKey
            ? currentProviderSettings
            : {}),
          ...(selectedProvider.value === providerKey
            ? oldProviderSettings
            : {}),
        };

        settingsByProvider[providerKey] = mergedSettings;
      };

      const providerAvailabilityMap = computed(() => {
        return providerAvailability.value.reduce((carry, provider) => {
          carry[provider.key] = provider;
          return carry;
        }, {});
      });

      const providerList = computed(() =>
        Object.entries(props.providerOptions || {}).map(([key, metadata]) => ({
          key,
          ...metadata,
          ...(providerAvailabilityMap.value[key] || {}),
        })),
      );

      const providerStatus = (provider) => {
        if (!provider) {
          return {
            usable: true,
            label: __('Not configured'),
            description: '',
            badgeClass: 'text-bg-secondary',
          };
        }

        if (Array.isArray(provider.reasonFlags)) {
          return {
            usable: Boolean(provider.available),
            label: provider.statusLabel || __('Not configured'),
            description: provider.statusDescription || '',
            badgeClass: badgeClassForReasonFlags(provider.reasonFlags),
          };
        }

        const requiredFields = provider.userSettingsSchema?.required || [];

        if (!requiredFields.length) {
          return {
            usable: true,
            label: __('Available'),
            description: '',
            badgeClass: 'text-bg-success',
          };
        }

        return {
          usable: false,
          label: __('Setup required'),
          description: '',
          badgeClass: 'text-bg-warning',
        };
      };

      const badgeClassForReasonFlags = (reasonFlags) => {
        if (reasonFlags.includes('disabled')) {
          return 'text-bg-secondary';
        }

        if (
          reasonFlags.includes('setup_required') ||
          reasonFlags.includes('missing_credentials')
        ) {
          return 'text-bg-warning';
        }

        return 'text-bg-success';
      };

      const selectedProviderMetadata = computed(() => {
        if (!selectedProvider.value) {
          return null;
        }

        return (
          providerList.value.find(
            (provider) => provider.key === selectedProvider.value,
          ) || null
        );
      });

      const selectedSettingFields = computed(() => {
        const properties =
          selectedProviderMetadata.value?.investmentSettingsSchema
            ?.properties || {};

        return Object.entries(properties).map(([key, schema]) => ({
          key,
          schema,
        }));
      });

      const selectedProviderSettings = computed(() => {
        if (!selectedProvider.value) {
          return {};
        }

        initializeSettingsForProvider(selectedProvider.value);

        return settingsByProvider[selectedProvider.value];
      });
      const selectedProviderState = computed(() => {
        return providerStatus(selectedProviderMetadata.value);
      });

      const selectedProviderStatusLabel = computed(
        () => selectedProviderState.value.label,
      );
      const selectedProviderDescription = computed(
        () => selectedProviderState.value.description,
      );
      const selectedProviderBadgeClass = computed(
        () => selectedProviderState.value.badgeClass,
      );
      const selectedProviderStatusIconClass = computed(() => {
        if (!selectedProvider.value) {
          return 'fa-circle-info text-info';
        }

        if (selectedProviderBadgeClass.value === 'text-bg-warning') {
          return 'fa-exclamation-triangle text-warning';
        }

        if (selectedProviderBadgeClass.value === 'text-bg-secondary') {
          return 'fa-circle-minus text-secondary';
        }

        return 'fa-circle-check text-success';
      });
      const selectedProviderStatusTooltip = computed(() => {
        const statusLabel = selectedProviderStatusLabel.value;
        const statusDescription = selectedProviderDescription.value;

        if (!statusDescription) {
          return statusLabel;
        }

        return `${statusLabel}: ${statusDescription}`;
      });

      const providerSettingsInfoMessage = computed(() => {
        if (!selectedProviderMetadata.value) {
          return '';
        }

        return __(
          'Make sure the Symbol field is set to a symbol supported by this provider.',
        );
      });

      const ensureSelectedProviderState = () => {
        initializeSettingsForProvider(selectedProvider.value);
        clearTestFetchResult();
      };

      const onProviderChange = () => {
        priceFactor.value = '1';
        ensureSelectedProviderState();
      };

      const loadProviderAvailability = () => {
        return axios
          .get(
            `${window.route('api.v1.investment-price-providers.available')}?include_unavailable=1`,
          )
          .then((response) => {
            providerAvailability.value = Array.isArray(response.data)
              ? response.data
              : [];
          })
          .catch(() => {});
      };

      const optionLabel = (provider) => {
        const status = providerStatus(provider);

        if (status.usable) {
          return provider.displayName;
        }

        return `${provider.displayName} (${status.label})`;
      };

      const fieldId = (fieldKey) => `provider-setting-${fieldKey}`;
      const fieldInputType = (schema) =>
        schema?.format === 'url' ? 'url' : 'text';
      const isRequiredField = (fieldKey) => {
        const required =
          selectedProviderMetadata.value?.investmentSettingsSchema?.required ||
          [];
        return required.includes(fieldKey);
      };
      const humanizeField = (fieldKey) =>
        fieldKey
          .replace(/_/g, ' ')
          .replace(/\b\w/g, (char) => char.toUpperCase());

      const getSymbolValue = () => {
        const symbolInput = window.document.getElementById(props.symbolFieldId);

        return symbolInput?.value?.trim() || '';
      };

      const testProviderFetch = async () => {
        if (!selectedProvider.value || testFetchInProgress.value) {
          return;
        }

        const symbol = getSymbolValue();

        if (symbol === '') {
          const message = __(
            'Please set the Symbol field before testing this provider.',
          );
          testFetchResult.type = 'danger';
          testFetchResult.message = message;
          return;
        }

        testFetchInProgress.value = true;
        clearTestFetchResult();
        const currentFetchId = testFetchId;

        try {
          const response = await axios.post(
            window.route('api.v1.investment-price-providers.test-fetch', {
              providerKey: selectedProvider.value,
            }),
            {
              symbol,
              provider_price_factor: priceFactor.value,
              provider_settings: selectedProviderSettings.value,
            },
          );

          if (currentFetchId !== testFetchId) {
            return;
          }

          let resultMessage =
            __('Test fetch successful.') +
            ' ' +
            __('Retrieved data: :price (:date)', {
              price: response.data?.price,
              date: response.data?.date,
            });

          testFetchResult.type = 'success';

          if (response.data?.price === 0) {
            resultMessage +=
              ' ' +
              __(
                'The API returned a price of 0, which may indicate an issue with the provided symbol, or data availability.',
              );
            testFetchResult.type = 'warning';
          }

          testFetchResult.message = resultMessage;
        } catch (error) {
          if (currentFetchId !== testFetchId) {
            return;
          }

          const message =
            error.response?.data?.error?.message ||
            error.response?.data?.message ||
            __('Test fetch failed.');
          testFetchResult.type = 'danger';
          testFetchResult.message = message;
        } finally {
          testFetchInProgress.value = false;
        }
      };

      onMounted(() => {
        initializeSettingsForProvider(selectedProvider.value);
        loadProviderAvailability();
      });
      return {
        fieldId,
        fieldInputType,
        humanizeField,
        isRequiredField,
        optionLabel,
        providerList,
        providerSettingsInfoMessage,
        selectedProvider,
        selectedProviderStatusIconClass,
        selectedProviderStatusTooltip,
        selectedProviderSettings,
        selectedSettingFields,
        clearTestFetchResult,
        onProviderChange,
        priceFactor,
        priceFactorOptions,
        testFetchInProgress,
        testFetchResult,
        testProviderFetch,
      };
    },
  };
</script>
