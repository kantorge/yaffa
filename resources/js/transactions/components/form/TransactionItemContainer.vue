<template>
  <div id="transaction-items-card" class="card mb-3">
    <div class="card-header d-flex justify-content-between">
      <div class="card-title d-flex align-items-center flex-grow-1 gap-2">
        {{ __('Transaction items') }}
        <span
          v-if="autoMergeEnabled"
          class="text-muted"
          :title="
            __(
              'Auto-merge is enabled: items with the same category, same tags, and no comment will be merged automatically.',
            )
          "
        >
          <i class="fa fa-compress-alt fa-sm"></i>
        </span>
        <button
          v-if="canApplySuggestions"
          type="button"
          class="btn btn-sm btn-outline-primary ms-auto ms-md-0"
          :title="__('Apply usual items based on past statistics')"
          :aria-label="__('Apply usual items')"
          :disabled="isLoadingSuggestions"
          @click="applyStandardTransactionItems"
        >
          <i
            :class="
              isLoadingSuggestions ? 'fa fa-spinner fa-spin' : 'fa fa-magic'
            "
          ></i>
          <span class="d-none d-md-inline ms-1">{{
            __('Apply usual items')
          }}</span>
        </button>
      </div>
      <div>
        <button
          type="button"
          class="btn btn-sm btn-success ms-1"
          dusk="button-add-transaction-item"
          :title="__('New transaction item')"
          :aria-label="__('New transaction item')"
          @click="$emit('addTransactionItem')"
        >
          <i class="fa fa-plus"></i>
          <span class="d-none d-md-inline ms-1">
            {{ __('New transaction item') }}
          </span>
        </button>
      </div>
    </div>
    <div id="transaction_item_container" class="card-body">
      <!-- One header for all rows; on narrower screens every item shows its own labels (see TransactionItem.vue) -->
      <div
        v-if="transactionItems.length > 0"
        v-stuck
        class="row d-none d-xl-flex mb-2 small fw-semibold transaction-items-header"
        aria-hidden="true"
      >
        <div class="col-xl-4">{{ __('Category') }}</div>
        <div class="col-xl-2">
          {{ __('Amount') }}
          <span v-if="currencySymbol">({{ currencySymbol }})</span>
        </div>
        <div class="col-xl-2">{{ __('Tags') }}</div>
        <div class="col-xl">{{ __('Comment') }}</div>
        <!-- As wide as the remove buttons below, so that the columns line up -->
        <div class="col-xl-auto">
          <span class="btn btn-sm py-0 invisible">
            <span class="fa fa-trash"></span>
          </span>
        </div>
      </div>
      <transaction-item
        v-for="(item, index) in transactionItems"
        :id="item.id"
        :key="item.id"
        :amount="item.amount"
        :category_id="item.category_id ? Number(item.category_id) : null"
        :category_full_name="item.category_full_name || null"
        :recommended_category_id="item.recommended_category_id || null"
        :recommended_category_full_name="
          item.recommended_category_full_name || null
        "
        :description="item.description || null"
        :match_type="item.match_type || null"
        :confidence_score="item.confidence_score || null"
        :tags="item.tags || []"
        :tag-reminder="tagReminder"
        :comment="item.comment"
        :currency-symbol="currencySymbol"
        :remaining-amount="remainingAmount"
        :payee="payee"
        @remove-item="removeItem(index)"
        @update:amount="updateItemAmount(index, $event)"
        @update:category_id="updateItemCategory(index, $event)"
        @update:tags="updateItemTag(index, $event)"
        @update:comment="updateItemComment(index, $event)"
        @update:learn-recommendation="
          updateItemLearnRecommendation(index, $event)
        "
      ></transaction-item>
      <div v-if="transactionItems.length === 0" class="text-muted">
        {{
          defaultCategoryName
            ? __('No items added. The full amount goes to :category.', {
                category: defaultCategoryName,
              })
            : __('No items added. The amount is not assigned to a category.')
        }}
      </div>
      <div v-else class="text-end mt-2">
        <button
          type="button"
          class="btn btn-sm btn-outline-success"
          @click="$emit('addTransactionItem')"
        >
          <i class="fa fa-plus me-1"></i>
          {{ __('New transaction item') }}
        </button>
      </div>
    </div>
  </div>
</template>

<script>
  import TransactionItem from './TransactionItem.vue';
  import { __ } from '@/shared/lib/i18n';
  import Swal from 'sweetalert2';
  import * as toastHelpers from '@/shared/lib/toast';
  import { getPayeeCategoryStats } from '@/payee/payee-stats-api';
  import { buildUsualItems } from '@/shared/lib/select-data/usualItems';
  import { confirmDelete } from '@/shared/lib/confirm';
  import { stuck } from '@/shared/lib/vue/stuckDirective';

  export default {
    components: {
      'transaction-item': TransactionItem,
    },
    directives: { stuck },
    props: {
      transactionItems: Array,
      currencySymbol: String,
      remainingAmount: Number,
      payee: [Number, String],
      // Show the "expects a tag" hint on items; off for schedules and templates
      tagReminder: {
        type: Boolean,
        default: true,
      },
      transactionType: {
        type: String,
        default: null,
      },
      amountFrom: {
        type: Number,
        default: null,
      },
      amountPrecision: {
        type: Number,
        default: 2,
      },
      defaultCategoryId: {
        type: [Number, String],
        default: null,
      },
      defaultCategoryName: {
        type: String,
        default: null,
      },
      swalTargetSelector: {
        type: String,
        default: 'body',
      },
    },

    emits: [
      'addTransactionItem',
      'removeTransactionItem',
      'updateTransactionItem',
      'replaceTransactionItems',
    ],

    data() {
      return {
        isLoadingSuggestions: false,
      };
    },

    computed: {
      autoMergeEnabled() {
        return !!window.YAFFA?.userSettings
          ?.auto_merge_standard_transaction_items;
      },
      canApplySuggestions() {
        const amountFrom = Number(this.amountFrom);

        return (
          Number(this.payee) > 0 &&
          Number.isFinite(amountFrom) &&
          amountFrom > 0
        );
      },
    },

    methods: {
      // The parent owns the items array; changes are requested via events

      // Ask the parent to remove the provided item
      removeItem(index) {
        this.$emit('removeTransactionItem', index);
      },

      // Ask the parent to update one field of an item with a value received from the child component
      updateItemAmount(index, value) {
        this.$emit('updateTransactionItem', { index, field: 'amount', value });
      },

      updateItemCategory(index, value) {
        this.$emit('updateTransactionItem', {
          index,
          field: 'category_id',
          value,
        });
      },

      updateItemTag(index, value) {
        this.$emit('updateTransactionItem', { index, field: 'tags', value });
      },

      updateItemComment(index, value) {
        this.$emit('updateTransactionItem', { index, field: 'comment', value });
      },

      updateItemLearnRecommendation(index, value) {
        this.$emit('updateTransactionItem', {
          index,
          field: 'learnRecommendation',
          value: value.learnRecommendation,
        });
      },

      async applyStandardTransactionItems() {
        if (this.transactionItems.length > 0) {
          const result = await confirmDelete(
            __('Existing transaction items will be removed and overwritten.'),
            {
              title: __('Replace items?'),
              confirmButtonText: __('Replace'),
              target: this.swalTargetSelector,
            },
          );

          if (!result.isConfirmed) {
            return;
          }
        }

        try {
          this.isLoadingSuggestions = true;

          const data = await getPayeeCategoryStats(
            Number(this.payee),
            this.transactionType,
          );
          const stats = Array.isArray(data?.categories) ? data.categories : [];
          const deferredCategoryIds = Array.isArray(data?.deferred_category_ids)
            ? data.deferred_category_ids.map((id) => Number(id))
            : [];

          const itemStartId = this.getNextItemId();
          const newItems = buildUsualItems({
            stats,
            deferredIds: deferredCategoryIds,
            totalAmount: Number(this.amountFrom),
            precision: this.amountPrecision,
            defaultCategoryId: this.defaultCategoryId,
          }).map((item, index) => ({
            ...item,
            id: itemStartId + index,
            learnRecommendation: true,
            tags: [],
            comment: null,
          }));

          if (newItems.length === 0) {
            await Swal.fire({
              title: __('No statistics available'),
              text: __(
                'No usable transaction item statistics were found for this payee.',
              ),
              icon: 'warning',
              confirmButtonText: __('OK'),
              buttonsStyling: false,
              customClass: {
                confirmButton: 'btn btn-primary',
              },
            });

            return;
          }

          this.$emit('replaceTransactionItems', newItems);

          toastHelpers.showSuccessToast(
            __('Usual items applied successfully.'),
          );
        } catch (error) {
          toastHelpers.showErrorToast(__('Could not apply the usual items.'));
          // Keep this for debugging in browser console without breaking UX.
          console.error('Error applying standard transaction items', error);
        } finally {
          this.isLoadingSuggestions = false;
        }
      },

      getNextItemId() {
        const maxExistingId = this.transactionItems.reduce((maxId, item) => {
          const numericId = Number(item?.id);

          if (Number.isInteger(numericId) && numericId > maxId) {
            return numericId;
          }

          return maxId;
        }, 0);

        return maxExistingId + 1;
      },

      __,
    },
  };
</script>

<style scoped>
  /*
   * Stays visible while a long list is scrolled, and is a colored band across the card only then. Its top edge goes slightly under
   * the page header, whose height depends on the theme, so that no row shows between the two. In a dialog
   * nothing is above it.
   */
  .transaction-items-header {
    position: sticky;
    top: 3.125rem;
    z-index: 6;
    /* From edge to edge of the card, with the columns still in line with the rows below */
    margin-inline: calc(-1 * var(--cui-card-spacer-x));
    padding: 0.625rem calc(var(--cui-card-spacer-x) - 0.75rem) 0.375rem;
  }

  .transaction-items-header[data-stuck] {
    background: var(--yaffa-stuck-header-bg, var(--cui-secondary-bg));
    color: var(--yaffa-stuck-header-color, inherit);
    box-shadow: 0 0.25rem 0.5rem -0.125rem rgba(0, 0, 0, 0.3);
  }

  .modal .transaction-items-header {
    top: 0;
  }
</style>
