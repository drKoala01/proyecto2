<script setup>
import CrudIndex from '@/Components/CrudIndex.vue';

const props = defineProps({
  planes: { type: Array, default: () => [] },
  pedidos: { type: Array, default: () => [] },
  estadosPlan: { type: Array, default: () => [] },
});

const columns = [
  { key: 'pedido.id', label: 'PEDIDO' },
  { key: 'pedido.cliente.nombre', label: 'CLIENTE' },
  { key: 'cantidad_cuotas', label: 'CUOTAS' },
  {
    key: 'monto_cuota',
    label: 'PROMEDIO CUOTA',
    format: 'money',
  },
  {
    key: 'total_deuda',
    label: 'TOTAL DEUDA',
    format: 'money',
  },
  {
    key: 'saldo_pendiente',
    label: 'SALDO',
    format: 'money',
  },
  {
    key: 'fecha_inicio',
    label: 'INICIO',
    format: 'date',
  },
  { key: 'estado_plan', label: 'ESTADO' },
];

function fechaPedidoSeleccionado(form) {
  const pedido = props.pedidos.find(
    item => Number(item.id) === Number(form?.id_pedido),
  );

  return pedido?.fecha_pedido
    ? String(pedido.fecha_pedido).slice(0, 10)
    : null;
}

const fields = [
  {
    key: 'id_pedido',
    label: 'Pedido',
    type: 'select',
    optionsKey: 'pedidos',
    optionLabel: 'etiqueta_plan',
    required: true,
    disabledOnEdit: true,
    optionFilter: (pedido, form, mode, item) =>
      mode === 'edit'
        ? Number(pedido.id) === Number(item?.id_pedido)
        : Boolean(pedido.disponible_plan),
    help: (form, mode) =>
      mode === 'edit'
        ? 'El pedido asociado no puede cambiarse.'
        : 'Solo aparecen pedidos activos sin pagos ni plan vigente.',
  },
  {
    key: 'cantidad_cuotas',
    label: 'Cantidad de cuotas',
    type: 'number',
    required: true,
    min: 1,
    max: 60,
    step: 1,
    default: 2,
  },
  {
    key: 'fecha_inicio',
    label: 'Fecha de inicio',
    type: 'date',
    required: true,
    min: form => fechaPedidoSeleccionado(form),
    default: () => {
      const fecha = new Date();
      const year = fecha.getFullYear();
      const month = String(fecha.getMonth() + 1).padStart(2, '0');
      const day = String(fecha.getDate()).padStart(2, '0');
      return `${year}-${month}-${day}`;
    },
  },
  {
    key: 'estado_plan',
    label: 'Estado del plan',
    type: 'select',
    optionsKey: 'estadosPlan',
    optionLabel: 'nombre',
    required: true,
    default: 'pendiente',
  },
];

function planEditable(plan) {
  return (plan.cuotas || []).every(cuota =>
    String(cuota.estado_cuota || '').toLowerCase() !== 'pagado'
    && !cuota.fecha_pago
    && !cuota.pagofacil_transaction_id,
  );
}

function motivoBloqueo() {
  return 'El plan tiene cuotas pagadas o transacciones QR asociadas.';
}
</script>

<template>
  <CrudIndex
    title="Gestión de planes de pago"
    funcionalidad="PlanPago"
    route-name="planes"
    :items="planes"
    :columns="columns"
    :fields="fields"
    :options="{
      pedidos,
      estadosPlan,
    }"
    :can-edit-item="planEditable"
    :can-delete-item="planEditable"
    :edit-disabled-reason="motivoBloqueo"
    :delete-disabled-reason="motivoBloqueo"
    item-label="plan de pago"
    search-placeholder="Buscar por pedido, cliente, cuotas, saldo, fecha o estado"
    :search-keys="[
      'pedido.cliente.apellido',
      'pedido.cliente.ci',
      'pedido.cliente.email',
      'pedido.cliente.telefono',
    ]"
  />
</template>
