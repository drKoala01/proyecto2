<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import NoPermiso from '@/Components/NoPermiso.vue';

const props = defineProps({
  roles: { type: Array, default: () => [] },
  funcionalidades: { type: Array, default: () => [] },
  num: Number,
});

const page = usePage();
const errors = computed(() => page.props.errors ?? {});
const permisosUsuario = computed(
  () => page.props.auth?.privilegios?.Rol ?? {},
);

const puede = accion => Boolean(permisosUsuario.value?.[accion]);

const showAdd = ref(false);
const showEdit = ref(false);
const showDelete = ref(false);
const showPermissions = ref(false);
const processing = ref(false);
const selectedRole = ref(null);

const newRole = reactive({
  nombre: '',
  descripcion: '',
});

const editRole = reactive({
  id: null,
  nombre: '',
  descripcion: '',
});

const matrix = reactive({});

function closeAdd() {
  showAdd.value = false;
  newRole.nombre = '';
  newRole.descripcion = '';
}

function openEdit(role) {
  editRole.id = role.id;
  editRole.nombre = role.nombre;
  editRole.descripcion = role.descripcion ?? '';
  showEdit.value = true;
}

function openDelete(role) {
  selectedRole.value = role;
  showDelete.value = true;
}

function defaultPermission() {
  return {
    leer: false,
    agregar: false,
    modificar: false,
    borrar: false,
  };
}

function openPermissions(role) {
  selectedRole.value = role;

  Object.keys(matrix).forEach(key => delete matrix[key]);

  const indexed = Object.fromEntries(
    (role.privilegios ?? []).map(permission => [
      permission.funcionalidad,
      permission,
    ]),
  );

  props.funcionalidades.forEach(funcionalidad => {
    const permission = indexed[funcionalidad] ?? defaultPermission();

    matrix[funcionalidad] = {
      leer: Boolean(permission.leer),
      agregar: Boolean(permission.agregar),
      modificar: Boolean(permission.modificar),
      borrar: Boolean(permission.borrar),
    };
  });

  showPermissions.value = true;
}

function onReadChanged(funcionalidad) {
  if (!matrix[funcionalidad].leer) {
    matrix[funcionalidad].agregar = false;
    matrix[funcionalidad].modificar = false;
    matrix[funcionalidad].borrar = false;
  }
}

function onWriteChanged(funcionalidad) {
  const permission = matrix[funcionalidad];

  if (
    permission.agregar
    || permission.modificar
    || permission.borrar
  ) {
    permission.leer = true;
  }
}

function storeRole() {
  processing.value = true;

  router.post(route('rol.store'), newRole, {
    preserveScroll: true,
    onSuccess: closeAdd,
    onFinish: () => {
      processing.value = false;
    },
  });
}

function updateRole() {
  processing.value = true;

  router.put(route('rol.update', editRole.id), editRole, {
    preserveScroll: true,
    onSuccess: () => {
      showEdit.value = false;
    },
    onFinish: () => {
      processing.value = false;
    },
  });
}

function updatePermissions() {
  processing.value = true;

  router.put(
    route('rol.permisos.update', selectedRole.value.id),
    { permisos: matrix },
    {
      preserveScroll: true,
      onSuccess: () => {
        showPermissions.value = false;
      },
      onFinish: () => {
        processing.value = false;
      },
    },
  );
}

function deleteRole() {
  processing.value = true;

  router.delete(route('rol.destroy', selectedRole.value.id), {
    preserveScroll: true,
    onSuccess: () => {
      showDelete.value = false;
    },
    onFinish: () => {
      processing.value = false;
    },
  });
}
</script>

<template>
  <Head title="Roles y matriz de acceso" />

  <AppLayout>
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
              class="btn btn-success ml-auto"
              @click="showAdd = true"
            >
              <i class="fas fa-plus mr-1"></i>
              Agregar rol
            </button>
          </div>

          <div
            v-if="errors.rol || errors.permisos"
            class="alert alert-danger m-3 mb-0"
          >
            {{ errors.rol || errors.permisos }}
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
                <tr v-for="role in roles" :key="role.id">
                  <td>{{ role.id }}</td>
                  <td>{{ role.nombre }}</td>
                  <td>{{ role.descripcion || '—' }}</td>
                  <td>{{ role.usuarios_activos_count ?? 0 }}</td>
                  <td class="text-center text-nowrap">
                    <button
                      v-if="puede('modificar')"
                      class="btn btn-sm btn-outline-primary mr-1"
                      title="Editar rol"
                      @click="openEdit(role)"
                    >
                      <i class="fas fa-edit"></i>
                    </button>

                    <button
                      v-if="puede('modificar')"
                      class="btn btn-sm btn-outline-info mr-1"
                      title="Editar matriz de acceso"
                      @click="openPermissions(role)"
                    >
                      <i class="fas fa-key"></i>
                    </button>

                    <button
                      v-if="puede('borrar')"
                      class="btn btn-sm btn-outline-danger"
                      title="Eliminar rol"
                      @click="openDelete(role)"
                    >
                      <i class="fas fa-trash"></i>
                    </button>
                  </td>
                </tr>

                <tr v-if="!roles.length">
                  <td colspan="5" class="text-center text-muted py-4">
                    No existen roles activos.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div v-if="showAdd" class="modal-mask">
        <div class="modal-container">
          <div class="modal-header">
            <h5 class="modal-title">Agregar rol</h5>
            <button class="close" type="button" @click="closeAdd">
              <span>&times;</span>
            </button>
          </div>

          <div class="modal-body">
            <div class="form-group">
              <label>Nombre</label>
              <input
                v-model.trim="newRole.nombre"
                class="form-control"
                maxlength="100"
              />
              <small v-if="errors.nombre" class="text-danger">
                {{ errors.nombre }}
              </small>
            </div>

            <div class="form-group mb-0">
              <label>Descripción</label>
              <textarea
                v-model.trim="newRole.descripcion"
                class="form-control"
                rows="3"
                maxlength="255"
              ></textarea>
              <small v-if="errors.descripcion" class="text-danger">
                {{ errors.descripcion }}
              </small>
            </div>
          </div>

          <div class="modal-footer">
            <button class="btn btn-secondary" @click="closeAdd">
              Cancelar
            </button>
            <button
              class="btn btn-primary"
              :disabled="processing"
              @click="storeRole"
            >
              Guardar
            </button>
          </div>
        </div>
      </div>

      <div v-if="showEdit" class="modal-mask">
        <div class="modal-container">
          <div class="modal-header">
            <h5 class="modal-title">Editar rol</h5>
            <button class="close" type="button" @click="showEdit = false">
              <span>&times;</span>
            </button>
          </div>

          <div class="modal-body">
            <div class="form-group">
              <label>Nombre</label>
              <input
                v-model.trim="editRole.nombre"
                class="form-control"
                maxlength="100"
              />
              <small v-if="errors.nombre" class="text-danger">
                {{ errors.nombre }}
              </small>
            </div>

            <div class="form-group mb-0">
              <label>Descripción</label>
              <textarea
                v-model.trim="editRole.descripcion"
                class="form-control"
                rows="3"
                maxlength="255"
              ></textarea>
            </div>
          </div>

          <div class="modal-footer">
            <button class="btn btn-secondary" @click="showEdit = false">
              Cancelar
            </button>
            <button
              class="btn btn-primary"
              :disabled="processing"
              @click="updateRole"
            >
              Guardar cambios
            </button>
          </div>
        </div>
      </div>

      <div v-if="showPermissions" class="modal-mask">
        <div class="modal-container permissions-modal">
          <div class="modal-header">
            <div>
              <h5 class="modal-title mb-0">Matriz de acceso</h5>
              <small class="text-muted">
                Rol: {{ selectedRole?.nombre }}
              </small>
            </div>
            <button
              class="close"
              type="button"
              @click="showPermissions = false"
            >
              <span>&times;</span>
            </button>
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
                      v-model="matrix[funcionalidad].leer"
                      type="checkbox"
                      @change="onReadChanged(funcionalidad)"
                    />
                  </td>
                  <td class="text-center">
                    <input
                      v-model="matrix[funcionalidad].agregar"
                      type="checkbox"
                      @change="onWriteChanged(funcionalidad)"
                    />
                  </td>
                  <td class="text-center">
                    <input
                      v-model="matrix[funcionalidad].modificar"
                      type="checkbox"
                      @change="onWriteChanged(funcionalidad)"
                    />
                  </td>
                  <td class="text-center">
                    <input
                      v-model="matrix[funcionalidad].borrar"
                      type="checkbox"
                      @change="onWriteChanged(funcionalidad)"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="modal-footer">
            <button
              class="btn btn-secondary"
              @click="showPermissions = false"
            >
              Cancelar
            </button>
            <button
              class="btn btn-primary"
              :disabled="processing"
              @click="updatePermissions"
            >
              <i class="fas fa-save mr-1"></i>
              Guardar matriz
            </button>
          </div>
        </div>
      </div>

      <div v-if="showDelete" class="modal-mask">
        <div class="modal-container">
          <div class="modal-header">
            <h5 class="modal-title">Eliminar rol</h5>
            <button class="close" type="button" @click="showDelete = false">
              <span>&times;</span>
            </button>
          </div>

          <div class="modal-body">
            <p class="mb-0">
              ¿Confirmas eliminar el rol
              <strong>{{ selectedRole?.nombre }}</strong>?
            </p>
            <small class="text-muted">
              No se permitirá eliminarlo si tiene usuarios activos.
            </small>
          </div>

          <div class="modal-footer">
            <button class="btn btn-secondary" @click="showDelete = false">
              Cancelar
            </button>
            <button
              class="btn btn-danger"
              :disabled="processing"
              @click="deleteRole"
            >
              Eliminar
            </button>
          </div>
        </div>
      </div>
    </section>

    <NoPermiso v-else mensaje="No tienes permiso para ver los roles." />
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
