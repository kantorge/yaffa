<template>
  <div>
    <div
      v-if="editing"
      ref="toolbar"
      class="dashboard-toolbar card card-body flex-row flex-wrap align-items-center gap-2 p-2 mb-4"
      role="toolbar"
      tabindex="-1"
      :aria-label="__('dashboard.customize.title')"
    >
      <span v-if="wide" class="dashboard-toolbar-help small text-muted">
        {{ __('dashboard.customize.help') }}
      </span>
      <span v-else class="w-100 small text-muted">
        {{ __('dashboard.customize.helpNarrow') }}
      </span>
      <button
        ref="add"
        type="button"
        class="btn btn-sm btn-outline-primary position-relative"
        data-testid="dashboard-add-widget"
        :disabled="saving"
        @click="openGallery"
      >
        <i class="fa fa-plus"></i>
        {{ __('dashboard.customize.addWidget') }}
        <span v-if="newTypes.length" class="dashboard-new-dot"></span>
      </button>
      <button
        type="button"
        class="btn btn-sm btn-outline-secondary"
        data-testid="dashboard-reset"
        :disabled="saving"
        @click="reset"
      >
        {{ __('dashboard.customize.reset') }}
      </button>
      <button
        type="button"
        class="btn btn-sm btn-outline-secondary"
        data-testid="dashboard-cancel"
        :disabled="saving"
        @click="cancel"
      >
        {{ __('Cancel') }}
      </button>
      <button
        type="button"
        class="btn btn-sm btn-primary"
        data-testid="dashboard-save"
        :disabled="saving"
        @click="save"
      >
        {{ __('Save') }}
      </button>
    </div>
    <div v-else class="text-end mb-3">
      <button
        ref="customize"
        type="button"
        class="btn btn-sm btn-outline-secondary position-relative"
        data-testid="dashboard-customize"
        @click="startEditing"
      >
        <i class="fa fa-table-columns"></i>
        {{ __('dashboard.customize.button') }}
        <span v-if="newTypes.length" class="dashboard-new-dot">
          <span class="visually-hidden">
            {{ __('dashboard.customize.newAvailable') }}
          </span>
        </span>
      </button>
    </div>

    <p
      v-if="!shown.length"
      class="text-center text-muted py-5"
      data-testid="dashboard-empty"
    >
      {{
        editing
          ? __('dashboard.customize.emptyEditing')
          : __('dashboard.customize.empty')
      }}
    </p>

    <!-- The key rebuilds the widgets when edit mode starts or ends. Inert while saving, as changes made
    after the layout was sent would be lost. -->
    <component
      :is="wide ? 'DashboardGrid' : 'DashboardStack'"
      :key="editing"
      :layout="shown"
      :editing="editing"
      :inert="saving"
      @update:layout="updateDraft"
      @remove="remove"
      @close="closed.push($event)"
    ></component>

    <widget-gallery
      ref="gallery"
      :added-types="draft.map(({ type }) => type)"
      @add="add"
      @closed="onGalleryClosed"
    ></widget-gallery>
  </div>
</template>

<script>
  import { confirmAction } from '@/shared/lib/confirm';
  import { __ } from '@/shared/lib/i18n';
  import { showErrorToast } from '@/shared/lib/toast';
  import {
    isSameArrangement,
    isSameLayout,
    keepUnknown,
    newWidgetTypes,
    normalizeLayout,
  } from '../layout';
  import { DEFAULT_LAYOUT, WIDGETS } from '../widgets';
  import DashboardGrid from './DashboardGrid.vue';
  import DashboardStack from './DashboardStack.vue';
  import WidgetGallery from './WidgetGallery.vue';

  // Set by DashboardController
  const settings = window.dashboard;

  export default {
    name: 'Dashboard',

    components: {
      DashboardGrid,
      DashboardStack,
      WidgetGallery,
    },

    provide() {
      return {
        onOnboardingDismissed: () => {
          this.onboardingDismissed = true;
        },
      };
    },

    data() {
      return {
        // As stored: null follows the default layout
        stored: settings.layout,
        onboardingDismissed: settings.onboardingDismissed,
        seenWidgets: settings.seenWidgets,
        // Hidden until reload
        closed: [],
        editing: false,
        saving: false,
        // The layout being edited, shared by the grid and the stack
        draft: [],
        original: [],
        // The stored layout that the draft is based on: empty after a reset
        base: [],
        // Whether the user has added the onboarding card in this edit. That it is in the draft is not
        // enough, as it may have been dismissed in another tab meanwhile.
        restoreOnboarding: false,
        wide: true,
      };
    },

    computed: {
      // What this user gets by default, i.e. without a dismissed onboarding card
      defaultLayout() {
        return normalizeLayout(
          DEFAULT_LAYOUT,
          WIDGETS,
          this.onboardingDismissed,
        );
      },

      savedLayout() {
        return this.stored
          ? normalizeLayout(this.stored, WIDGETS, this.onboardingDismissed)
          : this.defaultLayout;
      },

      shown() {
        if (this.editing) {
          return this.draft;
        }

        return this.savedLayout.filter(
          ({ type }) => !this.closed.includes(type),
        );
      },

      // What would be saved
      edited() {
        return keepUnknown(this.draft, this.base, WIDGETS);
      },

      // Includes the unknown widgets: a reset may drop nothing else
      dirty() {
        return (
          this.editing &&
          !isSameLayout(
            this.edited,
            keepUnknown(this.original, this.stored ?? [], WIDGETS),
          )
        );
      },

      newTypes() {
        return newWidgetTypes(WIDGETS, this.seenWidgets);
      },
    },

    created() {
      this.mediaQuery = window.matchMedia('(min-width: 768px)');
      this.onMediaChange();
      this.mediaQuery.addEventListener('change', this.onMediaChange);
      window.addEventListener('beforeunload', this.onBeforeUnload);
    },

    beforeUnmount() {
      this.mediaQuery.removeEventListener('change', this.onMediaChange);
      window.removeEventListener('beforeunload', this.onBeforeUnload);
    },

    methods: {
      onMediaChange() {
        this.wide = this.mediaQuery.matches;
      },

      onBeforeUnload(event) {
        if (this.dirty) {
          event.preventDefault();
        }
      },

      startEditing() {
        this.original = this.savedLayout;
        this.draft = this.savedLayout;
        this.base = this.stored ?? [];
        this.restoreOnboarding = false;
        this.setEditing(true);
      },

      async setEditing(editing) {
        this.editing = editing;

        // The button that had the focus is gone
        await this.$nextTick();
        this.$refs[editing ? 'toolbar' : 'customize'].focus({
          preventScroll: true,
        });
      },

      updateDraft(layout) {
        // The grid cannot tell the order of widgets that share no column, but the stack shows it. Keep
        // the known order if nothing has changed on the grid, e.g. if a widget was put back.
        this.draft =
          (this.wide &&
            [this.draft, this.original].find((known) =>
              isSameArrangement(known, layout),
            )) ||
          layout;
      },

      add(type) {
        this.closed = this.closed.filter((closedType) => closedType !== type);
        this.draft = [...this.draft, { type, x: 0, w: WIDGETS[type].defaultW }];
        if (type === 'onboarding') {
          this.restoreOnboarding = true;
        }
      },

      remove(type) {
        this.draft = this.draft.filter((item) => item.type !== type);
        if (type === 'onboarding') {
          this.restoreOnboarding = false;
        }
      },

      openGallery() {
        const newTypes = this.newTypes;
        this.$refs.gallery.show(newTypes);

        this.seenWidgets = [...this.seenWidgets, ...newTypes];
        newTypes.forEach((type) => {
          axios
            .put(
              this.route('api.v1.users.me.preferences.set', {
                key: `dashboardWidgetSeen-${type}`,
              }),
            )
            // Only a mark: it is shown again next time
            .catch(() => {});
        });
      },

      onGalleryClosed(lastAdded) {
        const widget =
          lastAdded && this.$el.querySelector(`[data-widget="${lastAdded}"]`);
        if (!widget) {
          this.$refs.add?.focus({ preventScroll: true });
          return;
        }

        widget.scrollIntoView({ block: 'center' });
        widget
          .querySelector('[data-widget-move], button')
          ?.focus({ preventScroll: true });
      },

      async confirmDiscard() {
        if (!this.dirty) {
          return true;
        }

        const { isConfirmed } = await confirmAction(
          __('Are you sure you want to discard any changes?'),
          { icon: 'warning', confirmButtonText: __('Discard changes') },
        );

        return isConfirmed;
      },

      async cancel() {
        if (await this.confirmDiscard()) {
          this.setEditing(false);
        }
      },

      async reset() {
        if (await this.confirmDiscard()) {
          this.draft = this.defaultLayout;
          this.base = [];
          this.restoreOnboarding = false;
        }
      },

      async save() {
        // A layout equal to the default is not stored, so the user keeps following the default
        const layout = isSameLayout(this.edited, this.defaultLayout)
          ? null
          : this.edited;

        this.saving = true;
        try {
          await axios.put(this.route('api.v1.users.me.dashboard-layout'), {
            layout,
            restore_onboarding: this.restoreOnboarding,
          });
        } catch {
          showErrorToast(__('dashboard.customize.saveError'));
          return;
        } finally {
          this.saving = false;
        }

        if (this.restoreOnboarding) {
          this.onboardingDismissed = false;
        }
        this.stored = layout;
        this.setEditing(false);
      },

      __,
    },
  };
</script>

<style scoped>
  .dashboard-toolbar {
    position: sticky;
    /* Below the sticky page header */
    top: 4.5rem;
    z-index: 1010;
  }

  .dashboard-toolbar-help {
    flex: 1 1 0;
  }

  .dashboard-new-dot {
    position: absolute;
    top: -0.25rem;
    right: -0.25rem;
    width: 0.625rem;
    height: 0.625rem;
    border-radius: 50%;
    background-color: var(--cui-info);
  }
</style>
