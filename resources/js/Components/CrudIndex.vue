<script setup>
import { computed, ref } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import NoPermiso from '@/Components/NoPermiso.vue';

const props = defineProps({
  title: { type: String, required: true },
  funcionalidad: { type: String, required: true },
  routeName: { type: String, required: true },
  items: { type: Array, default: () => [] },
  columns: { type: Array, default: () => [] },
  fields: { type: Array, default: () => [] },
  options: { type: Object, default: () => ({}) },
  itemLabel: { type: String, default: 'registro' },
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

function defaultValue(field) {
  return field.default !== undefined ? field.default : '';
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

function formatValue(item, column) {
  const value = getValue(item, column.key);
  const empty =
    value === null ||
    value === undefined ||
    value === '';

  if (column.format === 'money') {
    return `Bs ${Number(empty ? 0 : value).toFixed(2)}`;
  }

  if (column.format === 'date') {
    return empty ? '—' : value;
  }

  return empty ? '—' : value;
}

function fillForm(form, data = {}) {
  props.fields.forEach(field => {
    form[field.key] =
      data[field.key] ?? defaultValue(field);
  });

  form.clearErrors();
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
  fillForm(editForm, item);
  showEdit.value = item;
}

function closeEdit() {
  if (editForm.processing) return;

  showEdit.value = null;
  editForm.clearErrors();
}

function normalizePayload(data) {
  const clean = {};

  props.fields.forEach(field => {
    let value = data[field.key];

    if (typeof value === 'string') {
      value = value.trim();
    }

    if (value === '' && !field.required) {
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
      route(
        `${props.routeName}.update`,
        showEdit.value.id,
      ),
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
    route(
      `${props.routeName}.destroy`,
      showDelete.value.id,
    ),
    {
      preserveScroll: true,
      onSuccess: () => {
        showDelete.value = null;
      },
      onFinish: () => {
        deleteProcessing.value = false;
      },
    },
  );
}

function fieldClass(form, field) {
  return {
    'is-invalid': Boolean(form.errors[field.key]),
  };
}
</script>

<template>
  <AppLayout :title="title">
    <section v-if="canRead" class="content">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h1 class="card-title mb-0">
          <i class="fas fa-boxes mr-2"></i>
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
          <table class="table table-hover table-sm align-middle">
            <thead class="table-light">
              <tr>
                <th>ID</th>
                <th
                  v-for="column in columns"
                  :key="column.key"
                >
                  {{ column.label }}
                </th>
                <th class="text-center">ACCIONES</th>
              </tr>
            </thead>

            <tbody>
              <tr
                v-for="item in items"
                :key="item.id"
              >
                <td>{{ item.id }}</td>

                <td
                  v-for="column in columns"
                  :key="column.key"
                >
                  {{ formatValue(item, column) }}
                </td>

                <td class="text-center text-nowrap">
                  <button
                    v-if="canEdit"
                    type="button"
                    class="btn btn-warning btn-sm mr-1"
                    title="Editar"
                    @click="openEdit(item)"
                  >
                    <i class="fa fa-edit"></i>
                  </button>

                  <button
                    v-if="canDelete"
                    type="button"
                    class="btn btn-danger btn-sm"
                    title="Eliminar"
                    @click="showDelete = item"
                  >
                    <i class="fa fa-trash"></i>
                  </button>
                </td>
              </tr>

              <tr v-if="!items.length">
                <td
                  :colspan="columns.length + 2"
                  class="text-center text-muted py-4"
                >
                  No existen registros activos.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div
        v-if="showAdd"
        class="modal-mask"
        role="dialog"
        aria-modal="true"
      >
        <div class="modal-container">
          <div class="modal-header d-flex justify-content-between align-items-center">
            <h5 class="modal-title">
              Agregar {{ itemLabel }}
            </h5>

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
              <div
                v-for="field in fields"
                :key="field.key"
                class="mb-3"
              >
                <label
                  class="form-label"
                  :for="`add-${field.key}`"
                >
                  {{ field.label }}
                  <span
                    v-if="field.required"
                    class="text-danger"
                  >
                    *
                  </span>
                </label>

                <select
                  v-if="field.type === 'select'"
                  :id="`add-${field.key}`"
                  v-model="newForm[field.key]"
                  class="form-select"
                  :class="fieldClass(newForm, field)"
                  :required="field.required"
                  :disabled="newForm.processing"
                >
                  <option value="">
                    {{ field.placeholder || 'Seleccione' }}
                  </option>
                  <option
                    v-for="option in options[field.optionsKey] || []"
                    :key="option.id"
                    :value="option.id"
                  >
                    {{
                      getValue(
                        option,
                        field.optionLabel || 'nombre',
                      ) || `#${option.id}`
                    }}
                  </option>
                </select>

                <textarea
                  v-else-if="field.type === 'textarea'"
                  :id="`add-${field.key}`"
                  v-model="newForm[field.key]"
                  class="form-control"
                  :class="fieldClass(newForm, field)"
                  :required="field.required"
                  :minlength="field.minlength"
                  :maxlength="field.maxlength"
                  :placeholder="field.placeholder"
                  :disabled="newForm.processing"
                  rows="3"
                ></textarea>

                <input
                  v-else-if="field.type === 'number'"
                  :id="`add-${field.key}`"
                  v-model.number="newForm[field.key]"
                  type="number"
                  class="form-control"
                  :class="fieldClass(newForm, field)"
                  :required="field.required"
                  :min="field.min"
                  :max="field.max"
                  :step="field.step ?? 'any'"
                  :placeholder="field.placeholder"
                  :disabled="newForm.processing"
                />

                <input
                  v-else
                  :id="`add-${field.key}`"
                  v-model="newForm[field.key]"
                  :type="field.type || 'text'"
                  class="form-control"
                  :class="fieldClass(newForm, field)"
                  :required="field.required"
                  :minlength="field.minlength"
                  :maxlength="field.maxlength"
                  :pattern="field.pattern"
                  :placeholder="field.placeholder"
                  :autocomplete="field.autocomplete || 'off'"
                  :disabled="newForm.processing"
                />

                <div
                  v-if="newForm.errors[field.key]"
                  class="invalid-feedback d-block"
                >
                  {{ newForm.errors[field.key] }}
                </div>

                <small
                  v-else-if="field.help"
                  class="form-text text-muted"
                >
                  {{ field.help }}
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

      <div
        v-if="showEdit"
        class="modal-mask"
        role="dialog"
        aria-modal="true"
      >
        <div class="modal-container">
          <div class="modal-header d-flex justify-content-between align-items-center">
            <h5 class="modal-title">
              Editar {{ itemLabel }}
            </h5>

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
              <div
                v-for="field in fields"
                :key="field.key"
                class="mb-3"
              >
                <label
                  class="form-label"
                  :for="`edit-${field.key}`"
                >
                  {{ field.label }}
                  <span
                    v-if="field.required"
                    class="text-danger"
                  >
                    *
                  </span>
                </label>

                <select
                  v-if="field.type === 'select'"
                  :id="`edit-${field.key}`"
                  v-model="editForm[field.key]"
                  class="form-select"
                  :class="fieldClass(editForm, field)"
                  :required="field.required"
                  :disabled="editForm.processing"
                >
                  <option value="">
                    {{ field.placeholder || 'Seleccione' }}
                  </option>
                  <option
                    v-for="option in options[field.optionsKey] || []"
                    :key="option.id"
                    :value="option.id"
                  >
                    {{
                      getValue(
                        option,
                        field.optionLabel || 'nombre',
                      ) || `#${option.id}`
                    }}
                  </option>
                </select>

                <textarea
                  v-else-if="field.type === 'textarea'"
                  :id="`edit-${field.key}`"
                  v-model="editForm[field.key]"
                  class="form-control"
                  :class="fieldClass(editForm, field)"
                  :required="field.required"
                  :minlength="field.minlength"
                  :maxlength="field.maxlength"
                  :placeholder="field.placeholder"
                  :disabled="editForm.processing"
                  rows="3"
                ></textarea>

                <input
                  v-else-if="field.type === 'number'"
                  :id="`edit-${field.key}`"
                  v-model.number="editForm[field.key]"
                  type="number"
                  class="form-control"
                  :class="fieldClass(editForm, field)"
                  :required="field.required"
                  :min="field.min"
                  :max="field.max"
                  :step="field.step ?? 'any'"
                  :placeholder="field.placeholder"
                  :disabled="editForm.processing"
                />

                <input
                  v-else
                  :id="`edit-${field.key}`"
                  v-model="editForm[field.key]"
                  :type="field.type || 'text'"
                  class="form-control"
                  :class="fieldClass(editForm, field)"
                  :required="field.required"
                  :minlength="field.minlength"
                  :maxlength="field.maxlength"
                  :pattern="field.pattern"
                  :placeholder="field.placeholder"
                  :autocomplete="field.autocomplete || 'off'"
                  :disabled="editForm.processing"
                />

                <div
                  v-if="editForm.errors[field.key]"
                  class="invalid-feedback d-block"
                >
                  {{ editForm.errors[field.key] }}
                </div>

                <small
                  v-else-if="field.help"
                  class="form-text text-muted"
                >
                  {{ field.help }}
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

      <div
        v-if="showDelete"
        class="modal-mask"
        role="dialog"
        aria-modal="true"
      >
        <div class="modal-container text-center delete-modal">
          <h5>¿Eliminar {{ itemLabel }}?</h5>

          <p>
            Esta acción desactivará el registro
            <strong>#{{ showDelete.id }}</strong>.
          </p>

          <div class="modal-footer text-end">
            <button
              type="button"
              class="btn btn-secondary"
              :disabled="deleteProcessing"
              @click="showDelete = null"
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
