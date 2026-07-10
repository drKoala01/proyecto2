<script setup>
import { computed, ref } from 'vue';
import {
  Head,
  router,
  useForm,
  usePage,
} from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import NoPermiso from '@/Components/NoPermiso.vue';

const props = defineProps({
  roles: {
    type: Array,
    default: () => [],
  },
  funcionalidades: {
    type: Array,
    default: () => [],
  },
});

const page = usePage();

const permisosUsuario = computed(
  () => page.props.auth?.privilegios?.Rol || {},
);

const puede = accion =>
  Boolean(permisosUsuario.value[accion]);

const showAdd = ref(false);
const showEdit = ref(false);
const showDelete = ref(false);
const showPermissions = ref(false);
const selectedRole = ref(null);
const deleteProcessing = ref(false);
const deleteError = ref('');

const addForm = useForm({
  nombre: '',
  descripcion: '',
});

const editForm = useForm({
  nombre: '',
  descripcion: '',
});

const matrixForm = useForm({
  permisos: {},
});

function defaultPermission() {
  return {
    leer: false,
    agregar: false,
    modificar: false,
    borrar: false,
  };
}

function closeAdd() {
  if (addForm.processing) return;

  showAdd.value = false;
  addForm.reset();
  addForm.clearErrors();
}

function openEdit(role) {
  selectedRole.value = role;
  editForm.nombre = role.nombre || '';
  editForm.descripcion = role.descripcion || '';
  editForm.clearErrors();
  showEdit.value = true;
}

function closeEdit() {
  if (editForm.processing) return;

  showEdit.value = false;
  selectedRole.value = null;
  editForm.clearErrors();
}

function openDelete(role) {
  selectedRole.value = role;
  deleteError.value = '';
  showDelete.value = true;
}

function closeDelete() {
  if (deleteProcessing.value) return;

  showDelete.value = false;
  selectedRole.value = null;
  deleteError.value = '';
}

function openPermissions(role) {
  selectedRole.value = role;

  const indexed = Object.fromEntries(
    (role.privilegios || []).map(permission => [
      permission.funcionalidad,
      permission,
    ]),
  );

  const permisos = {};

  props.funcionalidades.forEach(funcionalidad => {
    const permission =
      indexed[funcionalidad]
      || defaultPermission();

    permisos[funcionalidad] = {
      leer: Boolean(permission.leer),
      agregar: Boolean(permission.agregar),
      modificar: Boolean(permission.modificar),
      borrar: Boolean(permission.borrar),
    };
  });

  matrixForm.permisos = permisos;
  matrixForm.clearErrors();
  showPermissions.value = true;
}

function closePermissions() {
  if (matrixForm.processing) return;

  showPermissions.value = false;
  selectedRole.value = null;
  matrixForm.clearErrors();
}

function onReadChanged(funcionalidad) {
  const permission =
    matrixForm.permisos[funcionalidad];

  if (!permission.leer) {
    permission.agregar = false;
    permission.modificar = false;
    permission.borrar = false;
  }
}

function onWriteChanged(funcionalidad) {
  const permission =
    matrixForm.permisos[funcionalidad];

  if (
    permission.agregar
    || permission.modificar
    || permission.borrar
  ) {
    permission.leer = true;
  }
}

function validarRol(form) {
  form.clearErrors();

  const nombre = String(form.nombre || '').trim();

  if (!nombre) {
    form.setError(
      'nombre',
      'El nombre del rol es obligatorio.',
    );
  } else if (nombre.length < 2) {
    form.setError(
      'nombre',
      'El nombre del rol debe tener al menos 2 caracteres.',
    );
  }

  if (
    form.descripcion
    && form.descripcion.trim().length > 255
  ) {
    form.setError(
      'descripcion',
      'La descripción no puede superar los 255 caracteres.',
    );
  }

  return Object.keys(form.errors).length === 0;
}

function storeRole() {
  if (
    addForm.processing
    || !validarRol(addForm)
  ) {
    return;
  }

  addForm
    .transform(data => ({
      nombre: data.nombre.trim(),
      descripcion:
        data.descripcion.trim() || null,
    }))
    .post(route('rol.store'), {
      preserveScroll: true,
      onSuccess: closeAdd,
    });
}

function updateRole() {
  if (
    !selectedRole.value
    || editForm.processing
    || !validarRol(editForm)
  ) {
    return;
  }

  editForm
    .transform(data => ({
      nombre: data.nombre.trim(),
      descripcion:
        data.descripcion.trim() || null,
    }))
    .put(
      route(
        'rol.update',
        selectedRole.value.id,
      ),
      {
        preserveScroll: true,
        onSuccess: closeEdit,
      },
    );
}

function updatePermissions() {
  if (
    !selectedRole.value
    || matrixForm.processing
  ) {
    return;
  }

  matrixForm.put(
    route(
      'rol.permisos.update',
      selectedRole.value.id,
    ),
    {
      preserveScroll: true,
      onSuccess: closePermissions,
    },
  );
}

function deleteRole() {
  if (
    !selectedRole.value
    || deleteProcessing.value
  ) {
    return;
  }

  deleteProcessing.value = true;
  deleteError.value = '';

  router.delete(
    route(
      'rol.destroy',
      selectedRole.value.id,
    ),
    {
      preserveScroll: true,
      onSuccess: closeDelete,
      onError: errors => {
        deleteError.value =
          errors.rol
          || 'No se pudo eliminar el rol.';
      },
      onFinish: () => {
        deleteProcessing.value = false;
      },
    },
  );
}
</script>

<template>
  <Head title="Roles y matriz de acceso" />

  <AppLayout title="Roles y matriz de acceso">
    <section v-if="puede('leer')" class="content">
      <div class="container-fluid">
        <div class="card card-outline card-primary">
          <div class="card-header d-flex align-items-center">
            <h1 class="card-title mb-0">
              <i class="fas fa-user-shield mr-2"></i>
              <strong>Roles y matriz de acceso</strong>
            </h1>

            <button
              v-if="puede('agregar')"
              type="button"
              class="btn btn-success ml-auto"
              @click="showAdd = true"
            >
              <i class="fas fa-plus mr-1"></i>
              Agregar rol
            </button>
          </div>

          <div class="card-body table-responsive p-0">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Rol</th>
                  <th>Descripción</th>
                  <th>Usuarios activos</th>
                  <th class="text-center">Acciones</th>
                </tr>
              </thead>

              <tbody>
                <tr
                  v-for="role in roles"
                  :key="role.id"
                >
                  <td>{{ role.id }}</td>
                  <td>{{ role.nombre }}</td>
                  <td>{{ role.descripcion || '—' }}</td>
                  <td>
                    {{ role.usuarios_activos_count || 0 }}
                  </td>

                  <td class="text-center text-nowrap">
                    <button
                      v-if="puede('modificar')"
                      type="button"
                      class="btn btn-sm btn-outline-primary mr-1"
                      title="Editar rol"
                      @click="openEdit(role)"
                    >
                      <i class="fas fa-edit"></i>
                    </button>

                    <button
                      v-if="puede('modificar')"
                      type="button"
                      class="btn btn-sm btn-outline-info mr-1"
                      title="Editar matriz de acceso"
                      @click="openPermissions(role)"
                    >
                      <i class="fas fa-key"></i>
                    </button>

                    <button
                      v-if="puede('borrar')"
                      type="button"
                      class="btn btn-sm btn-outline-danger"
                      title="Eliminar rol"
                      @click="openDelete(role)"
                    >
                      <i class="fas fa-trash"></i>
                    </button>
                  </td>
                </tr>

                <tr v-if="!roles.length">
                  <td
                    colspan="5"
                    class="text-center text-muted py-4"
                  >
                    No existen roles activos.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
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
            <h5 class="modal-title">Agregar rol</h5>

            <button
              type="button"
              class="btn-close"
              :disabled="addForm.processing"
              aria-label="Cerrar"
              @click="closeAdd"
            ></button>
          </div>

          <form @submit.prevent="storeRole">
            <div class="modal-body">
              <div class="form-group">
                <label for="add_role_name">
                  Nombre
                  <span class="text-danger">*</span>
                </label>

                <input
                  id="add_role_name"
                  v-model="addForm.nombre"
                  type="text"
                  class="form-control"
                  :class="{
                    'is-invalid':
                      addForm.errors.nombre,
                  }"
                  minlength="2"
                  maxlength="100"
                  :disabled="addForm.processing"
                  required
                />

                <div
                  v-if="addForm.errors.nombre"
                  class="invalid-feedback d-block"
                >
                  {{ addForm.errors.nombre }}
                </div>
              </div>

              <div class="form-group mb-0">
                <label for="add_role_description">
                  Descripción
                </label>

                <textarea
                  id="add_role_description"
                  v-model="addForm.descripcion"
                  class="form-control"
                  :class="{
                    'is-invalid':
                      addForm.errors.descripcion,
                  }"
                  rows="3"
                  maxlength="255"
                  :disabled="addForm.processing"
                ></textarea>

                <div
                  v-if="addForm.errors.descripcion"
                  class="invalid-feedback d-block"
                >
                  {{ addForm.errors.descripcion }}
                </div>
              </div>
            </div>

            <div class="modal-footer">
              <button
                type="button"
                class="btn btn-secondary"
                :disabled="addForm.processing"
                @click="closeAdd"
              >
                Cancelar
              </button>

              <button
                type="submit"
                class="btn btn-primary"
                :disabled="addForm.processing"
              >
                <span
                  v-if="addForm.processing"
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
            <h5 class="modal-title">Editar rol</h5>

            <button
              type="button"
              class="btn-close"
              :disabled="editForm.processing"
              aria-label="Cerrar"
              @click="closeEdit"
            ></button>
          </div>

          <form @submit.prevent="updateRole">
            <div class="modal-body">
              <div class="form-group">
                <label for="edit_role_name">
                  Nombre
                  <span class="text-danger">*</span>
                </label>

                <input
                  id="edit_role_name"
                  v-model="editForm.nombre"
                  type="text"
                  class="form-control"
                  :class="{
                    'is-invalid':
                      editForm.errors.nombre,
                  }"
                  minlength="2"
                  maxlength="100"
                  :disabled="editForm.processing"
                  required
                />

                <div
                  v-if="editForm.errors.nombre"
                  class="invalid-feedback d-block"
                >
                  {{ editForm.errors.nombre }}
                </div>
              </div>

              <div class="form-group mb-0">
                <label for="edit_role_description">
                  Descripción
                </label>

                <textarea
                  id="edit_role_description"
                  v-model="editForm.descripcion"
                  class="form-control"
                  :class="{
                    'is-invalid':
                      editForm.errors.descripcion,
                  }"
                  rows="3"
                  maxlength="255"
                  :disabled="editForm.processing"
                ></textarea>

                <div
                  v-if="editForm.errors.descripcion"
                  class="invalid-feedback d-block"
                >
                  {{ editForm.errors.descripcion }}
                </div>
              </div>
            </div>

            <div class="modal-footer">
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

                Guardar cambios
              </button>
            </div>
          </form>
        </div>
      </div>

      <div
        v-if="showPermissions"
        class="modal-mask"
        role="dialog"
        aria-modal="true"
      >
        <div class="modal-container permissions-modal">
          <div class="modal-header d-flex justify-content-between align-items-center">
            <div>
              <h5 class="modal-title mb-0">
                Matriz de acceso
              </h5>

              <small class="text-muted">
                Rol: {{ selectedRole?.nombre }}
              </small>
            </div>

            <button
              type="button"
              class="btn-close"
              :disabled="matrixForm.processing"
              aria-label="Cerrar"
              @click="closePermissions"
            ></button>
          </div>

          <div
            v-if="matrixForm.errors.permisos"
            class="alert alert-danger m-3 mb-0"
          >
            {{ matrixForm.errors.permisos }}
          </div>

          <div class="modal-body table-responsive p-0">
            <table class="table table-bordered table-sm mb-0 permissions-table">
              <thead>
                <tr>
                  <th>Funcionalidad</th>
                  <th class="text-center">Leer</th>
                  <th class="text-center">Agregar</th>
                  <th class="text-center">Modificar</th>
                  <th class="text-center">Eliminar</th>
                </tr>
              </thead>

              <tbody>
                <tr
                  v-for="funcionalidad in funcionalidades"
                  :key="funcionalidad"
                >
                  <td>{{ funcionalidad }}</td>

                  <td class="text-center">
                    <input
                      v-model="
                        matrixForm.permisos[
                          funcionalidad
                        ].leer
                      "
                      type="checkbox"
                      :disabled="matrixForm.processing"
                      @change="
                        onReadChanged(funcionalidad)
                      "
                    />
                  </td>

                  <td class="text-center">
                    <input
                      v-model="
                        matrixForm.permisos[
                          funcionalidad
                        ].agregar
                      "
                      type="checkbox"
                      :disabled="matrixForm.processing"
                      @change="
                        onWriteChanged(funcionalidad)
                      "
                    />
                  </td>

                  <td class="text-center">
                    <input
                      v-model="
                        matrixForm.permisos[
                          funcionalidad
                        ].modificar
                      "
                      type="checkbox"
                      :disabled="matrixForm.processing"
                      @change="
                        onWriteChanged(funcionalidad)
                      "
                    />
                  </td>

                  <td class="text-center">
                    <input
                      v-model="
                        matrixForm.permisos[
                          funcionalidad
                        ].borrar
                      "
                      type="checkbox"
                      :disabled="matrixForm.processing"
                      @change="
                        onWriteChanged(funcionalidad)
                      "
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="modal-footer">
            <button
              type="button"
              class="btn btn-secondary"
              :disabled="matrixForm.processing"
              @click="closePermissions"
            >
              Cancelar
            </button>

            <button
              type="button"
              class="btn btn-primary"
              :disabled="matrixForm.processing"
              @click="updatePermissions"
            >
              <span
                v-if="matrixForm.processing"
                class="spinner-border spinner-border-sm mr-1"
              ></span>

              <i
                v-else
                class="fas fa-save mr-1"
              ></i>

              Guardar matriz
            </button>
          </div>
        </div>
      </div>

      <div
        v-if="showDelete"
        class="modal-mask"
        role="dialog"
        aria-modal="true"
      >
        <div class="modal-container">
          <div class="modal-header d-flex justify-content-between align-items-center">
            <h5 class="modal-title">Eliminar rol</h5>

            <button
              type="button"
              class="btn-close"
              :disabled="deleteProcessing"
              aria-label="Cerrar"
              @click="closeDelete"
            ></button>
          </div>

          <div class="modal-body">
            <p>
              ¿Confirma eliminar el rol
              <strong>
                {{ selectedRole?.nombre }}
              </strong>?
            </p>

            <small class="text-muted">
              No se permitirá eliminarlo si tiene usuarios activos.
            </small>

            <div
              v-if="deleteError"
              class="alert alert-danger mt-3 mb-0"
            >
              {{ deleteError }}
            </div>
          </div>

          <div class="modal-footer">
            <button
              type="button"
              class="btn btn-secondary"
              :disabled="deleteProcessing"
              @click="closeDelete"
            >
              Cancelar
            </button>

            <button
              type="button"
              class="btn btn-danger"
              :disabled="deleteProcessing"
              @click="deleteRole"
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
      mensaje="No tienes permiso para ver los roles."
    />
  </AppLayout>
</template>

<style scoped>
.modal-mask {
  position: fixed;
  z-index: 9999;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow-y: auto;
  padding: 20px;
  background: rgba(0, 0, 0, 0.45);
}

.modal-container {
  width: min(560px, 100%);
  max-height: 92vh;
  overflow: auto;
  background: #fff;
  border-radius: 8px;
  box-shadow: 0 10px 35px rgba(0, 0, 0, 0.3);
}

.permissions-modal {
  width: min(900px, 100%);
}

.permissions-table th,
.permissions-table td {
  vertical-align: middle;
}

.permissions-table input[type='checkbox'] {
  width: 18px;
  height: 18px;
  cursor: pointer;
}
</style>
