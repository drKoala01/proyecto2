<script setup>
defineProps({
  user: {
    type: Object,
    default: () => ({})
  }
})
</script>

<template>
  <div class="card">
    <div class="card-header">
      <h3 class="card-title mb-0">Perfil de usuario</h3>
    </div>
    <div class="card-body">
      <p class="mb-1"><strong>Nombre:</strong> {{ user?.nombre || user?.name || 'Sin nombre registrado' }}</p>
      <p class="mb-1"><strong>Correo:</strong> {{ user?.email || 'Sin correo registrado' }}</p>
      <p class="mb-0"><strong>Teléfono:</strong> {{ user?.telefono || 'Sin teléfono registrado' }}</p>
    </div>
  </div>
</template>
