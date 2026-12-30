<template>
  <div
    id="widgetGallery"
    ref="modal"
    class="modal fade"
    tabindex="-1"
    aria-labelledby="widgetGalleryLabel"
    aria-hidden="true"
  >
    <div class="modal-dialog modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h5 id="widgetGalleryLabel" class="modal-title">
            {{ __('dashboard.customize.addWidget') }}
          </h5>
          <button
            type="button"
            class="btn-close"
            data-coreui-dismiss="modal"
            :aria-label="__('Close')"
          ></button>
        </div>
        <div class="modal-body p-0">
          <ul class="list-group list-group-flush">
            <li
              v-for="(widget, type) in offeredWidgets"
              :key="type"
              class="list-group-item d-flex align-items-center"
              :data-gallery-widget="type"
            >
              <i
                class="fa fa-fw fa-lg flex-shrink-0 me-3"
                :class="widget.icon"
              ></i>
              <div class="me-auto pe-2">
                <div class="fw-semibold">
                  {{ widget.title() }}
                  <span v-if="badges.includes(type)" class="badge bg-info ms-1">
                    {{ __('dashboard.customize.new') }}
                  </span>
                </div>
                <div class="small">{{ widget.description() }}</div>
                <small class="text-muted">{{ heightLabel(widget) }}</small>
              </div>
              <span
                v-if="addedTypes.includes(type)"
                class="text-success text-nowrap"
              >
                <i class="fa fa-check"></i>
                {{ __('dashboard.customize.added') }}
              </span>
              <button
                v-else
                type="button"
                class="btn btn-sm btn-primary text-nowrap"
                :aria-label="`${__('Add')}: ${widget.title()}`"
                @click="add(type)"
              >
                {{ __('Add') }}
              </button>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
  import { __ } from '@/shared/lib/i18n';
  import { isAvailable } from '../layout';
  import { heightLabel, WIDGETS } from '../widgets';

  export default {
    name: 'WidgetGallery',

    props: {
      // Types that are on the dashboard
      addedTypes: {
        type: Array,
        required: true,
      },
    },

    // `closed` carries the type added last, or null
    emits: ['add', 'closed'],

    data() {
      return {
        // Types marked as new while the gallery is open
        badges: [],
        lastAdded: null,
      };
    },

    computed: {
      offeredWidgets() {
        return Object.fromEntries(
          Object.entries(WIDGETS).filter(
            ([type, widget]) =>
              isAvailable(widget) || this.addedTypes.includes(type),
          ),
        );
      },
    },

    mounted() {
      this.modal = new window.coreui.Modal(this.$refs.modal);
      this.$refs.modal.addEventListener('hidden.coreui.modal', () =>
        this.$emit('closed', this.lastAdded),
      );
    },

    beforeUnmount() {
      this.modal.dispose();
    },

    methods: {
      /**
       * @param {string[]} newTypes
       */
      show(newTypes) {
        this.badges = newTypes;
        this.lastAdded = null;
        this.modal.show();
      },

      add(type) {
        this.lastAdded = type;
        this.$emit('add', type);
        // The button that had the focus is gone
        this.$refs.modal.focus();
      },

      heightLabel,
      __,
    },
  };
</script>
