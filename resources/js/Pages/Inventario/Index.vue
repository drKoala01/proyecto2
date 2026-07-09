<script setup>
import CrudIndex from '@/Components/CrudIndex.vue';
const props = defineProps({ inventarios: Array, productos: Array, tiposMovimiento: Array });
const columns = [
  { key: 'producto.nombre', label: 'PRODUCTO' }, { key: 'tipo_movimiento', label: 'TIPO' }, { key: 'cantidad', label: 'CANTIDAD' },
  { key: 'fecha_movimiento', label: 'FECHA', format: 'date' }, { key: 'stock_actual', label: 'STOCK RESULTANTE' }, { key: 'descripcion', label: 'DESCRIPCIÓN' }
];
const fields = [
  { key: 'id_producto', label: 'Producto', type: 'select', optionsKey: 'productos', optionLabel: 'nombre' },
  { key: 'tipo_movimiento', label: 'Tipo de movimiento', type: 'select', optionsKey: 'tiposMovimiento', optionLabel: 'nombre', default: 'ENTRADA' },
  { key: 'cantidad', label: 'Cantidad', type: 'number', default: 0 },
  { key: 'fecha_movimiento', label: 'Fecha de movimiento', type: 'date' },
  { key: 'descripcion', label: 'Descripción', type: 'textarea' }
];
</script>
<template><CrudIndex title="Gestión de inventario" funcionalidad="Inventario" route-name="inventario" :items="inventarios" :columns="columns" :fields="fields" :options="{ productos, tiposMovimiento }" item-label="movimiento de inventario" /></template>
