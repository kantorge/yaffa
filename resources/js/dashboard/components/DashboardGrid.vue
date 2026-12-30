<template>
  <div>
    <div
      ref="grid"
      class="grid-stack dashboard-grid"
      :class="{ 'dashboard-grid-editing': editing }"
      @keydown="onKeydown"
    >
      <div
        v-for="type in rendered"
        :key="type"
        class="grid-stack-item"
        :data-widget="type"
      >
        <div class="grid-stack-item-content">
          <component
            :is="WIDGETS[type].component"
            v-bind="WIDGETS[type].props?.()"
            :editing="editing"
            :usual-height="WIDGETS[type].usualHeight"
            @close="$emit('close', type)"
            @remove="$emit('remove', type)"
          ></component>
        </div>
      </div>
    </div>
    <div class="visually-hidden" role="status">{{ status }}</div>
  </div>
</template>

<script>
  import { GridStack } from 'gridstack';
  import 'gridstack/dist/gridstack.css';
  import { __ } from '@/shared/lib/i18n';
  import { applyKey, serializeNodes } from '../layout';
  import { WIDGETS } from '../widgets';

  // Rows (of 2 px) between the starting positions of two widgets. More than the height of any widget,
  // so they never collide before gridstack packs them upwards in list order.
  const ROWS_APART = 5000;

  /**
   * The dashboard on wider screens. Vue owns the DOM, and gridstack only positions it.
   *
   * The layout flows down: changes made by the user are emitted, and the new list that comes back is
   * applied to the grid. `editing` is read only once, so the parent has to rebuild the component to
   * change it.
   */
  export default {
    name: 'DashboardGrid',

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

    emits: ['update:layout', 'close', 'remove'],

    data() {
      return {
        // Not reordered with the layout: gridstack itself keeps the DOM in visual order
        rendered: this.layout.map(({ type }) => type),
        status: '',
      };
    },

    watch: {
      async layout(layout) {
        const types = layout.map(({ type }) => type);
        const isKept = (type) => types.includes(type);

        // Before Vue removes the elements
        this.rendered
          .filter((type) => !isKept(type))
          .forEach((type) => this.grid.removeWidget(this.itemOf(type), false));
        this.rendered = [
          ...this.rendered.filter(isKept),
          ...types.filter((type) => !this.rendered.includes(type)),
        ];

        await this.$nextTick();
        this.place();
      },
    },

    created() {
      this.WIDGETS = WIDGETS;
    },

    mounted() {
      // Not in data(): gridstack breaks if Vue makes it reactive
      this.grid = GridStack.init(
        {
          column: 12,
          // Small steps, so the widgets below follow a changing content smoothly
          cellHeight: 2,
          margin: 12,
          sizeToContent: true,
          staticGrid: !this.editing,
          animate: this.editing,
          auto: false,
          handle: '.card-header',
          alwaysShowResizeHandle: true,
          resizable: { handles: 'e,w' },
        },
        this.$refs.grid,
      );
      this.grid.on('dragstop resizestop', () => {
        // gridstack settles the positions right after the event
        this.$nextTick(() =>
          this.$emit(
            'update:layout',
            serializeNodes(
              this.grid.getGridItems().map((item) => item.gridstackNode),
            ),
          ),
        );
      });

      // gridstack does not notice when the content of a widget changes later
      this.observer = new ResizeObserver((entries) => {
        // In the next frame, as resizing the grid here can trigger the observer again
        requestAnimationFrame(() => {
          entries
            .map(({ target }) => target.closest('.grid-stack-item'))
            // While its width is dragged, gridstack sets the size itself
            .filter(
              (item) =>
                item && !item.classList.contains('ui-resizable-resizing'),
            )
            .forEach((item) => this.grid?.resizeToContent(item));
        });
      });

      this.place();
    },

    beforeUnmount() {
      this.observer.disconnect();
      this.grid.destroy(false);
      this.grid = null;
    },

    methods: {
      itemOf(type) {
        return this.$refs.grid.querySelector(`[data-widget="${type}"]`);
      },

      place() {
        // Unmounted meanwhile
        if (!this.grid) {
          return;
        }

        const focused = document.activeElement;

        this.grid.batchUpdate();
        this.layout.forEach(({ type, x, w }, index) => {
          const item = this.itemOf(type);
          const position = { x, y: (index + 1) * ROWS_APART, w };

          if (item.gridstackNode) {
            this.grid.update(item, position);
            return;
          }

          this.grid.makeWidget(item, {
            ...position,
            id: type,
            minW: WIDGETS[type].minW,
          });
          const card = item.querySelector(
            '.grid-stack-item-content',
          ).firstElementChild;
          if (card) {
            this.observer.observe(card);
          }
        });
        this.grid.batchUpdate(false);

        // Some browsers drop the focus when gridstack reorders the DOM
        if (
          document.activeElement !== focused &&
          this.$refs.grid.contains(focused)
        ) {
          focused.focus();
        }
      },

      // gridstack has no keyboard support
      onKeydown(event) {
        if (!event.target.matches('[data-widget-move]')) {
          return;
        }

        const { widget } = event.target.closest('[data-widget]').dataset;
        const layout = applyKey(
          this.layout,
          widget,
          event,
          WIDGETS[widget].minW,
        );
        if (!layout) {
          return;
        }

        event.preventDefault();
        this.$emit('update:layout', layout);

        const index = layout.findIndex(({ type }) => type === widget);
        this.status = __('dashboard.customize.moved', {
          position: index + 1,
          total: layout.length,
          column: layout[index].x + 1,
          width: layout[index].w,
        });
      },
    },
  };
</script>

<style>
  /* Same gutters as a Bootstrap row: the outer margin of the widgets is cancelled out */
  .dashboard-grid {
    margin: -12px -12px 12px;
  }

  /* The height follows the content, so nothing has to scroll or be cut off inside a widget */
  .dashboard-grid.grid-stack
    > .grid-stack-item.size-to-content
    > .grid-stack-item-content {
    overflow: visible;
  }

  .dashboard-grid-editing .card-header {
    cursor: move;
  }

  .dashboard-grid-editing
    > .grid-stack-item
    > .ui-resizable-handle:is(.ui-resizable-e, .ui-resizable-w) {
    top: calc(50% - 1.25rem);
    bottom: auto;
    width: 6px;
    height: 2.5rem;
    border-radius: 3px;
    background-color: var(--cui-secondary);
  }
</style>
