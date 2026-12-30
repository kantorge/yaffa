<template>
  <div class="row g-3 align-items-end">
    <div class="col-lg-4">
      <label class="form-label" for="import-source-type">
        {{ __('Import source') }}
      </label>
      <div id="import-source-type" class="d-flex gap-3">
        <div class="form-check">
          <input
            id="source-qif"
            class="form-check-input"
            type="radio"
            name="source_type"
            value="qif"
            :checked="modelValue === 'qif'"
            :disabled="disabled"
            @change="emitSourceType('qif')"
          />
          <label class="form-check-label" for="source-qif">
            {{ __('QIF') }}
          </label>
        </div>
        <div class="form-check">
          <input
            id="source-csv"
            class="form-check-input"
            type="radio"
            name="source_type"
            value="csv"
            :checked="modelValue === 'csv'"
            :disabled="disabled"
            @change="emitSourceType('csv')"
          />
          <label class="form-check-label" for="source-csv">
            {{ __('CSV') }}
          </label>
        </div>
      </div>
    </div>

    <div class="col-lg-8">
      <label class="form-label" for="target-account">
        {{ __('Target account') }}
      </label>
      <select id="target-account" class="form-select"></select>
      <div v-if="loadError" class="alert alert-danger mt-2 mb-0" role="alert">
        {{
          __(
            'Could not load the accounts. Please refresh the page and try again.',
          )
        }}
        <button
          type="button"
          class="btn btn-sm btn-outline-danger ms-2"
          @click="loadAccounts"
        >
          {{ __('Retry') }}
        </button>
      </div>
    </div>
  </div>
</template>

<script>
  import { markRaw } from 'vue';
  import { __ } from '@/shared/lib/i18n';
  import {
    createLocalSelect,
    lockSelect,
    unlockSelect,
    setSelected,
  } from '@/shared/lib/tom-select';
  import {
    loadSelectData,
    rankByUsage,
    searchEntities,
    standardAccountUsage,
  } from '@/shared/lib/select-data';

  const toSelectItem = ({ id, name, alias, matchedVia }) => ({
    id,
    text: name,
    alias,
    matchedVia,
  });

  export default {
    name: 'ImportSourceSelector',
    props: {
      modelValue: {
        type: String,
        required: true,
      },
      disabled: {
        type: Boolean,
        default: false,
      },
    },
    emits: ['update:modelValue', 'update:selectedAccountId'],
    data() {
      return {
        loadError: false,
      };
    },
    watch: {
      disabled(disabled) {
        if (disabled) {
          this.accountSelect.disable();
        } else {
          this.accountSelect.enable();
        }
      },
    },
    mounted() {
      // Not reactive: both are only read on demand
      this.selectData = null;
      this.accountSelect = markRaw(
        createLocalSelect(document.getElementById('target-account'), {
          suggestions: () => this.suggestionGroups(),
          search: (term) =>
            searchEntities(this.activeAccounts(), term)
              .slice(0, 50)
              .map(toSelectItem),
          placeholder: __('Select account'),
          onSelect: (item) =>
            this.$emit('update:selectedAccountId', String(item.id)),
          onClear: () => this.$emit('update:selectedAccountId', ''),
        }),
      );
      this.loadAccounts();
    },
    beforeUnmount() {
      this.accountSelect.destroy();
    },
    methods: {
      emitSourceType(sourceType) {
        this.$emit('update:modelValue', sourceType);
      },
      async loadAccounts() {
        this.loadError = false;
        lockSelect(this.accountSelect, __('Loading accounts…'));
        try {
          this.selectData = await loadSelectData();
          unlockSelect(this.accountSelect, __('Select account'));
        } catch (_error) {
          this.loadError = true;
        }
      },
      activeAccounts() {
        return this.selectData?.accounts.filter((a) => a.active) ?? [];
      },
      suggestionGroups() {
        if (!this.selectData) {
          return [];
        }

        const { mostUsed, recent, fill } = rankByUsage(
          this.activeAccounts(),
          standardAccountUsage(this.selectData.usage),
        );

        return [
          { id: 'most-used', label: __('Most used'), items: mostUsed },
          { id: 'recent', label: __('Recent'), items: recent },
          { id: 'other', label: __('Other'), items: fill },
        ].map((group) => ({ ...group, items: group.items.map(toSelectItem) }));
      },
      // Show an account without emitting, e.g. to undo a pick the user did not confirm
      showAccount(accountId) {
        this.accountSelect.clear(true);
        const account = this.activeAccounts().find(
          (a) => String(a.id) === accountId,
        );
        if (account) {
          setSelected(this.accountSelect, toSelectItem(account), {
            silent: true,
          });
        }
      },
    },
  };
</script>
