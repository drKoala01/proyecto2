<script setup>
import { computed, ref } from 'vue';
import {
  Head,
  useForm,
} from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  user: {
    type: Object,
    default: () => ({}),
  },
});

const profileForm = useForm({
  nombre: props.user.nombre || '',
  apellido: props.user.apellido || '',
  ci: props.user.ci || '',
  telefono: props.user.telefono || '',
  email: props.user.email || '',
  direccion: props.user.direccion || '',
  username: props.user.username || '',
  current_password: '',
  password: '',
  password_confirmation: '',
});

const deleteForm = useForm({
  password: '',
});

const showDelete = ref(false);

const profileErrors = computed(() =>
  [
    ...new Set(
      Object.values(profileForm.errors || {}),
    ),
  ],
);

function validarPerfil() {
  profileForm.clearErrors();

  if (!profileForm.nombre.trim()) {
    profileForm.setError(
      'nombre',
      'Debe ingresar su nombre.',
    );
  } else if (
    profileForm.nombre.trim().length < 2
  ) {
    profileForm.setError(
      'nombre',
      'El nombre debe tener al menos 2 caracteres.',
    );
  }

  if (!profileForm.email.trim()) {
    profileForm.setError(
      'email',
      'Debe ingresar su correo electrónico.',
    );
  } else if (
    !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(
      profileForm.email.trim(),
    )
  ) {
    profileForm.setError(
      'email',
      'El correo electrónico no tiene un formato válido.',
    );
  }

  if (
    profileForm.password
    && profileForm.password.length < 8
  ) {
    profileForm.setError(
      'password',
      'La contraseña nueva debe tener al menos 8 caracteres.',
    );
  }

  if (
    profileForm.password
    && !profileForm.current_password
  ) {
    profileForm.setError(
      'current_password',
      'Debe ingresar su contraseña actual para establecer una contraseña nueva.',
    );
  }

  if (
    profileForm.password
    !== profileForm.password_confirmation
  ) {
    profileForm.setError(
      'password_confirmation',
      'La confirmación de la contraseña nueva no coincide.',
    );
  }

  return (
    Object.keys(profileForm.errors).length === 0
  );
}

function actualizarPerfil() {
  if (
    profileForm.processing
    || !validarPerfil()
  ) {
    return;
  }

  profileForm
    .transform(data => ({
      nombre: data.nombre.trim(),
      apellido: data.apellido.trim() || null,
      ci: data.ci.trim() || null,
      telefono: data.telefono.trim() || null,
      email: data.email.trim().toLowerCase(),
      direccion: data.direccion.trim() || null,
      username:
        data.username.trim().toLowerCase() || null,
      current_password:
        data.current_password || null,
      password: data.password || null,
      password_confirmation:
        data.password_confirmation || null,
    }))
    .patch(route('profile.update'), {
      preserveScroll: true,
      onSuccess: () => {
        profileForm.current_password = '';
        profileForm.password = '';
        profileForm.password_confirmation = '';
      },
    });
}

function abrirEliminar() {
  deleteForm.reset();
  deleteForm.clearErrors();
  showDelete.value = true;
}

function cerrarEliminar() {
  if (deleteForm.processing) return;

  showDelete.value = false;
  deleteForm.reset();
  deleteForm.clearErrors();
}

function eliminarCuenta() {
  if (deleteForm.processing) return;

  deleteForm.delete(route('profile.destroy'), {
    preserveScroll: true,
    errorBag: 'userDeletion',
    onSuccess: () => {
      showDelete.value = false;
    },
  });
}
</script>

<template>
  <Head title="Perfil de usuario" />

  <AppLayout title="Perfil de usuario">
    <section class="content">
      <div class="container-fluid">
        <div class="card card-outline card-primary">
          <div class="card-header">
            <h1 class="card-title mb-0">
              <i class="fas fa-user-circle mr-2"></i>
              <strong>Perfil de usuario</strong>
            </h1>
          </div>

          <form @submit.prevent="actualizarPerfil">
            <div class="card-body">
              <div class="alert alert-info">
                <strong>Rol actual:</strong>
                {{ user.rol?.nombre || 'Sin rol asignado' }}
              </div>

              <div
                v-if="profileErrors.length"
                class="alert alert-danger"
              >
                <strong>
                  Corrija los siguientes datos:
                </strong>

                <ul class="mb-0 mt-2">
                  <li
                    v-for="error in profileErrors"
                    :key="error"
                  >
                    {{ error }}
                  </li>
                </ul>
              </div>

              <h5 class="border-bottom pb-2 mb-3">
                Información personal
              </h5>

              <div class="row">
                <div class="col-md-6 mb-3">
                  <label for="profile_nombre">
                    Nombre
                    <span class="text-danger">*</span>
                  </label>

                  <input
                    id="profile_nombre"
                    v-model="profileForm.nombre"
                    type="text"
                    class="form-control"
                    :class="{
                      'is-invalid':
                        profileForm.errors.nombre,
                    }"
                    minlength="2"
                    maxlength="100"
                    :disabled="profileForm.processing"
                    required
                  />

                  <div
                    v-if="profileForm.errors.nombre"
                    class="invalid-feedback d-block"
                  >
                    {{ profileForm.errors.nombre }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label for="profile_apellido">
                    Apellido
                  </label>

                  <input
                    id="profile_apellido"
                    v-model="profileForm.apellido"
                    type="text"
                    class="form-control"
                    :class="{
                      'is-invalid':
                        profileForm.errors.apellido,
                    }"
                    maxlength="100"
                    :disabled="profileForm.processing"
                  />

                  <div
                    v-if="profileForm.errors.apellido"
                    class="invalid-feedback d-block"
                  >
                    {{ profileForm.errors.apellido }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label for="profile_ci">
                    Documento de identidad
                  </label>

                  <input
                    id="profile_ci"
                    v-model="profileForm.ci"
                    type="text"
                    class="form-control"
                    :class="{
                      'is-invalid':
                        profileForm.errors.ci,
                    }"
                    maxlength="30"
                    :disabled="profileForm.processing"
                  />

                  <div
                    v-if="profileForm.errors.ci"
                    class="invalid-feedback d-block"
                  >
                    {{ profileForm.errors.ci }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label for="profile_telefono">
                    Teléfono
                  </label>

                  <input
                    id="profile_telefono"
                    v-model="profileForm.telefono"
                    type="tel"
                    class="form-control"
                    :class="{
                      'is-invalid':
                        profileForm.errors.telefono,
                    }"
                    minlength="7"
                    maxlength="20"
                    :disabled="profileForm.processing"
                  />

                  <div
                    v-if="profileForm.errors.telefono"
                    class="invalid-feedback d-block"
                  >
                    {{ profileForm.errors.telefono }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label for="profile_email">
                    Correo electrónico
                    <span class="text-danger">*</span>
                  </label>

                  <input
                    id="profile_email"
                    v-model="profileForm.email"
                    type="email"
                    class="form-control"
                    :class="{
                      'is-invalid':
                        profileForm.errors.email,
                    }"
                    maxlength="255"
                    autocomplete="email"
                    :disabled="profileForm.processing"
                    required
                  />

                  <div
                    v-if="profileForm.errors.email"
                    class="invalid-feedback d-block"
                  >
                    {{ profileForm.errors.email }}
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label for="profile_username">
                    Nombre de usuario
                  </label>

                  <input
                    id="profile_username"
                    v-model="profileForm.username"
                    type="text"
                    class="form-control"
                    :class="{
                      'is-invalid':
                        profileForm.errors.username,
                    }"
                    minlength="3"
                    maxlength="50"
                    pattern="[A-Za-z0-9._\-]+"
                    autocomplete="username"
                    :disabled="profileForm.processing"
                  />

                  <div
                    v-if="profileForm.errors.username"
                    class="invalid-feedback d-block"
                  >
                    {{ profileForm.errors.username }}
                  </div>
                </div>

                <div class="col-12 mb-3">
                  <label for="profile_direccion">
                    Dirección
                  </label>

                  <input
                    id="profile_direccion"
                    v-model="profileForm.direccion"
                    type="text"
                    class="form-control"
                    :class="{
                      'is-invalid':
                        profileForm.errors.direccion,
                    }"
                    maxlength="255"
                    :disabled="profileForm.processing"
                  />

                  <div
                    v-if="profileForm.errors.direccion"
                    class="invalid-feedback d-block"
                  >
                    {{ profileForm.errors.direccion }}
                  </div>
                </div>
              </div>

              <h5 class="border-bottom pb-2 mt-3 mb-3">
                Cambiar contraseña
              </h5>

              <p class="text-muted">
                Deje estos campos vacíos para conservar su contraseña actual.
              </p>

              <div class="row">
                <div class="col-md-4 mb-3">
                  <label for="current_password">
                    Contraseña actual
                  </label>

                  <input
                    id="current_password"
                    v-model="profileForm.current_password"
                    type="password"
                    class="form-control"
                    :class="{
                      'is-invalid':
                        profileForm.errors.current_password,
                    }"
                    autocomplete="current-password"
                    maxlength="72"
                    :disabled="profileForm.processing"
                  />

                  <div
                    v-if="
                      profileForm.errors.current_password
                    "
                    class="invalid-feedback d-block"
                  >
                    {{
                      profileForm.errors.current_password
                    }}
                  </div>
                </div>

                <div class="col-md-4 mb-3">
                  <label for="new_password">
                    Contraseña nueva
                  </label>

                  <input
                    id="new_password"
                    v-model="profileForm.password"
                    type="password"
                    class="form-control"
                    :class="{
                      'is-invalid':
                        profileForm.errors.password,
                    }"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    :disabled="profileForm.processing"
                  />

                  <div
                    v-if="profileForm.errors.password"
                    class="invalid-feedback d-block"
                  >
                    {{ profileForm.errors.password }}
                  </div>
                </div>

                <div class="col-md-4 mb-3">
                  <label for="new_password_confirmation">
                    Confirmar contraseña nueva
                  </label>

                  <input
                    id="new_password_confirmation"
                    v-model="
                      profileForm.password_confirmation
                    "
                    type="password"
                    class="form-control"
                    :class="{
                      'is-invalid':
                        profileForm.errors
                          .password_confirmation,
                    }"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    :disabled="profileForm.processing"
                  />

                  <div
                    v-if="
                      profileForm.errors
                        .password_confirmation
                    "
                    class="invalid-feedback d-block"
                  >
                    {{
                      profileForm.errors
                        .password_confirmation
                    }}
                  </div>
                </div>
              </div>
            </div>

            <div class="card-footer d-flex justify-content-between">
              <button
                type="button"
                class="btn btn-outline-danger"
                :disabled="profileForm.processing"
                @click="abrirEliminar"
              >
                <i class="fas fa-user-times mr-1"></i>
                Desactivar mi cuenta
              </button>

              <button
                type="submit"
                class="btn btn-primary"
                :disabled="profileForm.processing"
              >
                <span
                  v-if="profileForm.processing"
                  class="spinner-border spinner-border-sm mr-1"
                ></span>

                <i
                  v-else
                  class="fas fa-save mr-1"
                ></i>

                Guardar cambios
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
        <div class="modal-container">
          <div class="modal-header d-flex justify-content-between align-items-center">
            <h5 class="modal-title">
              Desactivar mi cuenta
            </h5>

            <button
              type="button"
              class="btn-close"
              :disabled="deleteForm.processing"
              aria-label="Cerrar"
              @click="cerrarEliminar"
            ></button>
          </div>

          <form @submit.prevent="eliminarCuenta">
            <div class="modal-body">
              <div class="alert alert-warning">
                La cuenta dejará de tener acceso al sistema.
                Los registros históricos relacionados no se eliminarán.
              </div>

              <label for="delete_password">
                Contraseña actual
                <span class="text-danger">*</span>
              </label>

              <input
                id="delete_password"
                v-model="deleteForm.password"
                type="password"
                class="form-control"
                :class="{
                  'is-invalid':
                    deleteForm.errors.password,
                }"
                autocomplete="current-password"
                maxlength="72"
                :disabled="deleteForm.processing"
                required
              />

              <div
                v-if="deleteForm.errors.password"
                class="invalid-feedback d-block"
              >
                {{ deleteForm.errors.password }}
              </div>
            </div>

            <div class="modal-footer">
              <button
                type="button"
                class="btn btn-secondary"
                :disabled="deleteForm.processing"
                @click="cerrarEliminar"
              >
                Cancelar
              </button>

              <button
                type="submit"
                class="btn btn-danger"
                :disabled="deleteForm.processing"
              >
                <span
                  v-if="deleteForm.processing"
                  class="spinner-border spinner-border-sm mr-1"
                ></span>

                Confirmar desactivación
              </button>
            </div>
          </form>
        </div>
      </div>
    </section>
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
  width: min(520px, 100%);
  max-height: 92vh;
  overflow-y: auto;
  background: white;
  border-radius: 8px;
  box-shadow: 0 10px 35px rgba(0, 0, 0, 0.3);
}
</style>
