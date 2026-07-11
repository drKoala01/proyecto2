<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';

const form = useForm({
  email: '',
  password: '',
  remember: false,
});

function iniciarSesion() {
  form.clearErrors();

  form.post(route('login'), {
    preserveScroll: true,
    onFinish: () => form.reset('password'),
  });
}
</script>

<template>
  <Head title="Iniciar sesión" />

  <AuthLayout>
    <main
      class="login-section d-flex justify-content-center align-items-center"
      aria-labelledby="login-title"
    >
      <div class="container">
        <div class="row justify-content-center">
          <div class="col-12 col-sm-10 col-md-7 col-lg-5 col-xl-4">
            <section class="card login-card p-4">
              <div class="text-center mb-3">
                <Link
                  href="/"
                  class="login-brand"
                  aria-label="Volver a la página principal"
                >
                  <i
                    class="fas fa-truck text-warning mr-2"
                    aria-hidden="true"
                  ></i>
                  Distribuidora Carla
                </Link>
              </div>

              <header class="login-header mb-3">
                <h1
                  id="login-title"
                  class="h4 font-weight-bold mb-2"
                >
                  Iniciar sesión
                </h1>

                <p class="text-muted mb-0">
                  Ingrese sus credenciales para acceder al sistema.
                </p>
              </header>

              <div
                v-if="form.hasErrors"
                class="alert alert-danger"
                role="alert"
                aria-live="assertive"
              >
                Revise los datos marcados e intente nuevamente.
              </div>

              <form
                novalidate
                @submit.prevent="iniciarSesion"
              >
                <div class="form-group">
                  <label for="email">
                    Correo electrónico
                  </label>

                  <input
                    id="email"
                    v-model.trim="form.email"
                    type="email"
                    class="form-control"
                    :class="{ 'is-invalid': form.errors.email }"
                    placeholder="nombre@ejemplo.com"
                    autocomplete="username"
                    inputmode="email"
                    required
                    autofocus
                    :disabled="form.processing"
                    :aria-invalid="Boolean(form.errors.email)"
                    aria-describedby="email-error"
                  >

                  <div
                    v-if="form.errors.email"
                    id="email-error"
                    class="invalid-feedback"
                  >
                    {{ form.errors.email }}
                  </div>
                </div>

                <div class="form-group">
                  <label for="password">
                    Contraseña
                  </label>

                  <input
                    id="password"
                    v-model="form.password"
                    type="password"
                    class="form-control"
                    :class="{ 'is-invalid': form.errors.password }"
                    autocomplete="current-password"
                    required
                    :disabled="form.processing"
                    :aria-invalid="Boolean(form.errors.password)"
                    aria-describedby="password-error"
                  >

                  <div
                    v-if="form.errors.password"
                    id="password-error"
                    class="invalid-feedback"
                  >
                    {{ form.errors.password }}
                  </div>
                </div>

                <div class="custom-control custom-checkbox mb-3">
                  <input
                    id="remember"
                    v-model="form.remember"
                    type="checkbox"
                    class="custom-control-input"
                    :disabled="form.processing"
                  >

                  <label
                    class="custom-control-label"
                    for="remember"
                  >
                    Mantener sesión iniciada
                  </label>
                </div>

                <button
                  type="submit"
                  class="btn btn-warning btn-block"
                  :disabled="form.processing"
                >
                  <span
                    v-if="form.processing"
                    class="spinner-border spinner-border-sm mr-2"
                    role="status"
                    aria-hidden="true"
                  ></span>

                  {{
                    form.processing
                      ? 'Ingresando...'
                      : 'Ingresar'
                  }}
                </button>

                <div class="text-center mt-4">
                  <Link
                    href="/"
                    class="text-muted"
                  >
                    <i
                      class="fas fa-arrow-left mr-1"
                      aria-hidden="true"
                    ></i>
                    Volver a la página principal
                  </Link>
                </div>
              </form>
            </section>
          </div>
        </div>
      </div>
    </main>
  </AuthLayout>
</template>

<style scoped>
.login-section {
  min-height: calc(100vh - 74px);
  padding: 3rem 0;
  background:
    linear-gradient(
      135deg,
      rgba(25, 34, 45, 0.96),
      rgba(38, 50, 56, 0.90)
    );
}

.login-card {
  border: 0;
  border-radius: 1rem;
  box-shadow: 0 1.25rem 3rem rgba(0, 0, 0, 0.22);
}

.login-brand {
  color: #1f2937;
  font-size: 1.1rem;
  font-weight: 700;
  text-decoration: none;
  text-transform: uppercase;
  letter-spacing: 0.02em;
}

.login-brand:hover {
  color: #0f766e;
  text-decoration: none;
}

.login-header {
  text-align: center;
}
</style>
