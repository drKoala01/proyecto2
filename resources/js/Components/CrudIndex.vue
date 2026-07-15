<script setup>
import { computed, ref } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import NoPermiso from '@/Components/NoPermiso.vue';
import TableSearch from '@/Components/TableSearch.vue';
import { useTableSearch } from '@/Composables/useTableSearch';

const props = defineProps({
  title: { type: String, required: true },
  funcionalidad: { type: String, required: true },
  routeName: { type: String, required: true },
  items: { type: Array, default: () => [] },
  columns: { type: Array, default: () => [] },
  fields: { type: Array, default: () => [] },
  options: { type: Object, default: () => ({}) },
  itemLabel: { type: String, default: 'registro' },
  searchPlaceholder: {
    type: String,
    default: 'Buscar por cualquier dato visible',
  },
  searchKeys: { type: Array, default: () => [] },
  canEditItem: { type: Function, default: null },
  canDeleteItem: { type: Function, default: null },
  editDisabledReason: { type: Function, default: null },
  deleteDisabledReason: { type: Function, default: null },
});

const page = usePage();

const privilegios = computed(
  () => page.props.auth?.privilegios?.[props.funcionalidad] || {},
);

const canRead = computed(() => Boolean(privilegios.value.leer));
const canAdd = computed(() => Boolean(privilegios.value.agregar));
const canEdit = computed(() => Boolean(privilegios.value.modificar));
const canDelete = computed(() => Boolean(privilegios.value.borrar));

const showAdd = ref(false);
const showEdit = ref(null);
const showDelete = ref(null);
const deleteProcessing = ref(false);
const deleteError = ref('');

function resolve(value, form, mode, item = null) {
  return typeof value === 'function'
    ? value(form, mode, item)
    : value;
}

function defaultValue(field) {
  const value = resolve(field.default, null, 'default');
  return value !== undefined ? value : '';
}

function initialData() {
  return Object.fromEntries(
    props.fields.map(field => [field.key, defaultValue(field)]),
  );
}

const newForm = useForm(initialData());
const editForm = useForm(initialData());

function getValue(item, path) {
  if (!path) return '';

  return path
    .split('.')
    .reduce(
      (current, key) =>
        current === null || current === undefined
          ? ''
          : current[key],
      item,
    ) ?? '';
}

const {
  query: search,
  filteredItems,
  totalItems,
  filteredCount,
} = useTableSearch(
  () => props.items,
  item => [
    item.id,
    ...props.columns
      .filter(column => column.searchable !== false)
      .flatMap(column => {
        if (typeof column.searchValue === 'function') {
          return column.searchValue(item);
        }

        const keys = Array.isArray(column.searchKeys)
          ? column.searchKeys
          : [column.key];

        return [
          ...keys.map(key => getValue(item, key)),
          formatValue(item, column),
        ];
      }),
    ...props.searchKeys.map(key => getValue(item, key)),
  ],
);

function formatValue(item, column) {
  const value = getValue(item, column.key);
  const empty = value === null || value === undefined || value === '';

  if (typeof column.format === 'function') {
    return column.format(value, item);
  }

  if (column.format === 'money') {
    return `Bs ${Number(empty ? 0 : value).toFixed(2)}`;
  }

  if (column.format === 'date') {
    return empty ? '—' : String(value).slice(0, 10);
  }

  return empty ? '—' : value;
}

function fillForm(form, data = {}) {
  props.fields.forEach(field => {
    form[field.key] = data[field.key] ?? defaultValue(field);
  });

  form.clearErrors();
}

function itemCanEdit(item) {
  return props.canEditItem ? Boolean(props.canEditItem(item)) : true;
}

function itemCanDelete(item) {
  return props.canDeleteItem ? Boolean(props.canDeleteItem(item)) : true;
}

function editReason(item) {
  return props.editDisabledReason
    ? props.editDisabledReason(item)
    : 'Este registro no puede modificarse.';
}

function deleteReason(item) {
  return props.deleteDisabledReason
    ? props.deleteDisabledReason(item)
    : 'Este registro no puede eliminarse.';
}

function openAdd() {
  fillForm(newForm);
  showAdd.value = true;
}

function closeAdd() {
  if (newForm.processing) return;

  showAdd.value = false;
  newForm.clearErrors();
}

function openEdit(item) {
  if (!itemCanEdit(item)) return;

  fillForm(editForm, item);
  showEdit.value = item;
}

function closeEdit() {
  if (editForm.processing) return;

  showEdit.value = null;
  editForm.clearErrors();
}

function requestDelete(item) {
  if (!itemCanDelete(item)) return;
  deleteError.value = '';
  showDelete.value = item;
}

function normalizePayload(data) {
  const clean = {};

  props.fields.forEach(field => {
    let value = data[field.key];

    if (typeof value === 'string') {
      value = value.trim();
    }

    if (value === '' && !resolve(field.required, data, 'submit')) {
      value = null;
    }

    clean[field.key] = value;
  });

  return clean;
}

function store() {
  if (newForm.processing) return;

  newForm
    .transform(normalizePayload)
    .post(route(`${props.routeName}.store`), {
      preserveScroll: true,
      onSuccess: () => {
        showAdd.value = false;
        fillForm(newForm);
      },
    });
}

function update() {
  if (!showEdit.value || editForm.processing) return;

  editForm
    .transform(normalizePayload)
    .put(
      route(`${props.routeName}.update`, showEdit.value.id),
      {
        preserveScroll: true,
        onSuccess: () => {
          showEdit.value = null;
          editForm.clearErrors();
        },
      },
    );
}

function destroyItem() {
  if (!showDelete.value || deleteProcessing.value) return;

  deleteProcessing.value = true;

  router.delete(
    route(`${props.routeName}.destroy`, showDelete.value.id),
    {
      preserveScroll: true,
      onSuccess: () => {
        showDelete.value = null;
        deleteError.value = '';
      },
      onError: errors => {
        deleteError.value = [...new Set(Object.values(errors || {}))].join(' ');
      },
      onFinish: () => {
        deleteProcessing.value = false;
      },
    },
  );
}

function fieldClass(form, field) {
  return { 'is-invalid': Boolean(form.errors[field.key]) };
}

function isFieldRequired(field, form, mode) {
  return Boolean(resolve(field.required, form, mode, showEdit.value));
}

function isFieldDisabled(field, form, mode) {
  if (form.processing) return true;

  if (mode === 'create' && resolve(field.disabledOnCreate, form, mode)) {
    return true;
  }

  if (mode === 'edit' && resolve(field.disabledOnEdit, form, mode, showEdit.value)) {
    return true;
  }

  return Boolean(resolve(field.disabled, form, mode, showEdit.value));
}

function fieldAttribute(field, attribute, form, mode) {
  return resolve(field[attribute], form, mode, showEdit.value);
}

function fieldHelp(field, form, mode) {
  return resolve(field.help, form, mode, showEdit.value);
}

function fieldOptions(field, form, mode) {
  const items = props.options[field.optionsKey] || [];

  if (!field.optionFilter) return items;

  return items.filter(option =>
    field.optionFilter(option, form, mode, showEdit.value),
  );
}

function optionValue(field, option) {
  return getValue(option, field.optionValue || 'id');
}

function optionText(field, option) {
  return getValue(option, field.optionLabel || 'nombre')
    || `#${option.id}`;
}

function uniqueErrors(form) {
  return [...new Set(Object.values(form.errors || {}))];
}
</script>

<template>
  <AppLayout :title="title">
    <section v-if="canRead" class="content">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h1 class="card-title mb-0">
          <i class="fas fa-list mr-2"></i>
          <b>{{ title.toUpperCase() }}</b>
        </h1>

        <button
          v-if="canAdd"
          type="button"
          class="btn btn-success ml-auto"
          @click="openAdd"
        >
          <i class="fa fa-plus"></i>
          &nbsp; Agregar
        </button>
      </div>

      <div class="card table-responsive mt-3">
        <div class="card-body">
          <TableSearch
            v-model="search"
            :input-id="`buscar-${routeName}`"
            :placeholder="searchPlaceholder"
            :total="totalItems"
            :filtered="filteredCount"
            :item-label="`${itemLabel}(s)`"
          />

          <table class="table table-hover table-sm align-middle">
            <thead class="table-light">
              <tr>
                <th>ID</th>
                <th v-for="column in columns" :key="column.key">
                  {{ column.label }}
                </th>
                <th class="text-center">ACCIONES</th>
              </tr>
            </thead>

            <tbody>
              <tr v-for="item in filteredItems" :key="item.id">
                <td>{{ item.id }}</td>

                <td v-for="column in columns" :key="column.key">
                  {{ formatValue(item, column) }}
                </td>

                <td class="text-center text-nowrap">
                  <button
                    v-if="canEdit"
                    type="button"
                    class="btn btn-warning btn-sm mr-1"
                    :disabled="!itemCanEdit(item)"
                    :title="itemCanEdit(item) ? 'Editar' : editReason(item)"
                    @click="openEdit(item)"
                  >
                    <i class="fa fa-edit"></i>
                  </button>

                  <button
                    v-if="canDelete"
                    type="button"
                    class="btn btn-danger btn-sm"
                    :disabled="!itemCanDelete(item)"
                    :title="itemCanDelete(item) ? 'Eliminar' : deleteReason(item)"
                    @click="requestDelete(item)"
                  >
                    <i class="fa fa-trash"></i>
                  </button>
                </td>
              </tr>

              <tr v-if="!filteredItems.length">
                <td
                  :colspan="columns.length + 2"
                  class="text-center text-muted py-4"
                >
                  {{ totalItems
                    ? 'No se encontraron coincidencias.'
                    : 'No existen registros activos.'
                  }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div v-if="showAdd" class="modal-mask" role="dialog" aria-modal="true">
        <div class="modal-container">
          <div class="modal-header d-flex justify-content-between align-items-center">
            <h5 class="modal-title">Agregar {{ itemLabel }}</h5>
            <button
              type="button"
              class="btn-close"
              :disabled="newForm.processing"
              aria-label="Cerrar"
              @click="closeAdd"
            ></button>
          </div>

          <form @submit.prevent="store">
            <div class="modal-body">
              <div v-if="uniqueErrors(newForm).length" class="alert alert-danger">
                <strong>Corrija los siguientes datos:</strong>
                <ul class="mb-0 mt-2">
                  <li v-for="error in uniqueErrors(newForm)" :key="error">
                    {{ error }}
                  </li>
                </ul>
              </div>

              <div v-for="field in fields" :key="field.key" class="mb-3">
                <label class="form-label" :for="`add-${field.key}`">
                  {{ field.label }}
                  <span
                    v-if="isFieldRequired(field, newForm, 'create')"
                    class="text-danger"
                  >*</span>
                </label>

                <select
                  v-if="field.type === 'select'"
                  :id="`add-${field.key}`"
                  v-model="newForm[field.key]"
                  class="form-select"
                  :class="fieldClass(newForm, field)"
                  :required="isFieldRequired(field, newForm, 'create')"
                  :disabled="isFieldDisabled(field, newForm, 'create')"
                >
                  <option value="">
                    {{ field.placeholder || 'Seleccione' }}
                  </option>
                  <option
                    v-for="option in fieldOptions(field, newForm, 'create')"
                    :key="optionValue(field, option)"
                    :value="optionValue(field, option)"
                  >
                    {{ optionText(field, option) }}
                  </option>
                </select>

                <textarea
                  v-else-if="field.type === 'textarea'"
                  :id="`add-${field.key}`"
                  v-model="newForm[field.key]"
                  class="form-control"
                  :class="fieldClass(newForm, field)"
                  :required="isFieldRequired(field, newForm, 'create')"
                  :minlength="fieldAttribute(field, 'minlength', newForm, 'create')"
                  :maxlength="fieldAttribute(field, 'maxlength', newForm, 'create')"
                  :placeholder="fieldAttribute(field, 'placeholder', newForm, 'create')"
                  :disabled="isFieldDisabled(field, newForm, 'create')"
                  rows="3"
                ></textarea>

                <input
                  v-else-if="field.type === 'number'"
                  :id="`add-${field.key}`"
                  v-model.number="newForm[field.key]"
                  type="number"
                  class="form-control"
                  :class="fieldClass(newForm, field)"
                  :required="isFieldRequired(field, newForm, 'create')"
                  :min="fieldAttribute(field, 'min', newForm, 'create')"
                  :max="fieldAttribute(field, 'max', newForm, 'create')"
                  :step="fieldAttribute(field, 'step', newForm, 'create') ?? 'any'"
                  :placeholder="fieldAttribute(field, 'placeholder', newForm, 'create')"
                  :disabled="isFieldDisabled(field, newForm, 'create')"
                />

                <input
                  v-else
                  :id="`add-${field.key}`"
                  v-model="newForm[field.key]"
                  :type="field.type || 'text'"
                  class="form-control"
                  :class="fieldClass(newForm, field)"
                  :required="isFieldRequired(field, newForm, 'create')"
                  :min="fieldAttribute(field, 'min', newForm, 'create')"
                  :max="fieldAttribute(field, 'max', newForm, 'create')"
                  :minlength="fieldAttribute(field, 'minlength', newForm, 'create')"
                  :maxlength="fieldAttribute(field, 'maxlength', newForm, 'create')"
                  :pattern="fieldAttribute(field, 'pattern', newForm, 'create')"
                  :placeholder="fieldAttribute(field, 'placeholder', newForm, 'create')"
                  :autocomplete="field.autocomplete || 'off'"
                  :disabled="isFieldDisabled(field, newForm, 'create')"
                />

                <div
                  v-if="newForm.errors[field.key]"
                  class="invalid-feedback d-block"
                >
                  {{ newForm.errors[field.key] }}
                </div>

                <small
                  v-else-if="fieldHelp(field, newForm, 'create')"
                  class="form-text text-muted"
                >
                  {{ fieldHelp(field, newForm, 'create') }}
                </small>
              </div>
            </div>

            <div class="modal-footer text-end">
              <button
                type="button"
                class="btn btn-secondary"
                :disabled="newForm.processing"
                @click="closeAdd"
              >
                Cancelar
              </button>
              <button
                type="submit"
                class="btn btn-primary"
                :disabled="newForm.processing"
              >
                <span
                  v-if="newForm.processing"
                  class="spinner-border spinner-border-sm mr-1"
                ></span>
                Guardar
              </button>
            </div>
          </form>
        </div>
      </div>

      <div v-if="showEdit" class="modal-mask" role="dialog" aria-modal="true">
        <div class="modal-container">
          <div class="modal-header d-flex justify-content-between align-items-center">
            <h5 class="modal-title">Editar {{ itemLabel }}</h5>
            <button
              type="button"
              class="btn-close"
              :disabled="editForm.processing"
              aria-label="Cerrar"
              @click="closeEdit"
            ></button>
          </div>

          <form @submit.prevent="update">
            <div class="modal-body">
              <div v-if="uniqueErrors(editForm).length" class="alert alert-danger">
                <strong>Corrija los siguientes datos:</strong>
                <ul class="mb-0 mt-2">
                  <li v-for="error in uniqueErrors(editForm)" :key="error">
                    {{ error }}
                  </li>
                </ul>
              </div>

              <div v-for="field in fields" :key="field.key" class="mb-3">
                <label class="form-label" :for="`edit-${field.key}`">
                  {{ field.label }}
                  <span
                    v-if="isFieldRequired(field, editForm, 'edit')"
                    class="text-danger"
                  >*</span>
                </label>

                <select
                  v-if="field.type === 'select'"
                  :id="`edit-${field.key}`"
                  v-model="editForm[field.key]"
                  class="form-select"
                  :class="fieldClass(editForm, field)"
                  :required="isFieldRequired(field, editForm, 'edit')"
                  :disabled="isFieldDisabled(field, editForm, 'edit')"
                >
                  <option value="">
                    {{ field.placeholder || 'Seleccione' }}
                  </option>
                  <option
                    v-for="option in fieldOptions(field, editForm, 'edit')"
                    :key="optionValue(field, option)"
                    :value="optionValue(field, option)"
                  >
                    {{ optionText(field, option) }}
                  </option>
                </select>

                <textarea
                  v-else-if="field.type === 'textarea'"
                  :id="`edit-${field.key}`"
                  v-model="editForm[field.key]"
                  class="form-control"
                  :class="fieldClass(editForm, field)"
                  :required="isFieldRequired(field, editForm, 'edit')"
                  :minlength="fieldAttribute(field, 'minlength', editForm, 'edit')"
                  :maxlength="fieldAttribute(field, 'maxlength', editForm, 'edit')"
                  :placeholder="fieldAttribute(field, 'placeholder', editForm, 'edit')"
                  :disabled="isFieldDisabled(field, editForm, 'edit')"
                  rows="3"
                ></textarea>

                <input
                  v-else-if="field.type === 'number'"
                  :id="`edit-${field.key}`"
                  v-model.number="editForm[field.key]"
                  type="number"
                  class="form-control"
                  :class="fieldClass(editForm, field)"
                  :required="isFieldRequired(field, editForm, 'edit')"
                  :min="fieldAttribute(field, 'min', editForm, 'edit')"
                  :max="fieldAttribute(field, 'max', editForm, 'edit')"
                  :step="fieldAttribute(field, 'step', editForm, 'edit') ?? 'any'"
                  :placeholder="fieldAttribute(field, 'placeholder', editForm, 'edit')"
                  :disabled="isFieldDisabled(field, editForm, 'edit')"
                />

                <input
                  v-else
                  :id="`edit-${field.key}`"
                  v-model="editForm[field.key]"
                  :type="field.type || 'text'"
                  class="form-control"
                  :class="fieldClass(editForm, field)"
                  :required="isFieldRequired(field, editForm, 'edit')"
                  :min="fieldAttribute(field, 'min', editForm, 'edit')"
                  :max="fieldAttribute(field, 'max', editForm, 'edit')"
                  :minlength="fieldAttribute(field, 'minlength', editForm, 'edit')"
                  :maxlength="fieldAttribute(field, 'maxlength', editForm, 'edit')"
                  :pattern="fieldAttribute(field, 'pattern', editForm, 'edit')"
                  :placeholder="fieldAttribute(field, 'placeholder', editForm, 'edit')"
                  :autocomplete="field.autocomplete || 'off'"
                  :disabled="isFieldDisabled(field, editForm, 'edit')"
                />

                <div
                  v-if="editForm.errors[field.key]"
                  class="invalid-feedback d-block"
                >
                  {{ editForm.errors[field.key] }}
                </div>

                <small
                  v-else-if="fieldHelp(field, editForm, 'edit')"
                  class="form-text text-muted"
                >
                  {{ fieldHelp(field, editForm, 'edit') }}
                </small>
              </div>
            </div>

            <div class="modal-footer text-end">
              <button
                type="button"
                class="btn btn-secondary"
                :disabled="editForm.processing"
                @click="closeEdit"
              >
                Cancelar
              </button>
              <button
                type="submit"
                class="btn btn-primary"
                :disabled="editForm.processing"
              >
                <span
                  v-if="editForm.processing"
                  class="spinner-border spinner-border-sm mr-1"
                ></span>
                Actualizar
              </button>
            </div>
          </form>
        </div>
      </div>

      <div v-if="showDelete" class="modal-mask" role="dialog" aria-modal="true">
        <div class="modal-container text-center delete-modal">
          <h5>¿Eliminar {{ itemLabel }}?</h5>
          <p>
            Esta acción desactivará el registro
            <strong>#{{ showDelete.id }}</strong>.
          </p>

          <div v-if="deleteError" class="alert alert-danger text-start">
            {{ deleteError }}
          </div>

          <div class="modal-footer text-end">
            <button
              type="button"
              class="btn btn-secondary"
              :disabled="deleteProcessing"
              @click="showDelete = null; deleteError = ''"
            >
              Cancelar
            </button>
            <button
              type="button"
              class="btn btn-danger"
              :disabled="deleteProcessing"
              @click="destroyItem"
            >
              <span
                v-if="deleteProcessing"
                class="spinner-border spinner-border-sm mr-1"
              ></span>
              Eliminar
            </button>
          </div>
        </div>
      </div>
    </section>

    <NoPermiso
      v-else
      :mensaje="`No tienes permisos para ver ${title}.`"
    />
  </AppLayout>
</template>

<style scoped>
.modal-mask {
  position: fixed;
  z-index: 9999;
  inset: 0;
  background: rgba(0, 0, 0, 0.35);
  display: flex;
  align-items: flex-start;
  justify-content: center;
  overflow-y: auto;
  padding: 2rem 0;
}

.modal-container {
  background: white;
  width: min(720px, 94%);
  max-height: calc(100vh - 4rem);
  overflow-y: auto;
  border-radius: 8px;
  padding: 20px;
}

.delete-modal {
  width: min(440px, 94%);
}
</style>
