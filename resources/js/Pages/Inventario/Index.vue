<script setup>
import CrudIndex from '@/Components/CrudIndex.vue';

const props = defineProps({
  inventarios: { type: Array, default: () => [] },
  productos: { type: Array, default: () => [] },
  tiposMovimiento: { type: Array, default: () => [] },
});

function hoyLocal() {
  const fecha = new Date();
  const year = fecha.getFullYear();
  const month = String(fecha.getMonth() + 1).padStart(2, '0');
  const day = String(fecha.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

const columns = [
  { key: 'producto.nombre', label: 'PRODUCTO' },
  { key: 'tipo_movimiento', label: 'TIPO' },
  { key: 'cantidad', label: 'CANTIDAD' },
  {
    key: 'fecha_movimiento',
    label: 'FECHA',
    format: 'date',
  },
  { key: 'stock_actual', label: 'STOCK RESULTANTE' },
  {
    key: 'origen_tipo',
    label: 'ORIGEN',
    format: value => value || 'HISTÓRICO',
  },
  { key: 'descripcion', label: 'DESCRIPCIÓN' },
];

const fields = [
  {
    key: 'id_producto',
    label: 'Producto',
    type: 'select',
    optionsKey: 'productos',
    optionLabel: 'nombre',
    required: true,
  },
  {
    key: 'tipo_movimiento',
    label: 'Tipo de movimiento',
    type: 'select',
    optionsKey: 'tiposMovimiento',
    optionLabel: 'nombre',
    required: true,
    default: 'ENTRADA',
  },
  {
    key: 'cantidad',
    label: 'Cantidad',
    type: 'number',
    required: true,
    min: form =>
      String(form?.tipo_movimiento || '').toUpperCase() === 'AJUSTE'
        ? 0
        : 1,
    max: 1000000000,
    step: 1,
    default: 1,
    help: form =>
      String(form?.tipo_movimiento || '').toUpperCase() === 'AJUSTE'
        ? 'En un AJUSTE, la cantidad representa el nuevo stock resultante.'
        : 'La cantidad debe ser un entero mayor a cero.',
  },
  {
    key: 'fecha_movimiento',
    label: 'Fecha de movimiento',
    type: 'date',
    required: true,
    max: hoyLocal(),
    default: hoyLocal,
  },
  {
    key: 'descripcion',
    label: 'Descripción',
    type: 'textarea',
    maxlength: 255,
    placeholder: 'Motivo del movimiento manual',
  },
];

function movimientoManual(movimiento) {
  return String(movimiento.origen_tipo || '').toUpperCase() === 'MANUAL';
}

function motivoBloqueo(movimiento) {
  const origen = movimiento.origen_tipo || 'histórico';
  return `Movimiento automático de origen ${origen}.`;
}
</script>

<template>
  <CrudIndex
    title="Gestión de inventario"
    funcionalidad="Inventario"
    route-name="inventario"
    :items="inventarios"
    :columns="columns"
    :fields="fields"
    :options="{
      productos,
      tiposMovimiento,
    }"
    :can-edit-item="movimientoManual"
    :can-delete-item="movimientoManual"
    :edit-disabled-reason="motivoBloqueo"
    :delete-disabled-reason="motivoBloqueo"
    item-label="movimiento de inventario"
    search-placeholder="Buscar por producto, tipo, fecha, origen, cantidad o descripción"
    :search-keys="['producto.marca', 'producto.codigo_qr', 'origen_id']"
  />
</template>
