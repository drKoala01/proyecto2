<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
  mensaje: {
    type: String,
    default: 'No tienes autorización para acceder a este recurso.',
  },
});

function volver() {
  window.history.back();
}
</script>

<template>
  <Head title="Acceso denegado" />

  <AppLayout>
    <section class="content">
      <div class="container-fluid py-5">
        <div class="card card-outline card-danger mx-auto access-card">
          <div class="card-body text-center py-5">
            <i class="fas fa-user-lock fa-5x text-danger mb-4"></i>
            <h1 class="h3">Acceso denegado</h1>
            <p class="text-muted mb-4">{{ props.mensaje }}</p>

            <button class="btn btn-secondary mr-2" @click="volver">
              <i class="fas fa-arrow-left mr-1"></i>
              Volver
            </button>

            <Link :href="route('profile.edit')" class="btn btn-primary">
              <i class="fas fa-user mr-1"></i>
              Mi perfil
            </Link>
          </div>
        </div>
      </div>
    </section>
  </AppLayout>
</template>

<style scoped>
.access-card {
  max-width: 620px;
}
</style>
