import { confirmAction } from '@/shared/lib/confirm';
import {
  processTransaction,
  toDateInputValue,
  toIsoDateString,
} from '@/shared/lib/helpers';
import { __ } from '@/shared/lib/i18n';
import {
  applySavedTransaction,
  loadSelectData,
  upsertEntity,
} from '@/shared/lib/select-data';
import * as toastHelpers from '@/shared/lib/toast';
import {
  catchUpClosesSchedule,
  dayBefore,
  replaceSchedule,
  toScheduleConfig,
} from './transactionForm';

/**
 * Shared by TransactionFormStandard and TransactionFormInvestment: everything that is the same in both. Used
 * together with the templateForm mixin. What differs is in the hooks each form implements:
 * copyTransactionDetails(), unlockSelects(), templateDraftDetails(), successDetails(), and optionally
 * prepareSubmit().
 */
export default {
  data() {
    return {
      // True once the presets have settled and the isDirty() baseline is taken (see markFormClean())
      formLoaded: false,
      // Guards against a second save while the first one is still being checked or sent
      submitting: false,
      initializingTransaction: false,

      // Finalizing an AI document: default to returning to the document list
      callback:
        this.action === 'finalize' && this.aiDocumentId !== null
          ? 'returnToAiDocuments'
          : this.initialCallback,

      // Entities the user reactivated from the dropdown for this transaction, and whether to restore them on save
      reactivated: [],
      deactivateAfterSave: true,
      selectDataError: false,
    };
  },

  computed: {
    // Return only those callback options, which are available based on the current form state
    activeCallbackOptions() {
      return this.callbackOptions.filter((option) => option.enabled);
    },

    // Native <input type="date"> needs a 'YYYY-MM-DD' string, while form.date may hold a Date object - this
    // bridges the two without changing the stored type.
    dateInput: {
      get() {
        return toDateInputValue(this.form.date);
      },
      set(value) {
        this.form.date = value || null;
      },
    },

    catchUpMayCloseSchedule() {
      return (
        this.action === 'enter' &&
        catchUpClosesSchedule(this.form.schedule_config)
      );
    },
  },

  watch: {
    // On change of new schedule start date, adjust original schedule end date to previous day
    'form.schedule_config.start_date': function (newDate) {
      this.syncScheduleStartDate(newDate);
    },

    // Remove the form date value when schedule is enabled, and restore it when disabled
    'form.schedule': function (newState) {
      if (this.initializingTransaction) {
        return;
      }

      this.form.date = newState ? null : toIsoDateString();
    },
  },

  created() {
    // What resetForm() goes back to. Runs before the created() of the form, which loads the first transaction.
    this.emptyForm = JSON.stringify(this.form.data());
  },

  methods: {
    // Back to the empty form, before another transaction is loaded into it. form.reset() alone would restore the
    // previously loaded transaction, because markFormClean() makes that its baseline. form.update() is no
    // alternative: it only overwrites the keys it is given, and keeps the rest of the previous transaction.
    resetForm() {
      this.form.originalData = JSON.parse(this.emptyForm);
      this.form.reset();
      this.form.errors.clear();

      // What was reactivated for a transaction that was not saved stays active
      this.reactivated = [];
      this.deactivateAfterSave = true;
    },

    // Load the shared reference data. Everything the selects show, and what is looked up on selection (e.g. the
    // currency), comes from it - no per-click requests.
    loadReferenceData() {
      this.selectDataError = false;
      this.selectDataReady = loadSelectData().then(
        (data) => {
          this.selectData = data;
          this.unlockSelects();
        },
        (error) => {
          this.selectDataError = true;
          throw error;
        },
      );
      // The rejection is surfaced through selectDataError; callers that chain on it handle it themselves
      this.selectDataReady.catch(() => {});

      return this.selectDataReady;
    },

    // Copy the values of an existing transaction, if there is one, into the form
    initializeTransaction() {
      this.initializingTransaction = true;

      if (this.transaction && Object.keys(this.transaction).length > 0) {
        this.form.id = this.transaction.id;
        this.form.transaction_type = this.transaction.transaction_type;

        // A plain 'YYYY-MM-DD' string, not a Date: see toScheduleConfig()
        this.form.date = toDateInputValue(this.transaction.date) || null;

        this.form.comment = this.transaction.comment;
        this.form.schedule = this.transaction.schedule ?? false;
        this.form.reconciled = this.transaction.reconciled ?? false;

        if (this.transaction.transaction_schedule) {
          Object.assign(
            this.form.schedule_config,
            toScheduleConfig(this.transaction.transaction_schedule),
          );
        }

        // If creating a schedule clone, we need to duplicate the schedule config, and make some adjustments
        if (this.action === 'replace') {
          const { original, changes } = replaceSchedule(
            this.form.schedule_config,
            this.form.schedule,
          );
          this.form.original_schedule_config = original;
          Object.assign(this.form.schedule_config, changes);
        }

        this.copyTransactionDetails();
      }

      this.form.action = this.action;
      this.form.ai_document_id = this.aiDocumentId;
      this.form.transaction_template_id = this.transactionTemplateId;

      this.$nextTick(() => {
        this.initializingTransaction = false;
      });

      // The isDirty() baseline is not taken here: the presets that follow still change the form asynchronously.
      // See markCleanWhenSettled().
    },

    // Take the isDirty() baseline once the reference data and the given presets are loaded into the form
    markCleanWhenSettled(...presets) {
      Promise.all([this.selectDataReady, ...presets]).then(() => {
        this.$nextTick(() => this.markFormClean());
      });
    },

    // Snapshot the current state as the "clean" baseline isDirty() compares against.
    markFormClean() {
      this.form.update(this.form.data());
      this.formLoaded = true;
    },

    // True once any field differs from its state right after the form finished loading (see markFormClean())
    isDirty() {
      return (
        JSON.stringify(this.form.data()) !==
        JSON.stringify(this.form.originalData)
      );
    },

    // Sync the standard schedule start date to the cloned schedule end date
    syncScheduleStartDate(newDate) {
      if (
        !this.form.original_schedule_config ||
        !this.$refs.scheduleOriginal ||
        this.$refs.scheduleOriginal.allowCustomization
      ) {
        return;
      }

      const endDate = dayBefore(newDate);
      if (endDate) {
        this.form.original_schedule_config.end_date = endDate;
      }
    },

    setActive(kind, id, active) {
      const url =
        kind === 'investments'
          ? window.route('api.v1.investments.patch-active', { investment: id })
          : window.route('api.v1.account-entities.patch-active', {
              accountEntity: id,
            });

      return window.axios
        .patch(url, { active })
        .then(() => upsertEntity(kind, { id, active }));
    },

    // Reactivate an inactive entity the user picked. If that fails, the selection is cleared.
    reactivateIfInactive(item, kind, isStillSelected, clearSelection) {
      if (item.active !== false) {
        return;
      }
      const id = Number(item.id);
      // The list of this transaction: resetForm() may have started a new one by the time the request is done
      const { reactivated } = this;

      // Tracked, so onSubmit() can wait for it: restoreReactivated() must see this entity
      const activation = this.setActive(kind, id, true)
        .then(() => reactivated.push({ id, kind, name: item.text }))
        .catch(() => {
          toastHelpers.showErrorToast(
            __('Could not reactivate :name.', { name: item.text }),
          );
          // A newer pick must stay untouched
          if (isStillSelected()) {
            clearSelection();
          }
        });
      this.pendingActivations.push(activation);
    },

    // Put back the entities reactivated for a transaction, once it is saved
    restoreReactivated(reactivated, deactivateAfterSave) {
      if (deactivateAfterSave) {
        reactivated.forEach(({ id, kind }) =>
          this.setActive(kind, id, false).catch(() => {}),
        );
      }
      // Not the list of another transaction opened while this one was being saved
      if (this.reactivated === reactivated) {
        this.reactivated = [];
      }
    },

    notifyReactivatedStayActive() {
      if (this.reactivated.length > 0 && this.deactivateAfterSave) {
        toastHelpers.showInfoToast(
          __(
            'Reactivated items stay active, because the transaction was not saved.',
          ),
        );
      }
    },

    // The user discards the transaction: a save still waiting in onSubmit() must not go on. One already sent does.
    abandonWaitingSave() {
      this.reactivated = [];
    },

    onCancel() {
      if (!this.isDirty()) {
        this.notifyReactivatedStayActive();
        this.abandonWaitingSave();
        this.$emit('cancel');
        return false;
      }

      confirmAction(__('Are you sure you want to discard any changes?'), {
        icon: 'warning',
        target: this.swalTargetSelector,
      }).then((result) => {
        if (result.isConfirmed) {
          this.notifyReactivatedStayActive();
          this.abandonWaitingSave();
          this.$emit('cancel');
        }
      });
      return false;
    },

    // Only the filled fields, in the draft format shared with AI documents (schema v2)
    buildTemplateDraft() {
      return {
        schema_version: 2,
        config_type: this.form.config_type,
        transaction_type: this.form.transaction_type,
        ...this.compactDraftPart({ comment: this.form.comment }),
        ...this.templateDraftDetails(),
      };
    },

    // Its return value is passed to successDetails()
    prepareSubmit() {},

    // Hook of onSubmit(): return false to keep the transaction from being saved (e.g. the user declined a warning)
    async confirmSubmit() {
      return true;
    },

    async onSubmit() {
      // form.busy is only set once the request starts, but the steps before it are asynchronous too
      if (this.submitting) {
        return;
      }

      this.submitting = true;
      try {
        await this.submitForm();
      } finally {
        this.submitting = false;
      }
    },

    async submitForm() {
      // Captured, because another transaction may be opened in the modal while this one is being saved
      const { reactivated } = this;

      // Let in-flight reactivations settle (they never reject; failures clear the selection)
      await Promise.all(this.pendingActivations);

      // Discarded meanwhile (the form may already hold another transaction), or another click on Save went first
      if (this.reactivated !== reactivated || this.form.busy) {
        return;
      }

      const { deactivateAfterSave } = this;
      const prepared = this.prepareSubmit();

      if (this.isTemplate) {
        await this.saveTemplate(this.buildTemplateDraft());
        return;
      }

      if (!(await this.confirmSubmit())) {
        return;
      }

      // Editing an existing transaction needs PATCH method, any type of new transaction needs POST.
      // Routes: api.v1.transactions.{update,store}-{standard,investment}
      const isNew = this.action !== 'edit';
      const type = this.form.config_type;
      const request = isNew
        ? this.form.post(
            this.route(`api.v1.transactions.store-${type}`),
            this.form,
          )
        : this.form.patch(
            this.route(`api.v1.transactions.update-${type}`, {
              transaction: this.form.id,
            }),
            this.form,
          );

      await request.then(async (response) => {
        // Count it into the suggestions, so the next entry in this page session ranks correctly
        if (isNew && this.selectData) {
          applySavedTransaction(this.selectData.usage, {
            ...response.data.transaction,
            config_type: type,
          });
        }
        this.restoreReactivated(reactivated, deactivateAfterSave);

        const details = await this.successDetails(response, isNew, prepared);
        this.$emit('success', processTransaction(response.data.transaction), {
          callback: this.callback,
          ...details,
        });
      });
    },
  },
};
