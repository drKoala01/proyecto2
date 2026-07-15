<script setup>
import CrudIndex from '@/Components/CrudIndex.vue';

const props = defineProps({
  cuotas: { type: Array, default: () => [] },
  planes: { type: Array, default: () => [] },
});

const columns = [
  { key: 'plan_pago.id', label: 'PLAN' },
  { key: 'plan_pago.id_pedido', label: 'PEDIDO' },
  { key: 'numero_cuota', label: 'N.º CUOTA' },
  {
    key: 'fecha_vencimiento',
    label: 'VENCIMIENTO',
    format: 'date',
  },
  { key: 'monto', label: 'MONTO', format: 'money' },
  { key: 'estado_cuota', label: 'ESTADO' },
  {
    key: 'fecha_pago',
    label: 'FECHA PAGO',
    format: 'date',
  },
];

function fechaInicioPlan(form) {
  const plan = props.planes.find(
    item => Number(item.id) === Number(form?.id_plan_pago),
  );

  return plan?.fecha_inicio
    ? String(plan.fecha_inicio).slice(0, 10)
    : null;
}

const fields = [
  {
    key: 'id_plan_pago',
    label: 'Plan de pago',
    type: 'select',
    optionsKey: 'planes',
    optionLabel: 'etiqueta_cuota',
    required: true,
    disabledOnEdit: true,
    help: (form, mode) =>
      mode === 'edit'
        ? 'Una cuota no puede trasladarse a otro plan.'
        : 'Seleccione un plan activo sin pagos registrados.',
  },
  {
    key: 'numero_cuota',
    label: 'Número de cuota',
    type: 'number',
    required: true,
    min: 1,
    max: 1000,
    step: 1,
    default: 1,
  },
  {
    key: 'fecha_vencimiento',
    label: 'Fecha de vencimiento',
    type: 'date',
    required: true,
    min: form => fechaInicioPlan(form),
  },
  {
    key: 'monto',
    label: 'Monto',
    type: 'number',
    required: true,
    min: 0.01,
    max: 99999999.99,
    step: 0.01,
    default: 0.01,
  },
];

function cuotaEditable(cuota) {
  return String(cuota.estado_cuota || '').toLowerCase() !== 'pagado'
    && !cuota.fecha_pago
    && !cuota.pagofacil_transaction_id;
}

function motivoBloqueo() {
  return 'La cuota está pagada o tiene una transacción QR asociada.';
}
</script>

<template>
  <CrudIndex
    title="Gestión de cuotas"
    funcionalidad="Cuota"
    route-name="cuota"
    :items="cuotas"
    :columns="columns"
    :fields="fields"
    :options="{ planes }"
    :can-edit-item="cuotaEditable"
    :can-delete-item="cuotaEditable"
    :edit-disabled-reason="motivoBloqueo"
    :delete-disabled-reason="motivoBloqueo"
    item-label="cuota"
    search-placeholder="Buscar por plan, pedido, número de cuota, fecha, monto o estado"
    :search-keys="[
      'plan_pago.estado_plan',
      'pagofacil_transaction_id',
    ]"
  />
</template>
