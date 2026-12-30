<template>
  <div id="apiTokenManager" class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <div class="card-title">{{ __('API tokens') }}</div>
      <div class="d-flex gap-2">
        <button
          type="button"
          class="btn btn-outline-primary btn-sm"
          dusk="button-connect-mobile-app"
          @click="openPairModal"
        >
          <i class="fa me-1 fa-mobile-screen"></i>{{ __('Connect mobile app') }}
        </button>
        <button
          type="button"
          class="btn btn-primary btn-sm"
          dusk="button-create-api-token"
          @click="openCreateModal"
        >
          <i class="fa me-1 fa-plus"></i>{{ __('Create token') }}
        </button>
      </div>
    </div>
    <div class="card-body">
      <p class="text-muted">
        {{
          __(
            'Personal access tokens let you call the YAFFA API from scripts or other applications, using the same permissions you scope them with. Treat a token like a password.',
          )
        }}
      </p>

      <div v-if="loading" class="text-muted">
        {{ __('Loading tokens…') }}
      </div>

      <div v-else-if="loadError" class="alert alert-danger mb-0" role="alert">
        {{ __('Could not load the API tokens.') }}
      </div>

      <div
        v-else-if="tokens.length === 0"
        class="alert alert-info mb-0"
        role="alert"
      >
        {{ __('You have not created any API tokens yet.') }}
      </div>

      <div v-else class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr>
              <th>{{ __('Name') }}</th>
              <th>{{ __('Abilities') }}</th>
              <th>{{ __('Created') }}</th>
              <th>{{ __('Last used') }}</th>
              <th>{{ __('Expires') }}</th>
              <th class="text-end">{{ __('Actions') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="token in tokens" :key="token.id">
              <td>{{ token.name }}</td>
              <td>
                <span
                  v-for="ability in token.abilities"
                  :key="ability"
                  class="badge text-bg-secondary me-1"
                >
                  {{ ability }}
                </span>
              </td>
              <td :title="formatDateTime(token.created_at)">
                {{ formatDate(token.created_at) }}
              </td>
              <td :title="formatDateTime(token.last_used_at)">
                {{ formatDate(token.last_used_at) }}
              </td>
              <td :title="formatDateTime(token.expires_at)">
                {{ formatDate(token.expires_at) }}
              </td>
              <td class="text-end text-nowrap">
                <!-- Wrapped so the tooltip still shows while the button is disabled -->
                <span
                  class="d-inline-block me-1"
                  :title="
                    canShowQr(token)
                      ? __('Show QR code')
                      : __(
                          'Only tokens with exactly read and write access can be paired with the app.',
                        )
                  "
                >
                  <button
                    type="button"
                    class="btn btn-outline-primary btn-sm"
                    :disabled="pairingBusy || !canShowQr(token)"
                    :aria-label="__('Show QR code')"
                    dusk="button-show-token-qr"
                    @click="showTokenQr(token)"
                  >
                    <i class="fa fa-qrcode"></i>
                  </button>
                </span>
                <button
                  type="button"
                  class="btn btn-danger btn-sm"
                  :disabled="revokingId === token.id"
                  :title="__('Revoke')"
                  :aria-label="__('Revoke')"
                  @click="revokeToken(token)"
                >
                  <i
                    :class="[
                      'fa',
                      revokingId === token.id
                        ? 'fa-spinner fa-spin'
                        : 'fa-trash',
                    ]"
                  ></i>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Create Token Modal -->
    <div
      id="apiTokenCreateModal"
      ref="createModalEl"
      class="modal fade"
      tabindex="-1"
      aria-labelledby="apiTokenCreateModalLabel"
      aria-hidden="true"
    >
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 id="apiTokenCreateModalLabel" class="modal-title">
              {{ __('Create API token') }}
            </h5>
            <button
              type="button"
              class="btn-close"
              :disabled="creating || (createdToken && !acknowledged)"
              data-coreui-dismiss="modal"
              aria-label="Close"
              @click="resetForm"
            ></button>
          </div>

          <div class="modal-body">
            <!-- Plaintext token reveal, shown once after creation -->
            <div v-if="createdToken">
              <div class="alert alert-warning">
                <i class="fa fa-exclamation-triangle me-1"></i>
                {{
                  __(
                    'Copy this token now. For your security, it will not be shown again.',
                  )
                }}
              </div>
              <div class="input-group mb-3">
                <input
                  type="text"
                  class="form-control font-monospace"
                  readonly
                  :value="createdToken"
                />
                <button
                  type="button"
                  class="btn btn-outline-secondary"
                  @click="copyToken"
                >
                  <i class="fa me-1 fa-copy"></i>{{ __('Copy') }}
                </button>
              </div>
              <div class="form-check">
                <input
                  id="apiTokenAcknowledge"
                  v-model="acknowledged"
                  class="form-check-input"
                  type="checkbox"
                />
                <label class="form-check-label" for="apiTokenAcknowledge">
                  {{ __('I have copied or saved this token.') }}
                </label>
              </div>
            </div>

            <!-- Creation form -->
            <form v-else @submit.prevent="createToken">
              <div class="mb-3">
                <label for="apiTokenName" class="form-label">
                  {{ __('Name') }}
                </label>
                <input
                  id="apiTokenName"
                  v-model="form.name"
                  type="text"
                  class="form-control"
                  :class="{ 'is-invalid': errors.name }"
                  :placeholder="__('e.g. Budgeting script')"
                  required
                />
                <div v-if="errors.name" class="invalid-feedback">
                  {{ errors.name[0] }}
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label">{{ __('Access') }}</label>
                <div class="form-text mb-2">
                  {{ __('Every token can always read your data.') }}
                </div>
                <div class="form-check">
                  <input
                    id="apiTokenAbilityWrite"
                    v-model="form.write"
                    aria-describedby="apiTokenAbilityWrite-hint"
                    class="form-check-input"
                    type="checkbox"
                  />
                  <label class="form-check-label" for="apiTokenAbilityWrite">
                    {{ __('Allow write access') }}
                  </label>
                  <div id="apiTokenAbilityWrite-hint" class="form-text mt-0">
                    {{
                      __('Lets the token create, change and delete your data.')
                    }}
                  </div>
                </div>
                <div class="form-check">
                  <input
                    id="apiTokenAbilitySettings"
                    v-model="form.settings"
                    aria-describedby="apiTokenAbilitySettings-hint"
                    class="form-check-input"
                    type="checkbox"
                  />
                  <label class="form-check-label" for="apiTokenAbilitySettings">
                    {{ __('Allow account & security settings changes') }}
                  </label>
                  <div id="apiTokenAbilitySettings-hint" class="form-text mt-0">
                    {{
                      __(
                        'Includes credentials, account security and maintenance actions.',
                      )
                    }}
                  </div>
                </div>
                <div v-if="errors.abilities" class="text-danger small mt-1">
                  {{ errors.abilities[0] }}
                </div>
              </div>

              <div class="mb-3">
                <label for="apiTokenExpiresAt" class="form-label">
                  {{ __('Expires on') }}
                </label>
                <input
                  id="apiTokenExpiresAt"
                  v-model="form.expires_at"
                  type="date"
                  max="9999-12-31"
                  class="form-control"
                  :class="{ 'is-invalid': errors.expires_at }"
                  :min="minExpiryDate"
                />
                <div v-if="errors.expires_at" class="invalid-feedback">
                  {{ errors.expires_at[0] }}
                </div>
                <div class="form-text">
                  {{ __('Leave blank to use the maximum allowed lifetime.') }}
                </div>
              </div>
            </form>
          </div>

          <div class="modal-footer">
            <button
              v-if="createdToken"
              type="button"
              class="btn btn-primary"
              :disabled="!acknowledged"
              data-coreui-dismiss="modal"
              @click="resetForm"
            >
              {{ __('Close') }}
            </button>
            <template v-else>
              <button
                type="button"
                class="btn btn-secondary"
                data-coreui-dismiss="modal"
                @click="resetForm"
              >
                {{ __('Cancel') }}
              </button>
              <button
                type="button"
                class="btn btn-primary"
                :disabled="creating"
                @click="createToken"
              >
                <i
                  :class="['fa', creating ? 'fa-spinner fa-spin' : 'fa-plus']"
                ></i>
                {{ __('Create token') }}
              </button>
            </template>
          </div>
        </div>
      </div>
    </div>

    <!-- Connect Mobile App Modal -->
    <div
      id="apiTokenPairModal"
      ref="pairModalEl"
      class="modal fade"
      tabindex="-1"
      aria-labelledby="apiTokenPairModalLabel"
      aria-hidden="true"
    >
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 id="apiTokenPairModalLabel" class="modal-title">
              {{ __('Connect mobile app') }}
            </h5>
            <button
              type="button"
              class="btn-close"
              data-coreui-dismiss="modal"
              aria-label="Close"
              @click="resetPairing"
            ></button>
          </div>

          <div class="modal-body">
            <div v-if="pairing">
              <div
                v-for="warning in pairing.warnings"
                :key="warning"
                class="alert alert-warning"
                role="alert"
              >
                {{ pairingWarningText(warning) }}
              </div>
              <p>
                {{
                  __(
                    'Scan this code with the YAFFA app. It is shown only once and lets the app read and change your financial data (not your account and security settings).',
                  )
                }}
              </p>
              <!-- SVG is generated by our own server from the pairing link -->
              <!-- eslint-disable-next-line vue/no-v-html -->
              <div
                class="text-center mb-3 pairing-qr"
                dusk="pairing-qr"
                v-html="pairing.qr_svg"
              ></div>
            </div>

            <form v-else @submit.prevent="createPairing">
              <div class="mb-3">
                <label for="apiTokenPairName" class="form-label">
                  {{ __('Device name') }}
                </label>
                <input
                  id="apiTokenPairName"
                  v-model="pairName"
                  type="text"
                  class="form-control"
                  :class="{ 'is-invalid': pairErrors.name }"
                  :placeholder="__('e.g. Pixel 8 - YAFFA app')"
                  required
                />
                <div v-if="pairErrors.name" class="invalid-feedback">
                  {{ pairErrors.name[0] }}
                </div>
              </div>
            </form>
          </div>

          <div class="modal-footer">
            <button
              type="button"
              class="btn btn-secondary"
              data-coreui-dismiss="modal"
              @click="resetPairing"
            >
              {{ pairing ? __('Close') : __('Cancel') }}
            </button>
            <button
              v-if="!pairing"
              type="button"
              class="btn btn-primary"
              :disabled="pairingBusy"
              @click="createPairing"
            >
              <i
                :class="[
                  'fa',
                  pairingBusy ? 'fa-spinner fa-spin' : 'fa-qrcode',
                ]"
              ></i>
              {{ __('Generate QR code') }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
  import { __, toFormattedDateTime } from '@/shared/lib/i18n';
  import { toIsoDateString } from '@/shared/lib/helpers';
  import * as toastHelpers from '@/shared/lib/toast';
  import Swal from 'sweetalert2';

  export default {
    name: 'ApiTokenManager',
    data: () => ({
      tokens: [],
      loading: false,
      loadError: false,
      revokingId: null,
      creating: false,
      createdToken: null,
      acknowledged: false,
      createModal: null,
      pairModal: null,
      pairing: null,
      pairName: '',
      pairErrors: {},
      pairingBusy: false,
      form: {
        name: '',
        write: false,
        settings: false,
        expires_at: '',
      },
      errors: {},
    }),
    computed: {
      minExpiryDate() {
        // The server reads the date as midnight in the app timezone and requires it to be
        // in the future, so "tomorrow" must be computed there, not in the browser's timezone
        const todayInAppTz = new Intl.DateTimeFormat('en-CA', {
          timeZone: window.YAFFA.config.timezone,
        }).format(new Date());
        const tomorrow = new Date(`${todayInAppTz}T00:00:00`);
        tomorrow.setDate(tomorrow.getDate() + 1);
        return toIsoDateString(tomorrow);
      },
    },
    mounted() {
      this.loadTokens();

      this.$nextTick(() => {
        const el = this.$refs.createModalEl;
        if (el) {
          this.createModal = new window.coreui.Modal(el);
        }

        const pairEl = this.$refs.pairModalEl;
        if (pairEl) {
          this.pairModal = new window.coreui.Modal(pairEl);
          // Drop the token from memory when the modal is closed by any route (backdrop, Escape)
          pairEl.addEventListener('hidden.coreui.modal', this.resetPairing);
        }
      });
    },
    methods: {
      async loadTokens() {
        this.loading = true;
        this.loadError = false;

        try {
          const response = await axios.get(
            this.route('api.v1.users.me.tokens.index'),
          );
          this.tokens = response.data?.data || [];
        } catch (error) {
          console.error(error);
          this.loadError = true;
          toastHelpers.showErrorToast(__('Could not load the API tokens.'));
        } finally {
          this.loading = false;
        }
      },
      // Both in the app timezone, so an expiry shows the same calendar day the user picked
      formatDate(value) {
        return toFormattedDateTime(
          value,
          window.YAFFA.userSettings.locale,
          __('Never'),
          {
            year: 'numeric',
            month: 'numeric',
            day: 'numeric',
            timeZone: window.YAFFA.config.timezone,
          },
        );
      },
      formatDateTime(value) {
        return value
          ? toFormattedDateTime(value, window.YAFFA.userSettings.locale, '', {
              dateStyle: 'short',
              timeStyle: 'medium',
              timeZone: window.YAFFA.config.timezone,
            })
          : null;
      },
      openCreateModal() {
        this.resetForm();

        if (this.createModal) {
          this.createModal.show();
        }
      },
      resetForm() {
        this.form = {
          name: '',
          write: false,
          settings: false,
          expires_at: '',
        };
        this.errors = {};
        this.createdToken = null;
        this.acknowledged = false;
        this.creating = false;
        this.setModalDismissible(true);
      },
      // While the plaintext token is revealed, the modal must not be dismissable via
      // backdrop click or Escape - only the acknowledgement-gated buttons may close it,
      // since the token can never be re-fetched after this.
      setModalDismissible(dismissible) {
        if (!this.createModal) {
          return;
        }
        this.createModal._config.backdrop = dismissible ? true : 'static';
        this.createModal._config.keyboard = dismissible;
      },
      async createToken() {
        if (this.creating) {
          return;
        }

        this.creating = true;
        this.errors = {};

        const abilities = ['read'];
        if (this.form.write) {
          abilities.push('write');
        }
        if (this.form.settings) {
          abilities.push('settings');
        }

        try {
          const response = await axios.post(
            this.route('api.v1.users.me.tokens.store'),
            {
              name: this.form.name,
              abilities,
              expires_at: this.form.expires_at || null,
            },
          );

          this.createdToken = response.data.token;
          this.setModalDismissible(false);
          await this.loadTokens();
        } catch (error) {
          if (error.response?.status === 422) {
            this.errors = error.response.data.errors || {};
          } else {
            console.error(error);
            toastHelpers.showErrorToast(__('Could not create the API token.'));
          }
        } finally {
          this.creating = false;
        }
      },
      openPairModal() {
        this.resetPairing();
        this.pairModal?.show();
      },
      resetPairing() {
        this.pairing = null;
        this.pairName = '';
        this.pairErrors = {};
        this.pairingBusy = false;
      },
      pairingWarningText(warning) {
        return warning === 'localhost'
          ? __(
              'The instance URL points to localhost, which a phone cannot reach. Set APP_URL to the address your phone can use.',
            )
          : __(
              'The instance URL is not HTTPS. The connection will not be encrypted; HTTPS is strongly recommended.',
            );
      },
      async createPairing() {
        if (this.pairingBusy) {
          return;
        }

        this.pairingBusy = true;
        this.pairErrors = {};

        try {
          const response = await axios.post(
            this.route('api.v1.users.me.tokens.pairing'),
            { name: this.pairName },
          );
          this.pairing = response.data;
          await this.loadTokens();
        } catch (error) {
          const data = error.response?.data;
          if (
            error.response?.status === 422 &&
            Object.keys(data?.errors || {}).length > 0
          ) {
            this.pairErrors = data.errors;
          } else {
            console.error(error);
            toastHelpers.showErrorToast(
              data?.message || __('Could not create the pairing code.'),
            );
          }
        } finally {
          this.pairingBusy = false;
        }
      },
      canShowQr(token) {
        return (
          token.abilities.length === 2 &&
          ['read', 'write'].every((a) => token.abilities.includes(a))
        );
      },
      async showTokenQr(token) {
        const result = await Swal.fire({
          animation: false,
          text: __(
            'A token cannot be displayed again, so showing its QR code replaces it with a new secret. The current secret stops working immediately, and any app or script using this token must be paired again with the new code.',
          ),
          icon: 'warning',
          showCancelButton: true,
          cancelButtonText: __('Cancel'),
          confirmButtonText: __('Show QR code'),
          buttonsStyling: false,
          customClass: {
            confirmButton: 'btn btn-danger',
            cancelButton: 'btn btn-secondary ms-3',
          },
        });

        if (!result.isConfirmed || this.pairingBusy) {
          return;
        }

        this.pairingBusy = true;

        try {
          const response = await axios.post(
            this.route('api.v1.users.me.tokens.pairing.rotate', {
              id: token.id,
            }),
          );
          this.pairing = response.data;
          this.pairModal?.show();
        } catch (error) {
          console.error(error);
          toastHelpers.showErrorToast(
            error.response?.data?.message ||
              __('Could not create the pairing code.'),
          );
        } finally {
          this.pairingBusy = false;
        }
      },
      async copyToken() {
        if (!this.createdToken) {
          return;
        }

        try {
          await navigator.clipboard.writeText(this.createdToken);
          toastHelpers.showSuccessToast(__('Token copied to clipboard.'));
        } catch (error) {
          console.error(error);
          toastHelpers.showErrorToast(
            __(
              'Could not copy the token automatically. Please copy it manually.',
            ),
          );
        }
      },
      async revokeToken(token) {
        const result = await Swal.fire({
          animation: false,
          text: __(
            'Are you sure you want to revoke this token? Anything using it will immediately lose access.',
          ),
          icon: 'warning',
          showCancelButton: true,
          cancelButtonText: __('Cancel'),
          confirmButtonText: __('Confirm'),
          buttonsStyling: false,
          customClass: {
            confirmButton: 'btn btn-danger',
            cancelButton: 'btn btn-secondary ms-3',
          },
        });

        if (!result.isConfirmed) {
          return;
        }

        this.revokingId = token.id;

        try {
          await axios.delete(
            this.route('api.v1.users.me.tokens.destroy', {
              id: token.id,
            }),
          );
          toastHelpers.showSuccessToast(__('Token revoked.'));
          await this.loadTokens();
        } catch (error) {
          console.error(error);
          toastHelpers.showErrorToast(__('Could not revoke the token.'));
        } finally {
          this.revokingId = null;
        }
      },
      __,
    },
  };
</script>
