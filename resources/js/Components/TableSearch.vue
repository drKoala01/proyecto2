<script setup>
import { computed } from 'vue';

const props = defineProps({
  modelValue: {
    type: String,
    default: '',
  },
  inputId: {
    type: String,
    default: 'buscar-registros',
  },
  placeholder: {
    type: String,
    default: 'Buscar en este listado',
  },
  total: {
    type: Number,
    default: 0,
  },
  filtered: {
    type: Number,
    default: 0,
  },
  itemLabel: {
    type: String,
    default: 'registro(s)',
  },
});

const emit = defineEmits(['update:modelValue']);

const active = computed(() =>
  String(props.modelValue || '').trim().length > 0,
);

function updateValue(event) {
  emit('update:modelValue', event.target.value);
}

function clear() {
  emit('update:modelValue', '');
}
</script>

<template>
  <div class="row align-items-center mb-3 table-search">
    <div class="col-lg-7 col-xl-6 ml-lg-auto">
      <label :for="inputId" class="sr-only">
        Buscar {{ itemLabel }}
      </label>

      <div class="input-group">
        <div class="input-group-prepend">
          <span class="input-group-text" aria-hidden="true">
            <i class="fas fa-search"></i>
          </span>
        </div>

        <input
          :id="inputId"
          :value="modelValue"
          type="search"
          class="form-control"
          :placeholder="placeholder"
          autocomplete="off"
          :aria-label="`Buscar ${itemLabel}`"
          @input="updateValue"
        />

        <div v-if="active" class="input-group-append">
          <button
            type="button"
            class="btn btn-outline-secondary"
            title="Limpiar búsqueda"
            aria-label="Limpiar búsqueda"
            @click="clear"
          >
            <i class="fas fa-times"></i>
          </button>
        </div>
      </div>
    </div>

    <div class="col-lg-5 text-lg-right text-muted mt-2 mt-lg-0">
      <template v-if="active">
        <strong>{{ filtered }}</strong>
        de {{ total }} {{ itemLabel }} encontrado(s)
      </template>
      <template v-else>
        {{ total }} {{ itemLabel }}
      </template>
    </div>
  </div>
</template>

<style scoped>
.table-search .input-group-text,
.table-search .form-control,
.table-search .btn {
  min-height: 38px;
}
</style>
