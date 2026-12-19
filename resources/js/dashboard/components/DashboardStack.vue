<template>
  <!-- Compact rows, as dragging full-height cards on a phone is impractical -->
  <ol v-if="editing" class="list-group mb-4">
    <li
      v-for="({ type }, index) in layout"
      :key="type"
      class="list-group-item d-flex align-items-center"
      :data-widget="type"
    >
      <i class="fa fa-fw flex-shrink-0 me-2" :class="WIDGETS[type].icon"></i>
      <div class="me-auto">
        <div>{{ WIDGETS[type].title() }}</div>
        <small class="text-muted">{{ heightLabel(WIDGETS[type]) }}</small>
      </div>
      <button
        v-for="{ offset, icon, label } in moves"
        :key="offset"
        type="button"
        class="btn btn-sm btn-ghost-secondary flex-shrink-0"
        :data-move="offset"
        :disabled="!layout[index + offset]"
        :aria-label="`${label}: ${WIDGETS[type].title()}`"
        :title="label"
        @click="$emit('update:layout', moveInList(layout, type, offset))"
      >
        <i class="fa fa-fw" :class="icon"></i>
      </button>
      <button
        type="button"
        class="btn-close ms-2 flex-shrink-0"
        :aria-label="`${__('widget.card.remove')}: ${WIDGETS[type].title()}`"
        :title="__('widget.card.remove')"
        @click="$emit('remove', type)"
      ></button>
    </li>
  </ol>
  <div v-else>
    <component
      :is="WIDGETS[type].component"
      v-for="{ type } in layout"
      :key="type"
      class="mb-4"
      v-bind="WIDGETS[type].props?.()"
      :usual-height="WIDGETS[type].usualHeight"
      :data-widget="type"
      @close="$emit('close', type)"
      @dismissed="$emit('dismissed', type)"
    ></component>
  </div>
</template>

<script>
  import { __ } from '@/shared/lib/i18n';
  import { moveInList } from '../layout';
  import { heightLabel, WIDGETS } from '../widgets';

  /**
   * The dashboard on phones: one stack in layout order. Columns and widths are kept, but not shown.
   */
  export default {
    name: 'DashboardStack',

    props: {
      layout: {
        type: Array,
        required: true,
      },
      editing: {
        type: Boolean,
        default: false,
      },
    },

    emits: ['update:layout', 'close', 'remove', 'dismissed'],

    created() {
      this.WIDGETS = WIDGETS;
      this.moves = [
        {
          offset: -1,
          icon: 'fa-arrow-up',
          label: __('dashboard.customize.moveUp'),
        },
        {
          offset: 1,
          icon: 'fa-arrow-down',
          label: __('dashboard.customize.moveDown'),
        },
      ];
    },

    methods: {
      heightLabel,
      moveInList,
      __,
    },
  };
</script>
