<script setup>
import CrudIndex from '@/Components/CrudIndex.vue';

const props = defineProps({
  entregas: { type: Array, default: () => [] },
  pedidos: { type: Array, default: () => [] },
  repartidores: { type: Array, default: () => [] },
  estadosEntrega: { type: Array, default: () => [] },
});

function hoyLocal() {
  const fecha = new Date();
  const year = fecha.getFullYear();
  const month = String(fecha.getMonth() + 1).padStart(2, '0');
  const day = String(fecha.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function requiereOperacion(form) {
  return ['en ruta', 'entregado'].includes(
    String(form?.estado_entrega || '').toLowerCase(),
  );
}

function fechaPedido(form) {
  const pedido = props.pedidos.find(
    item => Number(item.id) === Number(form?.id_pedido),
  );

  return pedido?.fecha_pedido
    ? String(pedido.fecha_pedido).slice(0, 10)
    : null;
}

const columns = [
  { key: 'pedido.id', label: 'PEDIDO' },
  { key: 'pedido.cliente.nombre', label: 'CLIENTE' },
  { key: 'repartidor.nombre', label: 'REPARTIDOR' },
  {
    key: 'fecha_salida',
    label: 'SALIDA',
    format: 'date',
  },
  {
    key: 'fecha_entrega',
    label: 'ENTREGA',
    format: 'date',
  },
  { key: 'direccion_entrega', label: 'DIRECCIÓN' },
  { key: 'estado_entrega', label: 'ESTADO' },
];

const fields = [
  {
    key: 'id_pedido',
    label: 'Pedido',
    type: 'select',
    optionsKey: 'pedidos',
    optionLabel: 'etiqueta_entrega',
    required: true,
    disabledOnEdit: true,
    optionFilter: pedido =>
      !['cancelado', 'anulado'].includes(
        String(pedido.estado_pedido || '').toLowerCase(),
      ),
    help: (form, mode) =>
      mode === 'edit'
        ? 'El pedido asociado no puede cambiarse.'
        : 'Solo se permiten pedidos activos no cancelados.',
  },
  {
    key: 'id_repartidor',
    label: 'Repartidor',
    type: 'select',
    optionsKey: 'repartidores',
    optionLabel: 'nombre_completo',
    required: form => requiereOperacion(form),
  },
  {
    key: 'fecha_salida',
    label: 'Fecha de salida',
    type: 'date',
    required: form => requiereOperacion(form),
    min: form => fechaPedido(form),
    max: hoyLocal(),
  },
  {
    key: 'fecha_entrega',
    label: 'Fecha de entrega',
    type: 'date',
    required: form =>
      String(form?.estado_entrega || '').toLowerCase() === 'entregado',
    min: form => form?.fecha_salida || fechaPedido(form),
    max: hoyLocal(),
    help: 'Solo se conserva cuando el estado es Entregado.',
  },
  {
    key: 'direccion_entrega',
    label: 'Dirección de entrega',
    required: form => requiereOperacion(form),
    minlength: 5,
    maxlength: 255,
  },
  {
    key: 'estado_entrega',
    label: 'Estado de entrega',
    type: 'select',
    optionsKey: 'estadosEntrega',
    optionLabel: 'nombre',
    required: true,
    default: 'pendiente',
  },
  {
    key: 'observacion',
    label: 'Observación',
    type: 'textarea',
    maxlength: 255,
  },
];

function entregaEliminable(entrega) {
  return String(entrega.estado_entrega || '').toLowerCase() !== 'entregado';
}

function motivoEliminar() {
  return 'Las entregas completadas se conservan como historial.';
}
</script>

<template>
  <CrudIndex
    title="Gestión de entregas"
    funcionalidad="Entrega"
    route-name="entrega"
    :items="entregas"
    :columns="columns"
    :fields="fields"
    :options="{
      pedidos,
      repartidores,
      estadosEntrega,
    }"
    :can-delete-item="entregaEliminable"
    :delete-disabled-reason="motivoEliminar"
    item-label="entrega"
    search-placeholder="Buscar por pedido, cliente, repartidor, fecha, dirección o estado"
    :search-keys="[
      'pedido.cliente.apellido',
      'pedido.cliente.email',
      'pedido.cliente.telefono',
      'repartidor.apellido',
      'repartidor.email',
      'observacion',
    ]"
  />
</template>
