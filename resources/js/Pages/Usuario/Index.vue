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
  usuarios: {
    type: Array,
    default: () => [],
  },
  roles: {
    type: Array,
    default: () => [],
  },
});

const page = usePage();

const permisos = computed(
  () => page.props.auth?.privilegios?.Usuario || {},
);

const usuarioAutenticado = computed(
  () => page.props.auth?.user || {},
);

const canRead = computed(
  () => Boolean(permisos.value.leer),
);
const canAdd = computed(
  () => Boolean(permisos.value.agregar),
);
const canEdit = computed(
  () => Boolean(permisos.value.modificar),
);
const canDelete = computed(
  () => Boolean(permisos.value.borrar),
);

const search = ref('');
const showForm = ref(false);
const editando = ref(null);
const userToDelete = ref(null);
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
  id_rol: '',
});

const usuariosFiltrados = computed(() => {
  const termino = search.value
    .trim()
    .toLocaleLowerCase('es');

  if (!termino) {
    return props.usuarios;
  }

  return props.usuarios.filter(usuario => {
    const texto = [
      usuario.id,
      usuario.nombre,
      usuario.apellido,
      usuario.ci,
      usuario.telefono,
      usuario.email,
      usuario.username,
      usuario.rol?.nombre,
    ]
      .filter(
        value =>
          value !== null
          && value !== undefined,
      )
      .join(' ')
      .toLocaleLowerCase('es');

    return texto.includes(termino);
  });
});

const erroresFormulario = computed(() =>
  [...new Set(Object.values(form.errors || {}))],
);

const editandoCuentaPropia = computed(
  () =>
    editando.value
    && Number(editando.value.id)
      === Number(usuarioAutenticado.value.id),
);

function nombreCompleto(usuario) {
  return `${usuario?.nombre || ''} ${usuario?.apellido || ''}`.trim()
    || `Usuario #${usuario?.id}`;
}

function abrirCrear() {
  editando.value = null;
  form.reset();
  form.clearErrors();
  form.id_rol = '';
  showForm.value = true;
}

function abrirEditar(usuario) {
  editando.value = usuario;

  form.nombre = usuario.nombre || '';
  form.apellido = usuario.apellido || '';
  form.ci = usuario.ci || '';
  form.telefono = usuario.telefono || '';
  form.email = usuario.email || '';
  form.direccion = usuario.direccion || '';
  form.username = usuario.username || '';
  form.password = '';
  form.password_confirmation = '';
  form.id_rol = usuario.id_rol || '';

  form.clearErrors();
  showForm.value = true;
}

function cerrarFormulario() {
  if (form.processing) return;

  showForm.value = false;
  editando.value = null;
  form.clearErrors();
}

function tieneFormatoEmail(email) {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
}

function validarFormulario() {
  form.clearErrors();

  if (!form.nombre.trim()) {
    form.setError(
      'nombre',
      'Debe ingresar el nombre del usuario.',
    );
  } else if (form.nombre.trim().length < 2) {
    form.setError(
      'nombre',
      'El nombre debe tener al menos 2 caracteres.',
    );
  }

  if (!form.email.trim()) {
    form.setError(
      'email',
      'Debe ingresar el correo electrónico.',
    );
  } else if (!tieneFormatoEmail(form.email.trim())) {
    form.setError(
      'email',
      'El correo electrónico no tiene un formato válido.',
    );
  }

  if (!form.id_rol) {
    form.setError(
      'id_rol',
      'Debe seleccionar un rol.',
    );
  }

  if (!editando.value && form.password.length < 8) {
    form.setError(
      'password',
      'La contraseña debe tener al menos 8 caracteres.',
    );
  }

  if (
    form.password
    && form.password.length < 8
  ) {
    form.setError(
      'password',
      'La contraseña debe tener al menos 8 caracteres.',
    );
  }

  if (
    form.password
    !== form.password_confirmation
  ) {
    form.setError(
      'password_confirmation',
      'La confirmación de la contraseña no coincide.',
    );
  }

  return Object.keys(form.errors).length === 0;
}

function guardar() {
  if (
    form.processing
    || !validarFormulario()
  ) {
    return;
  }

  form.transform(data => ({
    nombre: data.nombre.trim(),
    apellido: data.apellido.trim() || null,
    ci: data.ci.trim() || null,
    telefono: data.telefono.trim() || null,
    email: data.email.trim().toLowerCase(),
    direccion: data.direccion.trim() || null,
    username:
      data.username.trim().toLowerCase() || null,
    password: data.password || null,
    password_confirmation:
      data.password_confirmation || null,
    id_rol: Number(data.id_rol),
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
    form.put(
      route('usuario.update', editando.value.id),
      options,
    );
  } else {
    form.post(route('usuario.store'), options);
  }
}

function abrirEliminar(usuario) {
  deleteError.value = '';
  userToDelete.value = usuario;
}

function cerrarEliminar() {
  if (deleteProcessing.value) return;

  userToDelete.value = null;
  deleteError.value = '';
}

function eliminarUsuario() {
  if (
    !userToDelete.value
    || deleteProcessing.value
  ) {
    return;
  }

  deleteProcessing.value = true;
  deleteError.value = '';

  router.delete(
    route(
      'usuario.destroy',
      userToDelete.value.id,
    ),
    {
      preserveScroll: true,
      onSuccess: () => {
        userToDelete.value = null;
      },
      onError: errors => {
        deleteError.value =
          errors.usuario
          || 'No se pudo desactivar el usuario.';
      },
      onFinish: () => {
        deleteProcessing.value = false;
      },
    },
  );
}
</script>

<template>
  <Head title="Gestión de usuarios" />

  <AppLayout title="Gestión de usuarios">
    <section v-if="canRead" class="content">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h1 class="card-title mb-0">
          <i class="fas fa-users mr-2"></i>
          <b>GESTIONAR USUARIOS</b>
        </h1>

        <button
          v-if="canAdd"
          type="button"
          class="btn btn-success ml-auto"
          @click="abrirCrear"
        >
          <i class="fa fa-plus"></i>
          &nbsp; Agregar
        </button>
      </div>

      <div class="card mt-3">
        <div class="card-body">
          <div class="row mb-3">
            <div class="col-md-5 ml-auto">
              <label
                for="buscar_usuario"
                class="sr-only"
              >
                Buscar usuario
              </label>

              <div class="input-group">
                <input
                  id="buscar_usuario"
                  v-model="search"
                  type="search"
                  class="form-control"
                  placeholder="Buscar por nombre, CI, correo, teléfono, usuario o rol"
                />

                <div class="input-group-append">
                  <span class="input-group-text">
                    <i class="fas fa-search"></i>
                  </span>
                </div>
              </div>
            </div>
          </div>

          <div
            v-if="page.props.errors?.usuario"
            class="alert alert-danger"
          >
            {{ page.props.errors.usuario }}
          </div>

          <div class="table-responsive">
            <table class="table table-hover table-sm align-middle">
              <thead class="table-light">
                <tr>
                  <th>ID</th>
                  <th>NOMBRE</th>
                  <th>USUARIO</th>
                  <th>EMAIL</th>
                  <th>ROL</th>
                  <th>TELÉFONO</th>
                  <th class="text-center">ACCIONES</th>
                </tr>
              </thead>

              <tbody>
                <tr
                  v-for="usuario in usuariosFiltrados"
                  :key="usuario.id"
                >
                  <td>{{ usuario.id }}</td>
                  <td>{{ nombreCompleto(usuario) }}</td>
                  <td>{{ usuario.username || '—' }}</td>
                  <td>{{ usuario.email }}</td>
                  <td>{{ usuario.rol?.nombre || 'Sin rol' }}</td>
                  <td>{{ usuario.telefono || '—' }}</td>

                  <td class="text-center text-nowrap">
                    <button
                      v-if="canEdit"
                      type="button"
                      class="btn btn-warning btn-sm mr-1"
                      title="Editar usuario"
                      @click="abrirEditar(usuario)"
                    >
                      <i class="fa fa-edit"></i>
                    </button>

                    <button
                      v-if="canDelete"
                      type="button"
                      class="btn btn-danger btn-sm"
                      :disabled="
                        Number(usuario.id)
                        === Number(usuarioAutenticado.id)
                      "
                      :title="
                        Number(usuario.id)
                          === Number(usuarioAutenticado.id)
                          ? 'No puede desactivar su propia cuenta'
                          : 'Desactivar usuario'
                      "
                      @click="abrirEliminar(usuario)"
                    >
                      <i class="fa fa-user-times"></i>
                    </button>
                  </td>
                </tr>

                <tr v-if="!usuariosFiltrados.length">
                  <td
                    colspan="7"
                    class="text-center text-muted py-4"
                  >
                    No se encontraron usuarios.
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
      >
        <div class="modal-container user-modal">
          <div class="modal-header d-flex justify-content-between align-items-center">
            <h5 class="modal-title">
              {{
                editando
                  ? 'Editar usuario'
                  : 'Agregar usuario'
              }}
            </h5>

            <button
              type="button"
              class="btn-close"
              :disabled="form.processing"
              aria-label="Cerrar"
              @click="cerrarFormulario"
            ></button>
          </div>

          <form @submit.prevent="guardar">
            <div class="modal-body">
              <div
                v-if="erroresFormulario.length"
                class="alert alert-danger"
              >
                <strong>
                  Corrija los siguientes datos:
                </strong>

                <ul class="mb-0 mt-2">
                  <li
                    v-for="error in erroresFormulario"
                    :key="error"
                  >
                    {{ error }}
                  </li>
                </ul>
              </div>

              <div class="row">
                <div class="col-md-6 mb-3">
                  <label
                    for="nombre"
                    class="form-label"
                  >
                    Nombre
                    <span class="text-danger">*</span>
                  </label>

                  <input
                    id="nombre"
                    v-model="form.nombre"
                    type="text"
                    class="form-control"
                    :class="{
                      'is-invalid': form.errors.nombre,
                    }"
                    minlength="2"
                    maxlength="100"
                    :disabled="form.processing"
                    required
                  />

                  <div
                    v-if="form.errors.nombre"
                    class="invalid-feedback d-block"
                  >
                    {{ form.errors.nombre }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label
                    for="apellido"
                    class="form-label"
                  >
                    Apellido
                  </label>

                  <input
                    id="apellido"
                    v-model="form.apellido"
                    type="text"
                    class="form-control"
                    :class="{
                      'is-invalid': form.errors.apellido,
                    }"
                    maxlength="100"
                    :disabled="form.processing"
                  />

                  <div
                    v-if="form.errors.apellido"
                    class="invalid-feedback d-block"
                  >
                    {{ form.errors.apellido }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label
                    for="ci"
                    class="form-label"
                  >
                    Documento de identidad
                  </label>

                  <input
                    id="ci"
                    v-model="form.ci"
                    type="text"
                    class="form-control"
                    :class="{
                      'is-invalid': form.errors.ci,
                    }"
                    maxlength="30"
                    :disabled="form.processing"
                  />

                  <div
                    v-if="form.errors.ci"
                    class="invalid-feedback d-block"
                  >
                    {{ form.errors.ci }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label
                    for="telefono"
                    class="form-label"
                  >
                    Teléfono
                  </label>

                  <input
                    id="telefono"
                    v-model="form.telefono"
                    type="tel"
                    class="form-control"
                    :class="{
                      'is-invalid': form.errors.telefono,
                    }"
                    minlength="7"
                    maxlength="20"
                    :disabled="form.processing"
                  />

                  <div
                    v-if="form.errors.telefono"
                    class="invalid-feedback d-block"
                  >
                    {{ form.errors.telefono }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label
                    for="email"
                    class="form-label"
                  >
                    Correo electrónico
                    <span class="text-danger">*</span>
                  </label>

                  <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    class="form-control"
                    :class="{
                      'is-invalid': form.errors.email,
                    }"
                    maxlength="255"
                    autocomplete="email"
                    :disabled="form.processing"
                    required
                  />

                  <div
                    v-if="form.errors.email"
                    class="invalid-feedback d-block"
                  >
                    {{ form.errors.email }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label
                    for="username"
                    class="form-label"
                  >
                    Nombre de usuario
                  </label>

                  <input
                    id="username"
                    v-model="form.username"
                    type="text"
                    class="form-control"
                    :class="{
                      'is-invalid': form.errors.username,
                    }"
                    minlength="3"
                    maxlength="50"
                    pattern="[A-Za-z0-9._-]+"
                    autocomplete="username"
                    placeholder="Se generará desde el correo si queda vacío"
                    :disabled="form.processing"
                  />

                  <div
                    v-if="form.errors.username"
                    class="invalid-feedback d-block"
                  >
                    {{ form.errors.username }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label
                    for="id_rol"
                    class="form-label"
                  >
                    Rol
                    <span class="text-danger">*</span>
                  </label>

                  <select
                    id="id_rol"
                    v-model="form.id_rol"
                    class="form-control"
                    :class="{
                      'is-invalid': form.errors.id_rol,
                    }"
                    :disabled="
                      form.processing
                      || editandoCuentaPropia
                    "
                    required
                  >
                    <option value="">
                      Seleccione un rol
                    </option>

                    <option
                      v-for="rol in roles"
                      :key="rol.id"
                      :value="rol.id"
                    >
                      {{ rol.nombre }}
                    </option>
                  </select>

                  <small
                    v-if="editandoCuentaPropia"
                    class="form-text text-muted"
                  >
                    Por seguridad, no puede cambiar su propio rol.
                  </small>

                  <div
                    v-if="form.errors.id_rol"
                    class="invalid-feedback d-block"
                  >
                    {{ form.errors.id_rol }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label
                    for="direccion"
                    class="form-label"
                  >
                    Dirección
                  </label>

                  <input
                    id="direccion"
                    v-model="form.direccion"
                    type="text"
                    class="form-control"
                    :class="{
                      'is-invalid': form.errors.direccion,
                    }"
                    maxlength="255"
                    :disabled="form.processing"
                  />

                  <div
                    v-if="form.errors.direccion"
                    class="invalid-feedback d-block"
                  >
                    {{ form.errors.direccion }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label
                    for="password"
                    class="form-label"
                  >
                    {{
                      editando
                        ? 'Contraseña nueva'
                        : 'Contraseña'
                    }}
                    <span
                      v-if="!editando"
                      class="text-danger"
                    >
                      *
                    </span>
                  </label>

                  <input
                    id="password"
                    v-model="form.password"
                    type="password"
                    class="form-control"
                    :class="{
                      'is-invalid': form.errors.password,
                    }"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    :required="!editando"
                    :disabled="form.processing"
                  />

                  <small
                    v-if="editando"
                    class="form-text text-muted"
                  >
                    Déjela vacía para conservar la contraseña.
                  </small>

                  <div
                    v-if="form.errors.password"
                    class="invalid-feedback d-block"
                  >
                    {{ form.errors.password }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label
                    for="password_confirmation"
                    class="form-label"
                  >
                    Confirmar contraseña
                    <span
                      v-if="!editando"
                      class="text-danger"
                    >
                      *
                    </span>
                  </label>

                  <input
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    type="password"
                    class="form-control"
                    :class="{
                      'is-invalid':
                        form.errors.password_confirmation,
                    }"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    :required="!editando || Boolean(form.password)"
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

            <div class="modal-footer text-end">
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
                class="btn btn-primary"
                :disabled="form.processing"
              >
                <span
                  v-if="form.processing"
                  class="spinner-border spinner-border-sm mr-1"
                ></span>

                {{
                  editando
                    ? 'Actualizar usuario'
                    : 'Guardar usuario'
                }}
              </button>
            </div>
          </form>
        </div>
      </div>

      <div
        v-if="userToDelete"
        class="modal-mask"
        role="dialog"
        aria-modal="true"
      >
        <div class="modal-container delete-modal text-center">
          <h5>¿Desactivar usuario?</h5>

          <p>
            Se desactivará a
            <strong>
              {{ nombreCompleto(userToDelete) }}
            </strong>.
          </p>

          <div
            v-if="deleteError"
            class="alert alert-danger"
          >
            {{ deleteError }}
          </div>

          <div class="modal-footer text-end">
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
              @click="eliminarUsuario"
            >
              <span
                v-if="deleteProcessing"
                class="spinner-border spinner-border-sm mr-1"
              ></span>

              Desactivar
            </button>
          </div>
        </div>
      </div>
    </section>

    <NoPermiso
      v-else
      mensaje="No tienes permisos para ver los usuarios."
    />
  </AppLayout>
</template>

<style scoped>
.modal-mask {
  position: fixed;
  z-index: 9999;
  inset: 0;
  display: flex;
  align-items: flex-start;
  justify-content: center;
  overflow-y: auto;
  padding: 2rem 0;
  background: rgba(0, 0, 0, 0.45);
}

.modal-container {
  width: min(560px, 94%);
  max-height: calc(100vh - 4rem);
  overflow-y: auto;
  padding: 20px;
  background: white;
  border-radius: 8px;
  box-shadow: 0 10px 35px rgba(0, 0, 0, 0.3);
}

.user-modal {
  width: min(900px, 94%);
}

.delete-modal {
  width: min(440px, 94%);
}
</style>
