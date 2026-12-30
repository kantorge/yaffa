<template>
  <div
    v-if="!closed && state !== 'hidden'"
    class="card"
    :aria-busy="state === 'loading'"
    :style="
      state === 'loading' && usualHeight
        ? { minHeight: `${usualHeight}px` }
        : null
    "
  >
    <div class="card-header d-flex justify-content-between align-items-center">
      <!-- Not a button element, because gridstack does not start dragging on one -->
      <span
        v-if="editing"
        class="me-2"
        role="button"
        tabindex="0"
        data-widget-move
        :aria-label="`${__('widget.card.move')}: ${title}`"
        :title="__('widget.card.move')"
      >
        <i class="fa fa-grip-vertical"></i>
      </span>
      <div class="card-title" :class="{ 'me-auto': editing }">{{ title }}</div>
      <button
        v-if="editing"
        type="button"
        class="btn-close ms-2"
        :aria-label="`${__('widget.card.remove')}: ${title}`"
        :title="__('widget.card.remove')"
        @click="$emit('remove')"
      ></button>
      <button
        v-else-if="closable"
        type="button"
        class="btn-close ms-2"
        :aria-label="__('widget.card.close')"
        :title="__('widget.card.close')"
        @click="close"
      ></button>
    </div>

    <div class="d-flex flex-column flex-grow-1" :inert="editing">
      <slot name="toolbar"></slot>

      <div
        class="d-flex flex-column flex-grow-1"
        :style="minBodyHeight ? { minHeight: `${minBodyHeight}px` } : null"
      >
        <div v-if="state === 'loading'" class="card-body">
          <p v-if="message" class="text-muted" role="status">{{ message }}</p>
          <div aria-hidden="true">
            <span
              v-for="width in [9, 11, 7]"
              :key="width"
              class="widget-skeleton placeholder placeholder-xs rounded-pill d-block mb-3"
              :class="`col-${width}`"
            ></span>
          </div>
        </div>
        <ul v-else-if="state === 'error'" class="list-group list-group-flush">
          <li class="list-group-item list-group-item-danger" role="alert">
            {{ message || __('widget.card.loadError') }}
          </li>
        </ul>
        <div
          v-else-if="state === 'empty'"
          class="card-body"
          :class="{
            'd-flex flex-column justify-content-center text-center':
              minBodyHeight,
          }"
        >
          <div class="text-muted">
            {{ message || __('No data available') }}
          </div>
          <div v-if="$slots['empty-action']" class="mt-3">
            <slot name="empty-action"></slot>
          </div>
        </div>
        <slot v-else></slot>
      </div>

      <div v-if="$slots.footer" class="card-footer">
        <slot name="footer"></slot>
      </div>
    </div>
  </div>
</template>

<script>
  import { __ } from '@/shared/lib/i18n';

  /**
   * Shared card of the dashboard widgets: header with a close button, and one look for the
   * loading, error and empty states. The header holds nothing but the title and the close
   * button: put totals, navigation and links in the body or the footer. The default slot is rendered only in the `ready` state
   * and brings its own `card-body` or `list-group`. The toolbar slot, above it, is rendered in
   * every state, for navigation that has to stay usable when there is no data or an error.
   *
   * While the dashboard is edited (`editing`), the header is the handle for moving the widget, the
   * close button removes it, and the content does not react.
   *
   * A widget with nothing to show stays in place, in the `empty` state: explain why in `message`, and
   * offer a way to change it in the `empty-action` slot. `hidden` is only for pages where the card is
   * an extra that the user may have dismissed.
   *
   * Use it as the root of a widget, so that attributes set on the widget (class, usual-height,
   * listeners) fall through to the card. Spacing around the card is up to the page.
   */
  export default {
    name: 'WidgetCard',

    props: {
      title: {
        type: String,
        default: '',
      },
      state: {
        type: String,
        required: true,
        validator: (value) =>
          ['loading', 'ready', 'empty', 'error', 'hidden'].includes(value),
      },
      // Replaces the default text of the empty and error states, and is shown above the
      // skeleton while loading
      message: {
        type: String,
        default: null,
      },
      closable: {
        type: Boolean,
        default: true,
      },
      editing: {
        type: Boolean,
        default: false,
      },
      // Height in pixels that the body (without toolbar and footer) has in every state. For content
      // that comes and goes, so the widgets below do not move.
      minBodyHeight: {
        type: Number,
        default: null,
      },
      // Height in pixels reserved while loading, so the page moves little when data arrives
      usualHeight: {
        type: Number,
        default: null,
      },
    },

    emits: ['close', 'remove'],

    data() {
      return {
        closed: false,
      };
    },

    methods: {
      // Hides the card until the page is reloaded. Widgets can also call it through a ref.
      close() {
        this.closed = true;
        this.$emit('close');
      },
      __,
    },
  };
</script>

<style scoped>
  /* Fainter and slower than Bootstrap's placeholder-glow */
  .widget-skeleton {
    opacity: 0.2;
    animation: widget-skeleton 1.6s ease-in-out infinite alternate;
  }

  @keyframes widget-skeleton {
    to {
      opacity: 0.08;
    }
  }

  @media (prefers-reduced-motion: reduce) {
    .widget-skeleton {
      animation: none;
    }
  }
</style>
