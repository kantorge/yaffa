<template>
  <FormModal
    :id="id"
    ref="formModal"
    :action="action"
    :new-title="__('Add new category learning entry')"
    :edit-title="__('Edit category learning entry')"
    :form="form"
    @submit="onSubmit"
  >
    <div class="row mb-3">
      <label :for="descriptionInputId" class="form-label col-sm-3">
        {{ __('Description') }}
      </label>
      <div class="col-sm-9">
        <input
          :id="descriptionInputId"
          v-model="form.item_description"
          class="form-control"
          maxlength="255"
          type="text"
          @keyup="onDescriptionChange"
        />
      </div>
    </div>

    <div class="row mb-3">
      <div :id="activeInputId + '-label'" class="form-label col-sm-3">
        {{ __('Status') }}
      </div>
      <div
        class="col-sm-9"
        role="group"
        :aria-labelledby="activeInputId + '-label'"
      >
        <div class="form-check">
          <input
            :id="activeInputId"
            v-model="form.active"
            class="form-check-input"
            type="checkbox"
            value="1"
          />
          <label :for="activeInputId" class="form-check-label">
            {{ __('Active') }}
          </label>
        </div>
      </div>
    </div>

    <div class="row mb-3">
      <label :for="categorySelectId" class="form-label col-sm-3">
        {{ __('Category') }}
      </label>
      <div class="col-sm-9">
        <select
          :id="categorySelectId"
          class="form-select category"
          style="width: 100%"
        ></select>
      </div>
    </div>

    <div v-show="similarLearnings.length > 0" class="row mb-3">
      <hr />
      <span class="form-label col-sm-3">{{
        __('Similar category learning entries')
      }}</span>
      <div class="col-sm-9">
        <ul id="similar-learning-list" class="list-unstyled">
          <li
            v-for="learning in similarLearnings"
            :key="learning.id"
            class="mt-2"
          >
            <a href="#" @click.prevent="onSelectLearning(learning)">
              {{ learning.item_description }}
              <span class="text-muted"
                >({{
                  learning.category?.full_name || learning.category?.name
                }})</span
              >
              <span v-if="!learning.active" class="text-warning">
                - {{ __('inactive, click to activate') }}</span
              >
            </a>
          </li>
        </ul>
      </div>
    </div>
  </FormModal>
</template>

<script>
  import { markRaw } from 'vue';
  import Form from 'vform';
  import {
    createRemoteSelect,
    setSelected,
    clearSelect,
  } from '@/shared/lib/tom-select';

  import FormModal from '@/shared/ui/FormModal.vue';

  export default {
    components: {
      FormModal,
    },

    props: {
      action: String,
      id: {
        type: String,
        default: 'newCategoryLearningModal',
      },
      instanceId: {
        type: String,
        default: null,
      },
    },

    emits: ['learning-selected'],

    data() {
      return {
        form: new Form({
          item_description: '',
          category_id: null,
          active: true,
        }),
        similarLearnings: [],
        learningId: null,
        categorySelect: null,
        similarLearningsDebounceTimeout: null,
        similarLearningsRequestId: 0,
      };
    },

    computed: {
      formInstanceId() {
        return this.instanceId || this.id;
      },
      descriptionInputId() {
        return `${this.formInstanceId}-item_description`;
      },
      activeInputId() {
        return `${this.formInstanceId}-active`;
      },
      categorySelectId() {
        return `${this.formInstanceId}-category_id`;
      },
      formUrl() {
        if (this.learningId === null) {
          return null;
        }

        return route('api.v1.category-learning.update', {
          categoryLearning: this.learningId,
        });
      },
    },

    mounted() {
      this.initializeCategorySelect();
    },

    beforeUnmount() {
      this.categorySelect?.destroy();

      if (this.similarLearningsDebounceTimeout) {
        clearTimeout(this.similarLearningsDebounceTimeout);
      }
    },

    methods: {
      show(learning = null) {
        this.resetForm();

        if (learning !== null) {
          this.learningId = learning.id;
          this.form.item_description = learning.item_description;
          this.form.category_id = learning.category?.id || null;
          this.form.active = Boolean(learning.active);

          if (learning.category) {
            setSelected(
              this.categorySelect,
              {
                id: learning.category.id,
                text: learning.category.full_name || learning.category.name,
              },
              { silent: true },
            );
          }

          // The freshly-loaded values are the "clean" baseline for the
          // dirty check in FormModal, not the blank values the Form was
          // constructed with.
          this.form.originalData = JSON.parse(JSON.stringify(this.form.data()));
        }

        this.$refs.formModal.show();
      },

      initializeCategorySelect() {
        this.categorySelect = markRaw(
          createRemoteSelect(
            this.$el.querySelector(`#${this.categorySelectId}`),
            {
              url: '/api/v1/categories',
              params: (term) => ({ q: term || '*', withInactive: true }),
              mapResult: (item) => ({ id: item.id, text: item.full_name }),
              placeholder: __('Select category'),
              onChange: (value) => {
                this.form.category_id = value ? Number(value) : null;
              },
            },
          ),
        );
      },

      resetForm() {
        this.form.reset();
        this.form.errors.clear();

        this.form.active = true;
        this.form.item_description = '';
        this.form.category_id = null;

        this.learningId = null;
        this.similarLearnings = [];

        if (this.similarLearningsDebounceTimeout) {
          clearTimeout(this.similarLearningsDebounceTimeout);
        }
        this.similarLearningsRequestId++;

        if (this.categorySelect) {
          clearSelect(this.categorySelect, { silent: true });
        }
      },

      onDescriptionChange(event) {
        const query = event.target.value?.trim();

        if (this.similarLearningsDebounceTimeout) {
          clearTimeout(this.similarLearningsDebounceTimeout);
        }

        if (!query) {
          this.similarLearningsRequestId++;
          this.similarLearnings = [];
          return;
        }

        const requestId = ++this.similarLearningsRequestId;

        this.similarLearningsDebounceTimeout = setTimeout(() => {
          window.axios
            .get(route('api.v1.category-learning.index'), {
              params: {
                search: query,
                status: 'all',
              },
            })
            .then((response) => {
              if (requestId !== this.similarLearningsRequestId) {
                return;
              }

              const rows = Array.isArray(response.data) ? response.data : [];

              this.similarLearnings = rows.filter(
                (item) => Number(item.id) !== Number(this.learningId),
              );
            })
            .catch(() => {
              if (requestId !== this.similarLearningsRequestId) {
                return;
              }

              this.similarLearnings = [];
            });
        }, 300);
      },

      onSelectLearning(learning) {
        if (!learning.active) {
          window.axios
            .post(
              route('api.v1.category-learning.activate', {
                categoryLearning: learning.id,
              }),
            )
            .then((response) => this.processAfterSubmit(response));

          return;
        }

        this.hideAndReset();
        this.$emit('learning-selected', learning);
      },

      processAfterSubmit(response) {
        setTimeout(() => this.hideAndReset(), 1000);
        this.$emit('learning-selected', response.data);
      },

      hideAndReset() {
        this.resetForm();

        // The blank reset state is the "clean" baseline for the next time this modal
        // opens as "new" - without this, FormModal's dirty check would compare
        // against whatever entry was last edited.
        this.form.originalData = JSON.parse(JSON.stringify(this.form.data()));

        this.$refs.formModal.hide();
      },

      async onSubmit() {
        let response;

        if (this.action === 'new') {
          response = await this.form.post(
            route('api.v1.category-learning.store'),
            this.form,
          );
        } else {
          if (this.formUrl === null) {
            this.form.errors.set({
              general: __('Failed to determine API endpoint'),
            });

            return;
          }

          response = await this.form.patch(this.formUrl, this.form);
        }

        this.processAfterSubmit(response);
      },
      __,
    },
  };
</script>
