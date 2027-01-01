<template>
  <div
    :id="'transaction_item_' + id"
    class="py-1 transaction_item_row"
    :class="{ 'transaction-item-suggested': hasSuggestion }"
  >
    <!-- What the document says about this item, in line with the columns of the inputs below -->
    <div
      v-if="hasSuggestion"
      class="row row-gap-2 align-items-center mb-2"
      data-testid="item-suggestion"
    >
      <div class="col-12 col-xl-4 d-flex align-items-center gap-2">
        <input
          :id="learnRecommendationToggleId"
          v-model="learnRecommendation"
          type="checkbox"
          class="btn-check"
          :disabled="!categoryIdData"
          :title="learnRecommendationTooltip"
          :aria-label="learnRecommendationTooltip"
          autocomplete="off"
          value="1"
          @change="onLearnRecommendationChange"
        />
        <label
          class="btn btn-outline-primary btn-sm"
          :for="learnRecommendationToggleId"
          :title="learnRecommendationTooltip"
          :aria-label="learnRecommendationTooltip"
        >
          <i class="fa fa-database" aria-hidden="true"></i>
        </label>
        <span class="fw-semibold text-break">{{ description }}</span>
        <button
          type="button"
          class="btn btn-sm btn-danger ms-auto d-xl-none"
          :title="__('Remove transaction item')"
          :aria-label="__('Remove transaction item')"
          @click="removeItem"
        >
          <span class="fa fa-trash"></span>
        </button>
      </div>

      <div class="col-12 col-xl d-flex flex-wrap align-items-center gap-2">
        <!-- Remove button for high-confidence matches -->
        <button
          v-if="showRemoveButton"
          type="button"
          class="btn btn-sm btn-outline-primary"
          :title="__('Remove suggestion (will not learn)')"
          @click="removeSuggestion"
        >
          <i class="fa fa-xmark me-1"></i>{{ __('Remove') }}
        </button>

        <!-- Add button for low-confidence or no match -->
        <button
          v-if="showAddButton"
          type="button"
          class="btn btn-sm btn-outline-success"
          :title="__('Accept suggestion')"
          @click="acceptSuggestion"
        >
          <i class="fa fa-check me-1"></i>{{ __('Add') }}
        </button>
        <span v-if="showAddButton">{{ recommended_category_full_name }}</span>

        <span
          v-if="suggestionStatus"
          class="badge text-wrap text-start"
          :class="suggestionStatus.class"
          :title="suggestionStatus.title"
        >
          <i
            v-if="suggestionStatus.icon"
            class="fa me-1"
            :class="suggestionStatus.icon"
            aria-hidden="true"
          ></i
          >{{ suggestionStatus.text }}
        </span>
      </div>
    </div>

    <div class="row">
      <div
        class="col-xl-4 order-first order-xl-0 mb-2 mb-xl-0 form-group"
        :class="hasSuggestion ? 'col-12' : 'col-9'"
      >
        <label
          class="form-label item-label"
          :for="`transaction-item-category-${id}`"
        >
          {{ __('Category') }}
        </label>
        <select
          :id="`transaction-item-category-${id}`"
          class="form-select category"
          :data-testid="'transaction-item-category-' + id"
        ></select>
      </div>
      <div class="col-6 col-md-4 col-xl-2 mb-2 mb-md-0 form-group">
        <label
          class="form-label item-label"
          :for="`transaction-item-amount-${id}`"
        >
          {{ __('Amount') }}
          <span v-if="currencySymbol">({{ currencySymbol }})</span>
        </label>
        <div class="input-group">
          <MathInput
            :id="`transaction-item-amount-${id}`"
            v-model="amountData"
            class="form-control transaction_item_amount"
          ></MathInput>

          <button
            type="button"
            class="btn btn-info load_remainder"
            :title="__('Assign remaining amount to this item')"
            :aria-label="__('Assign remaining amount to this item')"
            @click="loadRemainder"
          >
            <span class="fa fa-copy"></span>
          </button>
        </div>
      </div>
      <div class="col-6 col-md-4 col-xl-2 mb-2 mb-md-0 form-group">
        <label
          class="form-label item-label"
          :for="`transaction-item-tags-${id}`"
        >
          {{ __('Tags') }}
        </label>
        <select
          :id="`transaction-item-tags-${id}`"
          class="form-select tag"
          :data-testid="'transaction-item-tags-' + id"
        ></select>
        <div
          v-if="isMissingRequiredTag"
          class="form-text text-warning"
          :data-testid="'transaction-item-tag-required-' + id"
        >
          <i class="fa fa-triangle-exclamation"></i>
          {{ __('This category expects a tag') }}
        </div>
      </div>
      <div class="col-12 col-md-4 col-xl form-group">
        <label
          class="form-label item-label"
          :for="`transaction-item-comment-${id}`"
        >
          {{ __('Comment') }}
        </label>
        <input
          :id="`transaction-item-comment-${id}`"
          v-model="commentData"
          class="form-control transaction_item_comment"
          type="text"
          :placeholder="__('Add comment')"
          @blur="$emit('update:comment', $event.target.value)"
        />
      </div>
      <div
        class="col-3 col-xl-auto order-first order-xl-last justify-content-end align-items-start align-items-xl-center"
        :class="hasSuggestion ? 'd-none d-xl-flex' : 'd-flex'"
      >
        <button
          type="button"
          class="btn btn-sm btn-danger"
          :title="__('Remove transaction item')"
          :aria-label="__('Remove transaction item')"
          @click="removeItem"
        >
          <span class="fa fa-trash"></span>
        </button>
      </div>
    </div>
  </div>
</template>

<script>
  import Decimal from 'decimal.js';
  import MathInput from '@/shared/ui/form/MathInput.vue';
  import { markRaw } from 'vue';
  import { __ } from '@/shared/lib/i18n';
  import {
    createLocalSelect,
    setSelected,
    clearSelect,
    lockSelect,
    unlockSelect,
  } from '@/shared/lib/tom-select';
  import {
    loadSelectData,
    loadTagRequiredCategoryIds,
    searchEntities,
    suggestCategories,
  } from '@/shared/lib/select-data';

  export default {
    components: {
      MathInput,
    },

    props: {
      id: Number,
      amount: [Number, String],
      category_id: Number,
      category_full_name: String,
      recommended_category_id: Number,
      recommended_category_full_name: String,
      description: String,
      currencySymbol: String,
      comment: String,
      tags: Array,
      tagReminder: {
        type: Boolean,
        default: true,
      },
      remainingAmount: Number,
      payee: [Number, String],
      match_type: {
        type: String,
        default: null,
      },
      confidence_score: {
        type: [Number, null],
        default: null,
      },
      confidenceThreshold: {
        type: Number,
        default: 0.7,
      },
    },

    emits: [
      'update:amount',
      'update:category_id',
      'update:comment',
      'update:tags',
      'removeItem',
      'update:learnRecommendation',
      'updateItemAmount',
    ],

    data() {
      return {
        categoryIdData: this.category_id,
        amountData: this.amount,
        commentData: this.comment,
        isRecommendationAccepted: false,
        suggestionRemoved: false,
        categoryChanged: false,
        learnRecommendation: this.match_type === 'exact' ? false : true,
        tagRequiredCategoryIds: new Set(),
      };
    },

    computed: {
      // The selected category expects a tag (e.g. a recharge claim number), but there is none
      isMissingRequiredTag() {
        return (
          this.tagReminder &&
          this.tagRequiredCategoryIds.has(this.categoryIdData) &&
          (this.tags || []).length === 0
        );
      },

      hasSuggestion() {
        return !!(this.recommended_category_id || this.description);
      },

      /**
       * The one badge of the suggestion: where the category comes from, or that it is not used
       */
      suggestionStatus() {
        const confidence =
          this.match_type === 'ai' && this.confidence_score !== null
            ? ` ${Math.round(this.confidence_score * 100)}%`
            : '';

        if (!this.recommended_category_id) {
          return this.confidence_score === null
            ? {
                text: __('No AI match found'),
                title: __('No AI match found'),
                class: 'bg-danger',
              }
            : null;
        }

        // Waiting for the user to add it or to choose something else
        if (!this.isRecommendationAccepted && !this.categoryChanged) {
          return {
            text: __('AI suggested') + confidence,
            title: __('Suggested category'),
            class: 'bg-warning text-dark',
          };
        }

        if (!this.isRecommendationAccepted) {
          return {
            text: __('Modified') + confidence,
            title: __('AI recommendation overridden'),
            icon: 'fa-edit',
            class: 'bg-warning text-dark',
          };
        }

        if (this.match_type === 'exact') {
          return {
            text: __('Exact'),
            title: __('Exact match from learned categories'),
            icon: 'fa-check',
            class: 'bg-success',
          };
        }

        return {
          text: __('AI suggested') + confidence,
          title: __('Using AI recommendation'),
          icon: 'fa-check',
          class: 'bg-success',
        };
      },

      learnRecommendationToggleId() {
        return `learn-recommendation-toggle-${this.id}`;
      },

      learnRecommendationTooltip() {
        if (!this.categoryIdData) {
          return __('Select a category first, so it can be learned');
        }

        if (this.learnRecommendation) {
          return this.recommended_category_id
            ? __(
                'AI recommendation will be stored for future matches. Click to disable.',
              )
            : __(
                'Selected category will be stored for future matches. Click to disable.',
              );
        }

        return this.recommended_category_id
          ? __(
              'AI recommendation will not be stored for future matches. Click to enable.',
            )
          : __(
              'Selected category will not be stored for future matches. Click to enable.',
            );
      },

      /**
       * Show remove button for high-confidence AI matches or exact matches
       * Exact: auto-selected with no button initially, but show if user tries to change
       * High confidence (>=0.7): auto-selected + remove button to reject
       */
      showRemoveButton() {
        // Only show if there's a recommendation that was auto-accepted OR accepted by the user
        if (!this.recommended_category_id) {
          return false;
        }

        return (
          (this.match_type === 'exact' || this.match_type === 'ai') &&
          this.isRecommendationAccepted &&
          !this.suggestionRemoved
        );
      },

      /**
       * Show add button for low-confidence suggestions or no match at all
       * Low confidence (<0.7): show button to accept
       * No match: no button (don't suggest something that wasn't AI-suggested)
       */
      showAddButton() {
        if (!this.recommended_category_id) {
          return false;
        }

        return (
          (this.match_type === 'exact' || this.match_type === 'ai') &&
          !this.isRecommendationAccepted
        );
      },
    },

    watch: {
      amountData(newAmount) {
        this.$emit('update:amount', newAmount);
      },
    },

    mounted() {
      loadTagRequiredCategoryIds().then((ids) => {
        this.tagRequiredCategoryIds = ids;
      });

      // Shared, memoized preload (the form usually has it already); null until it arrives
      this.selectData = null;

      this.categorySelect = markRaw(
        createLocalSelect(this.$el.querySelector('select.category'), {
          suggestions: () => this.categorySuggestions(),
          search: (term) => this.searchCategories(term),
          placeholder: __('Select category'),
          onChange: (value) => {
            this.categoryIdData = value ? Number(value) : null;
            this.categoryChanged = true;

            // Track if user is changing from recommendation
            if (this.recommended_category_id) {
              this.isRecommendationAccepted =
                this.categoryIdData === this.recommended_category_id;
            }

            if (!value) {
              this.learnRecommendation = false;
              this.onLearnRecommendationChange();
            }

            this.$emit('update:category_id', this.categoryIdData);
          },
        }),
      );

      // Prefer the saved category when editing; only auto-load recommendation
      // when there is no existing category. Not silent: the change handler
      // above emits the value and tracks the recommendation state.
      const shouldAutoLoadRecommendation =
        !this.category_id &&
        this.recommended_category_id &&
        (this.match_type === 'exact' ||
          (this.match_type === 'ai' &&
            this.confidence_score >= this.confidenceThreshold));

      if (this.category_id && this.category_full_name) {
        setSelected(this.categorySelect, {
          id: this.category_id,
          text: this.category_full_name,
        });
      } else if (
        shouldAutoLoadRecommendation &&
        this.recommended_category_full_name
      ) {
        setSelected(this.categorySelect, {
          id: this.recommended_category_id,
          text: this.recommended_category_full_name,
        });
      }

      this.tagSelect = markRaw(
        createLocalSelect(this.$el.querySelector('select.tag'), {
          suggestions: () => this.tagSuggestions(),
          search: (term) => this.searchTags(term),
          multiple: true,
          create: true,
          placeholder: __('Select tag(s)'),
          // Existing tags are sent as their ID, new ones as the typed text
          onChange: (values) => this.$emit('update:tags', values),
        }),
      );

      // Not silent: replaces the parent's {id, name} tag objects with the submitted value format
      if (this.tags.length > 0) {
        setSelected(
          this.tagSelect,
          this.tags.map((tag) => ({ id: tag.id, text: tag.name })),
        );
      }

      lockSelect(this.categorySelect, __('Loading…'));
      lockSelect(this.tagSelect, __('Loading…'));
      loadSelectData()
        .then((data) => {
          this.selectData = data;
        })
        .catch(() => {
          // Selects stay usable for presets; their lists are just empty
        })
        .finally(() => {
          // The item may have been removed while loading
          if (this.unmounted) {
            return;
          }
          unlockSelect(this.categorySelect, __('Select category'));
          unlockSelect(this.tagSelect, __('Select tag(s)'));
        });
    },

    beforeUnmount() {
      this.unmounted = true;
      this.categorySelect?.destroy();
      this.tagSelect?.destroy();
    },

    methods: {
      __,

      // After a failed preload the form's retry only reaches the form: pick the data up here on first use
      retryLoad() {
        // Backoff: every keystroke in a search calls this, so allow one attempt per 10s
        const now = Date.now();
        if (this.lastRetryAt && now - this.lastRetryAt < 10000) {
          return;
        }
        this.lastRetryAt = now;

        loadSelectData()
          .then((data) => {
            this.selectData = data;
            // The first lookup came back empty when the preload failed
            loadTagRequiredCategoryIds().then((ids) => {
              if (!this.unmounted) {
                this.tagRequiredCategoryIds = ids;
              }
            });
            [this.categorySelect, this.tagSelect].forEach((select) => {
              if (!this.unmounted && select.isOpen) {
                select.load(select.control_input.value);
              }
            });
          })
          .catch(() => {});
      },

      // "Usual for this payee": the payee's default category, then its most used ones
      categorySuggestions() {
        if (!this.selectData) {
          this.retryLoad();
          return [];
        }
        const { categories, payees, usage } = this.selectData;
        const payee = this.payee
          ? payees.find((p) => p.id === Number(this.payee))
          : null;
        const items = suggestCategories(categories, usage, { payee }).map(
          (c) => ({ id: c.id, text: c.full_name }),
        );

        return [
          {
            id: 'usual',
            label: payee ? __('Usual for this payee') : __('Most used'),
            items,
          },
        ];
      },

      searchCategories(term) {
        if (!this.selectData) {
          this.retryLoad();
          return [];
        }
        const { categories, usage } = this.selectData;
        const payeeId = Number(this.payee);
        const deferred = new Set(
          usage.deferred_categories
            .filter((d) => d.payee_id === payeeId)
            .map((d) => d.category_id),
        );

        return searchEntities(
          categories
            .filter((c) => c.active && !deferred.has(c.id))
            .map((c) => ({ id: c.id, name: c.full_name, active: true })),
          term,
        ).map((c) => ({ id: c.id, text: c.name }));
      },

      // Tags have no usage ranking: an empty search lists the active ones by name
      tagSuggestions() {
        const tags = (this.selectData?.tags ?? [])
          .filter((t) => t.active)
          .sort((a, b) => a.name.localeCompare(b.name))
          .map((t) => ({ id: t.id, text: t.name }));

        return [{ id: 'tags', label: __('Tags'), items: tags }];
      },

      searchTags(term) {
        if (!this.selectData) {
          this.retryLoad();
          return [];
        }

        return searchEntities(
          this.selectData.tags.filter((t) => t.active),
          term,
        ).map((t) => ({ id: t.id, text: t.name }));
      },
      updateItemAmount: function (event) {
        this.$emit('updateItemAmount', event.target.value);
      },

      // Emit an event to instruct items container to remove this item
      removeItem() {
        this.$emit('removeItem');
      },

      // Add the currently available remainder amount to this item, using the
      // live bound amount (not the possibly-stale `amount` prop) and exact
      // decimal arithmetic - Decimal.plus() introduces no rounding error of
      // its own, so the result matches the exact remainder, with no digit
      // limit applied. Assigning amountData (rather than poking the DOM
      // directly) keeps Vue's own reactive state in sync and reuses the
      // existing amountData watcher to emit update:amount.
      loadRemainder() {
        this.amountData = new Decimal(this.amountData || 0)
          .plus(this.remainingAmount || 0)
          .toNumber();
      },

      /**
       * Remove suggestion without accepting it
       * Sets learnRecommendation to false
       */
      removeSuggestion() {
        // Mark that suggestion was removed
        this.suggestionRemoved = true;
        this.isRecommendationAccepted = false;

        // Disable learning from this suggestion
        this.learnRecommendation = false;
        this.onLearnRecommendationChange();

        // Clear the category field since we're rejecting the suggestion
        this.categoryIdData = null;

        // Emit the category change to parent component
        this.$emit('update:category_id', null);

        clearSelect(this.categorySelect, { silent: true });
      },

      /**
       * Accept a low-confidence or removed suggestion
       * Resets the "removed" flag and applies the recommendation
       */
      acceptSuggestion() {
        // Reset the removed flag
        this.suggestionRemoved = false;

        // Enable learning when accepting a suggestion
        this.learnRecommendation = true;
        this.onLearnRecommendationChange();

        // Apply the recommended category
        if (
          this.recommended_category_id &&
          this.recommended_category_full_name
        ) {
          // Not silent: the change handler emits the category and marks the recommendation accepted
          clearSelect(this.categorySelect, { silent: true });
          setSelected(this.categorySelect, {
            id: this.recommended_category_id,
            text: this.recommended_category_full_name,
          });
        }
      },

      /**
       * Handle learn recommendation toggle change
       * Emits event to parent component to update the learning flag
       */
      onLearnRecommendationChange() {
        this.$emit('update:learnRecommendation', {
          itemId: this.id,
          learnRecommendation: this.learnRecommendation,
        });
      },
    },
  };
</script>

<style scoped>
  /*
   * An item from a document is several lines of related text and inputs, so it has a surface of its own. It reaches
   * into the padding of the card, so that the inputs stay in line with the column headers.
   */
  .transaction-item-suggested {
    margin: 0.75rem -0.625rem;
    padding: 0.625rem !important;
    border-radius: var(--cui-border-radius);
    background: color-mix(in srgb, var(--cui-body-color) 7%, transparent);
  }

  /* Below the one-line layout an item takes several lines, so a line separates it from the previous one */
  @media (max-width: 1199.98px) {
    .transaction_item_row
      + .transaction_item_row:not(.transaction-item-suggested) {
      margin-top: 0.75rem;
      padding-top: 0.75rem !important;
      border-top: 1px solid
        color-mix(in srgb, var(--cui-body-color) 30%, transparent);
    }
  }

  @media (min-width: 1200px) {
    .transaction_item_row
      + .transaction_item_row:not(.transaction-item-suggested) {
      margin-top: 0.375rem;
    }
  }

  /* Visually hidden where the item list has a column header */
  @media (min-width: 1200px) {
    .item-label {
      position: absolute;
      width: 1px;
      height: 1px;
      margin: -1px;
      overflow: hidden;
      clip-path: inset(50%);
      white-space: nowrap;
    }
  }
</style>
