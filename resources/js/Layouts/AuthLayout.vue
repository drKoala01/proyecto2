<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Footer from '@/Components/Footer.vue';

const page = usePage();

const mostrarFooterComun = computed(() => {
  const path = String(page.url || '').split('?')[0];
  return path !== '/';
});
</script>

<template>
  <div class="dc-auth-layout">
    <main class="dc-auth-content">
      <slot />
    </main>

    <Footer
      v-if="mostrarFooterComun"
      simple
    />
  </div>
</template>

<style scoped>
.dc-auth-layout {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
}

.dc-auth-content {
  flex: 1 0 auto;
}
</style>
