<template>
  <!-- Row of a flush list group, as in a sidebar card (Vue twin of tablefilter-sidebar-search.blade.php) -->
  <li class="list-group-item d-flex justify-content-between align-items-center">
    <label class="col-4" for="table_filter_search_text">
      {{ __('Search') }}
    </label>
    <div class="input-group">
      <input
        id="table_filter_search_text"
        :value="modelValue"
        autocomplete="off"
        class="form-control"
        type="text"
        @input="$emit('update:modelValue', $event.target.value)"
      />
      <button
        id="table_filter_search_text_clear"
        class="btn btn-outline-secondary"
        type="button"
        :title="__('Clear search')"
        :aria-label="__('Clear search')"
        @click="$emit('update:modelValue', '')"
      >
        <i class="fa fa-times"></i>
      </button>
    </div>
  </li>
</template>

<script>
  import { __ } from '@/shared/lib/i18n';

  export default {
    name: 'TableSearchListItem',
    props: {
      modelValue: { type: String, default: '' },
    },
    emits: ['update:modelValue'],
    methods: { __ },
  };
</script>
