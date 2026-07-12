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
  clientes: {
    type: Array,
    default: () => [],
  },
  esAdministrador: {
    type: Boolean,
    default: false,
  },
});

const page = usePage();
const permisos = computed(
  () => page.props.auth?.privilegios?.RegistroCliente || {},
);

const canRead = computed(() => Boolean(permisos.value.leer));
const canAdd = computed(() => Boolean(permisos.value.agregar));
const canEdit = computed(() => Boolean(permisos.value.modificar));
const canDelete = computed(() => Boolean(permisos.value.borrar));

const search = ref('');
const showForm = ref(false);
const editando = ref(null);
const clienteToDelete = ref(null);
const deleteProcessing = ref(false);
const deleteError = ref('');

const form = useForm({
  nombre: '',
  apellido: '',
  ci: '',
  telefono: '',
  email: '',
  direccion: '',
  username: '',
  password: '',
  password_confirmation: '',
});

const clientesFiltrados = computed(() => {
  const termino = search.value.trim().toLocaleLowerCase('es');

  if (!termino) return props.clientes;

  return props.clientes.filter(cliente => {
    const texto = [
      cliente.id,
      cliente.nombre,
      cliente.apellido,
      cliente.ci,
      cliente.telefono,
      cliente.email,
      cliente.username,
      cliente.direccion,
      cliente.creador?.nombre,
      cliente.creador?.apellido,
      cliente.creador?.email,
    ]
      .filter(value => value !== null && value !== undefined)
      .join(' ')
      .toLocaleLowerCase('es');

    return texto.includes(termino);
  });
});

const erroresFormulario = computed(() =>
  [...new Set(Object.values(form.errors || {}))],
);

function nombreCompleto(usuario) {
  return `${usuario?.nombre || ''} ${usuario?.apellido || ''}`.trim()
    || `Cliente #${usuario?.id}`;
}

function abrirCrear() {
  editando.value = null;
  form.reset();
  form.clearErrors();
  showForm.value = true;
}

function abrirEditar(cliente) {
  editando.value = cliente;
  form.nombre = cliente.nombre || '';
  form.apellido = cliente.apellido || '';
  form.ci = cliente.ci || '';
  form.telefono = cliente.telefono || '';
  form.email = cliente.email || '';
  form.direccion = cliente.direccion || '';
  form.username = cliente.username || '';
  form.password = '';
  form.password_confirmation = '';
  form.clearErrors();
  showForm.value = true;
}

function cerrarFormulario() {
  if (form.processing) return;
  showForm.value = false;
  editando.value = null;
  form.clearErrors();
}

function validarFormulario() {
  form.clearErrors();

  if (!form.nombre.trim()) {
    form.setError('nombre', 'Debe ingresar el nombre del cliente.');
  } else if (form.nombre.trim().length < 2) {
    form.setError('nombre', 'El nombre debe tener al menos 2 caracteres.');
  }

  if (!form.email.trim()) {
    form.setError('email', 'Debe ingresar el correo electrónico.');
  } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim())) {
    form.setError('email', 'El correo electrónico no tiene un formato válido.');
  }

  if (!editando.value && form.password.length < 8) {
    form.setError('password', 'La contraseña debe tener al menos 8 caracteres.');
  }

  if (form.password && form.password.length < 8) {
    form.setError('password', 'La contraseña debe tener al menos 8 caracteres.');
  }

  if (form.password !== form.password_confirmation) {
    form.setError(
      'password_confirmation',
      'La confirmación de la contraseña no coincide.',
    );
  }

  return Object.keys(form.errors).length === 0;
}

function guardar() {
  if (form.processing || !validarFormulario()) return;

  form.transform(data => ({
    nombre: data.nombre.trim(),
    apellido: data.apellido.trim() || null,
    ci: data.ci.trim() || null,
    telefono: data.telefono.trim() || null,
    email: data.email.trim().toLowerCase(),
    direccion: data.direccion.trim() || null,
    username: data.username.trim().toLowerCase() || null,
    password: data.password || null,
    password_confirmation: data.password_confirmation || null,
  }));

  const options = {
    preserveScroll: true,
    onSuccess: () => {
      showForm.value = false;
      editando.value = null;
      form.reset();
    },
  };

  if (editando.value) {
    form.put(route('cliente.update', editando.value.id), options);
  } else {
    form.post(route('cliente.store'), options);
  }
}

function abrirEliminar(cliente) {
  deleteError.value = '';
  clienteToDelete.value = cliente;
}

function cerrarEliminar() {
  if (deleteProcessing.value) return;
  clienteToDelete.value = null;
  deleteError.value = '';
}

function eliminarCliente() {
  if (!clienteToDelete.value || deleteProcessing.value) return;

  deleteProcessing.value = true;
  deleteError.value = '';

  router.delete(
    route('cliente.destroy', clienteToDelete.value.id),
    {
      preserveScroll: true,
      onSuccess: () => {
        clienteToDelete.value = null;
      },
      onError: errors => {
        deleteError.value = errors.cliente
          || 'No se pudo desactivar el cliente.';
      },
      onFinish: () => {
        deleteProcessing.value = false;
      },
    },
  );
}
</script>

<template>
  <Head title="Registro de clientes" />

  <AppLayout>
    <section v-if="canRead" class="content">
      <div class="card-header d-flex justify-content-between align-items-center">
        <div>
          <h1 class="card-title mb-0">
            <i class="fas fa-user-plus mr-2"></i>
            <b>REGISTRO DE CLIENTES</b>
          </h1>
          <small class="text-muted d-block mt-1">
            <template v-if="esAdministrador">
              Administración de todos los clientes y sus registradores.
            </template>
            <template v-else>
              Solo se muestran los clientes registrados por su cuenta.
            </template>
          </small>
        </div>

        <button
          v-if="canAdd"
          type="button"
          class="btn btn-success ml-auto"
          @click="abrirCrear"
        >
          <i class="fas fa-user-plus"></i>
          &nbsp; Registrar cliente
        </button>
      </div>

      <div class="card mt-3">
        <div class="card-body">
          <div class="row mb-3">
            <div class="col-md-6 ml-auto">
              <label for="buscar_cliente" class="sr-only">
                Buscar cliente
              </label>
              <div class="input-group">
                <input
                  id="buscar_cliente"
                  v-model="search"
                  type="search"
                  class="form-control"
                  placeholder="Buscar por nombre, CI, correo, teléfono, usuario o registrador"
                />
                <div class="input-group-append">
                  <span class="input-group-text">
                    <i class="fas fa-search"></i>
                  </span>
                </div>
              </div>
            </div>
          </div>

          <div class="table-responsive">
            <table class="table table-hover table-sm align-middle">
              <thead class="table-light">
                <tr>
                  <th>ID</th>
                  <th>CLIENTE</th>
                  <th>CI/NIT</th>
                  <th>USUARIO</th>
                  <th>EMAIL</th>
                  <th>TELÉFONO</th>
                  <th v-if="esAdministrador">REGISTRADO POR</th>
                  <th class="text-center">ACCIONES</th>
                </tr>
              </thead>

              <tbody>
                <tr
                  v-for="cliente in clientesFiltrados"
                  :key="cliente.id"
                >
                  <td>{{ cliente.id }}</td>
                  <td>{{ nombreCompleto(cliente) }}</td>
                  <td>{{ cliente.ci || '—' }}</td>
                  <td>{{ cliente.username || '—' }}</td>
                  <td>{{ cliente.email }}</td>
                  <td>{{ cliente.telefono || '—' }}</td>
                  <td v-if="esAdministrador">
                    <template v-if="cliente.creador">
                      {{ nombreCompleto(cliente.creador) }}
                      <small class="d-block text-muted">
                        {{ cliente.creador.email }}
                      </small>
                    </template>
                    <span v-else class="text-muted">
                      Cliente anterior / sin asignar
                    </span>
                  </td>
                  <td class="text-center text-nowrap">
                    <button
                      v-if="canEdit"
                      type="button"
                      class="btn btn-warning btn-sm mr-1"
                      title="Editar cliente"
                      @click="abrirEditar(cliente)"
                    >
                      <i class="fas fa-edit"></i>
                    </button>

                    <button
                      v-if="canDelete"
                      type="button"
                      class="btn btn-danger btn-sm"
                      title="Desactivar cliente"
                      @click="abrirEliminar(cliente)"
                    >
                      <i class="fas fa-user-times"></i>
                    </button>
                  </td>
                </tr>

                <tr v-if="!clientesFiltrados.length">
                  <td
                    :colspan="esAdministrador ? 8 : 7"
                    class="text-center text-muted py-4"
                  >
                    No se encontraron clientes registrados.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div
        v-if="showForm"
        class="modal-mask"
        role="dialog"
        aria-modal="true"
        aria-labelledby="cliente-modal-title"
        @click.self="cerrarFormulario"
      >
        <div class="modal-container cliente-modal">
          <div class="modal-header d-flex justify-content-between align-items-center">
            <h5 id="cliente-modal-title" class="modal-title">
              {{ editando ? 'Editar cliente' : 'Registrar cliente' }}
            </h5>
            <button
              type="button"
              class="close"
              :disabled="form.processing"
              aria-label="Cerrar"
              @click="cerrarFormulario"
            >
              <span aria-hidden="true">&times;</span>
            </button>
          </div>

          <form @submit.prevent="guardar">
            <div class="modal-body">
              <div v-if="erroresFormulario.length" class="alert alert-danger">
                <strong>Corrija los siguientes datos:</strong>
                <ul class="mb-0 mt-2">
                  <li v-for="error in erroresFormulario" :key="error">
                    {{ error }}
                  </li>
                </ul>
              </div>

              <div class="alert alert-info py-2">
                <i class="fas fa-shield-alt mr-1"></i>
                El sistema asignará automáticamente el rol
                <strong>Cliente</strong>. Este formulario no permite elegir
                otro rol.
              </div>

              <div class="row">
                <div class="col-md-6 mb-3">
                  <label for="cliente_nombre">
                    Nombre <span class="text-danger">*</span>
                  </label>
                  <input
                    id="cliente_nombre"
                    v-model="form.nombre"
                    type="text"
                    class="form-control"
                    :class="{ 'is-invalid': form.errors.nombre }"
                    minlength="2"
                    maxlength="100"
                    :disabled="form.processing"
                    required
                  />
                  <div v-if="form.errors.nombre" class="invalid-feedback d-block">
                    {{ form.errors.nombre }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label for="cliente_apellido">Apellido</label>
                  <input
                    id="cliente_apellido"
                    v-model="form.apellido"
                    type="text"
                    class="form-control"
                    maxlength="100"
                    :disabled="form.processing"
                  />
                </div>

                <div class="col-md-6 mb-3">
                  <label for="cliente_ci">CI/NIT</label>
                  <input
                    id="cliente_ci"
                    v-model="form.ci"
                    type="text"
                    class="form-control"
                    :class="{ 'is-invalid': form.errors.ci }"
                    maxlength="30"
                    :disabled="form.processing"
                  />
                  <div v-if="form.errors.ci" class="invalid-feedback d-block">
                    {{ form.errors.ci }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label for="cliente_telefono">Teléfono</label>
                  <input
                    id="cliente_telefono"
                    v-model="form.telefono"
                    type="text"
                    class="form-control"
                    :class="{ 'is-invalid': form.errors.telefono }"
                    maxlength="20"
                    :disabled="form.processing"
                  />
                  <div v-if="form.errors.telefono" class="invalid-feedback d-block">
                    {{ form.errors.telefono }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label for="cliente_email">
                    Correo electrónico <span class="text-danger">*</span>
                  </label>
                  <input
                    id="cliente_email"
                    v-model="form.email"
                    type="email"
                    class="form-control"
                    :class="{ 'is-invalid': form.errors.email }"
                    maxlength="255"
                    autocomplete="email"
                    :disabled="form.processing"
                    required
                  />
                  <div v-if="form.errors.email" class="invalid-feedback d-block">
                    {{ form.errors.email }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label for="cliente_username">Nombre de usuario</label>
                  <input
                    id="cliente_username"
                    v-model="form.username"
                    type="text"
                    class="form-control"
                    :class="{ 'is-invalid': form.errors.username }"
                    maxlength="50"
                    autocomplete="username"
                    :disabled="form.processing"
                    placeholder="Se genera desde el correo si se deja vacío"
                  />
                  <div v-if="form.errors.username" class="invalid-feedback d-block">
                    {{ form.errors.username }}
                  </div>
                </div>

                <div class="col-12 mb-3">
                  <label for="cliente_direccion">Dirección</label>
                  <input
                    id="cliente_direccion"
                    v-model="form.direccion"
                    type="text"
                    class="form-control"
                    maxlength="255"
                    :disabled="form.processing"
                  />
                </div>

                <div class="col-md-6 mb-3">
                  <label for="cliente_password">
                    Contraseña
                    <span v-if="!editando" class="text-danger">*</span>
                  </label>
                  <input
                    id="cliente_password"
                    v-model="form.password"
                    type="password"
                    class="form-control"
                    :class="{ 'is-invalid': form.errors.password }"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    :required="!editando"
                    :disabled="form.processing"
                  />
                  <small v-if="editando" class="form-text text-muted">
                    Déjela vacía para conservar la contraseña actual.
                  </small>
                  <div v-if="form.errors.password" class="invalid-feedback d-block">
                    {{ form.errors.password }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label for="cliente_password_confirmation">
                    Confirmar contraseña
                    <span v-if="!editando" class="text-danger">*</span>
                  </label>
                  <input
                    id="cliente_password_confirmation"
                    v-model="form.password_confirmation"
                    type="password"
                    class="form-control"
                    :class="{ 'is-invalid': form.errors.password_confirmation }"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    :required="!editando"
                    :disabled="form.processing"
                  />
                  <div
                    v-if="form.errors.password_confirmation"
                    class="invalid-feedback d-block"
                  >
                    {{ form.errors.password_confirmation }}
                  </div>
                </div>
              </div>
            </div>

            <div class="modal-footer">
              <button
                type="button"
                class="btn btn-secondary"
                :disabled="form.processing"
                @click="cerrarFormulario"
              >
                Cancelar
              </button>
              <button
                type="submit"
                class="btn btn-success"
                :disabled="form.processing"
              >
                <i
                  class="fas mr-1"
                  :class="form.processing ? 'fa-spinner fa-spin' : 'fa-save'"
                ></i>
                {{ editando ? 'Guardar cambios' : 'Registrar cliente' }}
              </button>
            </div>
          </form>
        </div>
      </div>

      <div
        v-if="clienteToDelete"
        class="modal-mask"
        role="dialog"
        aria-modal="true"
        aria-labelledby="delete-cliente-title"
        @click.self="cerrarEliminar"
      >
        <div class="modal-container delete-modal">
          <div class="modal-header">
            <h5 id="delete-cliente-title" class="modal-title">
              Desactivar cliente
            </h5>
            <button
              type="button"
              class="close"
              :disabled="deleteProcessing"
              aria-label="Cerrar"
              @click="cerrarEliminar"
            >
              <span aria-hidden="true">&times;</span>
            </button>
          </div>
          <div class="modal-body">
            <div v-if="deleteError" class="alert alert-danger">
              {{ deleteError }}
            </div>
            <p>
              ¿Confirma que desea desactivar a
              <strong>{{ nombreCompleto(clienteToDelete) }}</strong>?
            </p>
            <p class="text-muted mb-0">
              Sus pedidos históricos se conservarán. El cliente dejará de
              aparecer como opción activa para nuevos pedidos.
            </p>
          </div>
          <div class="modal-footer">
            <button
              type="button"
              class="btn btn-secondary"
              :disabled="deleteProcessing"
              @click="cerrarEliminar"
            >
              Cancelar
            </button>
            <button
              type="button"
              class="btn btn-danger"
              :disabled="deleteProcessing"
              @click="eliminarCliente"
            >
              <i
                class="fas mr-1"
                :class="deleteProcessing ? 'fa-spinner fa-spin' : 'fa-user-times'"
              ></i>
              Desactivar
            </button>
          </div>
        </div>
      </div>
    </section>

    <NoPermiso v-else />
  </AppLayout>
</template>

<style scoped>
.modal-mask {
  position: fixed;
  z-index: 2050;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  background: rgba(0, 0, 0, 0.55);
  overflow-y: auto;
}

.modal-container {
  width: 100%;
  max-height: calc(100vh - 2rem);
  overflow-y: auto;
  background: var(--dc-surface, #fff);
  color: var(--dc-text, #212529);
  border: 1px solid var(--dc-border, #dee2e6);
  border-radius: 0.35rem;
  box-shadow: 0 1rem 3rem rgba(0, 0, 0, 0.35);
}

.cliente-modal {
  max-width: 920px;
}

.delete-modal {
  max-width: 520px;
}

.table td,
.table th {
  vertical-align: middle;
}
</style>
