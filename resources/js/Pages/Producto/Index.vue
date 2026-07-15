<script setup>
import CrudIndex from '@/Components/CrudIndex.vue';

defineProps({
  productos: {
    type: Array,
    default: () => [],
  },
});

const columns = [
  { key: 'nombre', label: 'NOMBRE' },
  { key: 'categoria', label: 'CATEGORÍA' },
  { key: 'marca', label: 'MARCA' },
  { key: 'unidad_medida', label: 'UNIDAD' },
  {
    key: 'precio_compra',
    label: 'P. COMPRA',
    format: 'money',
  },
  {
    key: 'precio_venta',
    label: 'P. VENTA',
    format: 'money',
  },
  { key: 'stock_minimo', label: 'STOCK MÍNIMO' },
  { key: 'stock_actual', label: 'STOCK ACTUAL' },
  { key: 'codigo_qr', label: 'CÓDIGO QR' },
];

const fields = [
  {
    key: 'nombre',
    label: 'Nombre',
    required: true,
    minlength: 2,
    maxlength: 255,
    placeholder: 'Ej.: Arroz Grano de Oro 1 kg',
  },
  {
    key: 'descripcion',
    label: 'Descripción',
    type: 'textarea',
    maxlength: 255,
    placeholder: 'Descripción breve del producto',
  },
  {
    key: 'categoria',
    label: 'Categoría',
    maxlength: 100,
    placeholder: 'Ej.: Abarrotes',
  },
  {
    key: 'marca',
    label: 'Marca',
    maxlength: 100,
    placeholder: 'Ej.: Grano de Oro',
  },
  {
    key: 'unidad_medida',
    label: 'Unidad de medida',
    maxlength: 100,
    placeholder: 'Ej.: Bolsa, caja o unidad',
  },
  {
    key: 'precio_compra',
    label: 'Precio de compra',
    type: 'number',
    required: true,
    min: 0,
    max: 99999999.99,
    step: 0.01,
    placeholder: '0.00',
  },
  {
    key: 'precio_venta',
    label: 'Precio de venta',
    type: 'number',
    required: true,
    min: 0,
    max: 99999999.99,
    step: 0.01,
    placeholder: '0.00',
  },
  {
    key: 'codigo_qr',
    label: 'Código QR',
    maxlength: 255,
    pattern: '[A-Za-z0-9._\\-]+',
    placeholder: 'Ej.: PROD-ARROZ-001',
    help: 'Debe ser único. Se guardará en mayúsculas.',
  },
  {
    key: 'stock_minimo',
    label: 'Stock mínimo',
    type: 'number',
    required: true,
    min: 0,
    max: 1000000000,
    step: 1,
    default: 0,
  },
];
</script>

<template>
  <CrudIndex
    title="Gestión de productos"
    funcionalidad="Producto"
    route-name="producto"
    :items="productos"
    :columns="columns"
    :fields="fields"
    item-label="producto"
    search-placeholder="Buscar por nombre, descripción, categoría, marca, código QR o precio"
    :search-keys="['descripcion']"
  />
</template>
