<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({
  simple: {
    type: Boolean,
    default: false,
  },
});

const page = usePage();

const contador = computed(() => (
  page.props.contadorPagina || {
    nombre: 'Página actual',
    visitas: 0,
  }
));
</script>

<template>
  <footer
    :class="props.simple ? 'dc-public-footer' : 'main-footer'"
  >
    <strong>
      Copyright &copy; 2026 Distribuidora Carla.
    </strong>
    Todos los derechos reservados.

    <div
      :class="props.simple
        ? 'dc-counter'
        : 'float-right d-none d-sm-inline-block'"
    >
      <i class="fas fa-eye mr-1"></i>
      {{ contador.nombre }}:
      <strong>{{ contador.visitas }}</strong>
      visitas
    </div>
  </footer>
</template>

<style scoped>
.dc-public-footer {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  flex-wrap: wrap;
  padding: 1rem 1.5rem;
  background: #ffffff;
  border-top: 1px solid #dee2e6;
  color: #343a40;
}

.dc-counter {
  margin-left: auto;
}

@media (max-width: 576px) {
  .dc-public-footer {
    justify-content: center;
    text-align: center;
  }

  .dc-counter {
    width: 100%;
    margin-left: 0;
  }
}
</style>
