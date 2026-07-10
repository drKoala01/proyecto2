<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
  show: { type: Boolean, default: false },
  pedido: { type: Object, default: null },
});

const emit = defineEmits(['close']);

function hoyLocal() {
  const fecha = new Date();
  const year = fecha.getFullYear();
  const month = String(fecha.getMonth() + 1).padStart(2, '0');
  const day = String(fecha.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function fechaMasMeses(fechaIso, meses) {
  if (!fechaIso) return '';

  const [year, month, day] = fechaIso.split('-').map(Number);
  const target = new Date(year, month - 1 + meses, 1);
  const lastDay = new Date(
    target.getFullYear(),
    target.getMonth() + 1,
    0,
  ).getDate();

  target.setDate(Math.min(day, lastDay));

  const resultYear = target.getFullYear();
  const resultMonth = String(target.getMonth() + 1).padStart(2, '0');
  const resultDay = String(target.getDate()).padStart(2, '0');

  return `${resultYear}-${resultMonth}-${resultDay}`;
}

const form = useForm({
  cantidad_cuotas: 2,
  total_deuda: 0,
  fecha_inicio: hoyLocal(),
  estado_plan: 'pendiente',
  cuotas: [],
});

const fechaMinima = computed(() => {
  const fechaPedido = props.pedido?.fecha_pedido
    ? String(props.pedido.fecha_pedido).slice(0, 10)
    : hoyLocal();

  return fechaPedido > hoyLocal() ? fechaPedido : hoyLocal();
});

const sumaCuotas = computed(() =>
  Math.round(
    form.cuotas.reduce(
      (total, cuota) => total + Number(cuota.monto || 0),
      0,
    ) * 100,
  ) / 100,
);

const erroresFormulario = computed(() =>
  [...new Set(Object.values(form.errors || {}))],
);

function formatMoney(value) {
  return new Intl.NumberFormat('es-BO', {
    style: 'currency',
    currency: 'BOB',
    minimumFractionDigits: 2,
  }).format(Number(value || 0));
}

function generarCuotas() {
  const cantidad = Math.min(
    60,
    Math.max(1, Number(form.cantidad_cuotas || 1)),
  );
  const totalCentavos = Math.round(Number(form.total_deuda || 0) * 100);
  const baseCentavos = Math.floor(totalCentavos / cantidad);
  const residuo = totalCentavos % cantidad;

  form.cuotas = Array.from({ length: cantidad }, (_, index) => ({
    numero_cuota: index + 1,
    monto: (baseCentavos + (index < residuo ? 1 : 0)) / 100,
    fecha_vencimiento: fechaMasMeses(form.fecha_inicio, index),
  }));
}

watch(
  () => props.pedido,
  pedido => {
    if (!pedido) return;

    form.reset();
    form.clearErrors();
    form.cantidad_cuotas = 2;
    form.total_deuda = Number(pedido.total || 0);
    form.fecha_inicio = fechaMinima.value;
    form.estado_plan = 'pendiente';
    generarCuotas();
  },
  { immediate: true, deep: true },
);

watch(
  () => [
    form.cantidad_cuotas,
    form.total_deuda,
    form.fecha_inicio,
  ],
  generarCuotas,
);

function tieneMasDeDosDecimales(value) {
  return Math.abs(value * 100 - Math.round(value * 100)) > 1e-8;
}

function validarFormulario() {
  form.clearErrors();

  const cantidad = Number(form.cantidad_cuotas);
  const total = Number(form.total_deuda);

  if (!Number.isInteger(cantidad) || cantidad < 1 || cantidad > 60) {
    form.setError(
      'cantidad_cuotas',
      'La cantidad de cuotas debe ser un entero entre 1 y 60.',
    );
  }

  if (!Number.isFinite(total) || total <= 0) {
    form.setError(
      'total_deuda',
      'El total de la deuda debe ser mayor a cero.',
    );
  }

  if (tieneMasDeDosDecimales(total)) {
    form.setError(
      'total_deuda',
      'El total de la deuda puede tener como máximo 2 decimales.',
    );
  }

  if (
    Number(total.toFixed(2))
    !== Number(Number(props.pedido?.total || 0).toFixed(2))
  ) {
    form.setError(
      'total_deuda',
      'El total de la deuda debe coincidir con el total del pedido.',
    );
  }

  if (!form.fecha_inicio) {
    form.setError(
      'fecha_inicio',
      'Debe ingresar la fecha de inicio.',
    );
  } else if (form.fecha_inicio < fechaMinima.value) {
    form.setError(
      'fecha_inicio',
      'La fecha de inicio no puede ser anterior a la fecha permitida.',
    );
  }

  if (!['pendiente', 'en curso'].includes(form.estado_plan)) {
    form.setError(
      'estado_plan',
      'Debe seleccionar un estado válido.',
    );
  }

  if (form.cuotas.length !== cantidad) {
    form.setError(
      'cuotas',
      'La cantidad de cuotas generadas no coincide con la cantidad indicada.',
    );
  }

  let fechaAnterior = null;

  form.cuotas.forEach((cuota, index) => {
    const monto = Number(cuota.monto);

    if (!Number.isFinite(monto) || monto <= 0) {
      form.setError(
        `cuotas.${index}.monto`,
        `La cuota ${index + 1} debe tener un monto mayor a cero.`,
      );
    } else if (tieneMasDeDosDecimales(monto)) {
      form.setError(
        `cuotas.${index}.monto`,
        `La cuota ${index + 1} puede tener como máximo 2 decimales.`,
      );
    }

    if (!cuota.fecha_vencimiento) {
      form.setError(
        `cuotas.${index}.fecha_vencimiento`,
        `Debe ingresar el vencimiento de la cuota ${index + 1}.`,
      );
    } else if (cuota.fecha_vencimiento < form.fecha_inicio) {
      form.setError(
        `cuotas.${index}.fecha_vencimiento`,
        `La cuota ${index + 1} no puede vencer antes del inicio del plan.`,
      );
    } else if (
      fechaAnterior
      && cuota.fecha_vencimiento <= fechaAnterior
    ) {
      form.setError(
        `cuotas.${index}.fecha_vencimiento`,
        'Cada vencimiento debe ser posterior al vencimiento anterior.',
      );
    }

    fechaAnterior = cuota.fecha_vencimiento;
  });

  if (
    Number(sumaCuotas.value.toFixed(2))
    !== Number(total.toFixed(2))
  ) {
    form.setError(
      'cuotas',
      'La suma de las cuotas debe coincidir exactamente con el total de la deuda.',
    );
  }

  return Object.keys(form.errors).length === 0;
}

function errorCuota(index, field) {
  return form.errors[`cuotas.${index}.${field}`] || '';
}

function cerrarModal() {
  if (form.processing) return;
  form.clearErrors();
  emit('close');
}

function submit() {
  if (!props.pedido || form.processing || !validarFormulario()) return;

  form
    .transform(data => ({
      cantidad_cuotas: Number(data.cantidad_cuotas),
      total_deuda: Number(data.total_deuda),
      fecha_inicio: data.fecha_inicio,
      estado_plan: data.estado_plan,
      cuotas: data.cuotas.map(cuota => ({
        monto: Number(cuota.monto),
        fecha_vencimiento: cuota.fecha_vencimiento,
      })),
    }))
    .post(
      route('planes.pedido.store', props.pedido.id),
      {
        preserveScroll: true,
        onSuccess: () => cerrarModal(),
      },
    );
}
</script>

<template>
  <div
    v-if="show && pedido"
    class="modal-mask"
    role="dialog"
    aria-modal="true"
    @click.self="cerrarModal"
  >
    <div class="modal-container">
      <div class="modal-header bg-primary text-white p-3 rounded-top d-flex justify-content-between align-items-center">
        <h5 class="modal-title m-0">
          Plan de pago – Pedido #{{ pedido.id }}
        </h5>

        <button
          type="button"
          class="btn-close btn-close-white"
          :disabled="form.processing"
          aria-label="Cerrar"
          @click="cerrarModal"
        ></button>
      </div>

      <form @submit.prevent="submit">
        <div class="modal-body p-4 overflow-auto" style="max-height: 72vh;">
          <div v-if="pedido.plan_pago" class="alert alert-warning">
            Este pedido ya tiene un plan de pago activo.
          </div>

          <div v-if="erroresFormulario.length" class="alert alert-danger">
            <strong>Corrija los siguientes datos:</strong>
            <ul class="mb-0 mt-2">
              <li v-for="error in erroresFormulario" :key="error">
                {{ error }}
              </li>
            </ul>
          </div>

          <div class="row mb-3">
            <div class="col-md-3">
              <label for="cantidad_cuotas" class="form-label fw-bold">
                Cantidad de cuotas
                <span class="text-danger">*</span>
              </label>
              <input
                id="cantidad_cuotas"
                v-model.number="form.cantidad_cuotas"
                type="number"
                min="1"
                max="60"
                step="1"
                class="form-control"
                :class="{ 'is-invalid': form.errors.cantidad_cuotas }"
                :disabled="form.processing"
                required
              />
              <div
                v-if="form.errors.cantidad_cuotas"
                class="invalid-feedback d-block"
              >
                {{ form.errors.cantidad_cuotas }}
              </div>
            </div>

            <div class="col-md-3">
              <label for="total_deuda" class="form-label fw-bold">
                Total deuda
              </label>
              <input
                id="total_deuda"
                v-model.number="form.total_deuda"
                type="number"
                min="0.01"
                max="99999999.99"
                step="0.01"
                class="form-control"
                :class="{ 'is-invalid': form.errors.total_deuda }"
                readonly
              />
              <small class="text-muted">
                Debe coincidir con el total del pedido.
              </small>
              <div
                v-if="form.errors.total_deuda"
                class="invalid-feedback d-block"
              >
                {{ form.errors.total_deuda }}
              </div>
            </div>

            <div class="col-md-3">
              <label for="fecha_inicio" class="form-label fw-bold">
                Fecha de inicio
                <span class="text-danger">*</span>
              </label>
              <input
                id="fecha_inicio"
                v-model="form.fecha_inicio"
                type="date"
                class="form-control"
                :class="{ 'is-invalid': form.errors.fecha_inicio }"
                :min="fechaMinima"
                :disabled="form.processing"
                required
              />
              <div
                v-if="form.errors.fecha_inicio"
                class="invalid-feedback d-block"
              >
                {{ form.errors.fecha_inicio }}
              </div>
            </div>

            <div class="col-md-3">
              <label for="estado_plan" class="form-label fw-bold">
                Estado
                <span class="text-danger">*</span>
              </label>
              <select
                id="estado_plan"
                v-model="form.estado_plan"
                class="form-select"
                :class="{ 'is-invalid': form.errors.estado_plan }"
                :disabled="form.processing"
                required
              >
                <option value="pendiente">Pendiente</option>
                <option value="en curso">En curso</option>
              </select>
              <div
                v-if="form.errors.estado_plan"
                class="invalid-feedback d-block"
              >
                {{ form.errors.estado_plan }}
              </div>
            </div>
          </div>

          <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="fw-bold mb-0">Previsualización de cuotas</h6>
            <strong>
              Suma: {{ formatMoney(sumaCuotas) }}
            </strong>
          </div>

          <div class="table-responsive">
            <table class="table table-bordered table-sm">
              <thead class="table-light">
                <tr>
                  <th>#</th>
                  <th>Monto</th>
                  <th>Fecha de vencimiento</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(cuota, index) in form.cuotas" :key="cuota.numero_cuota">
                  <td>{{ cuota.numero_cuota }}</td>
                  <td>
                    <input
                      v-model.number="cuota.monto"
                      type="number"
                      min="0.01"
                      max="99999999.99"
                      step="0.01"
                      class="form-control form-control-sm"
                      :class="{
                        'is-invalid': errorCuota(index, 'monto'),
                      }"
                      :disabled="form.processing"
                    />
                    <div
                      v-if="errorCuota(index, 'monto')"
                      class="invalid-feedback d-block"
                    >
                      {{ errorCuota(index, 'monto') }}
                    </div>
                  </td>
                  <td>
                    <input
                      v-model="cuota.fecha_vencimiento"
                      type="date"
                      class="form-control form-control-sm"
                      :class="{
                        'is-invalid': errorCuota(index, 'fecha_vencimiento'),
                      }"
                      :min="form.fecha_inicio"
                      :disabled="form.processing"
                    />
                    <div
                      v-if="errorCuota(index, 'fecha_vencimiento')"
                      class="invalid-feedback d-block"
                    >
                      {{ errorCuota(index, 'fecha_vencimiento') }}
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-if="form.errors.plan" class="text-danger small">
            {{ form.errors.plan }}
          </div>
          <div v-if="form.errors.cuotas" class="text-danger small">
            {{ form.errors.cuotas }}
          </div>
        </div>

        <div class="modal-footer bg-light rounded-bottom">
          <button
            type="button"
            class="btn btn-secondary"
            :disabled="form.processing"
            @click="cerrarModal"
          >
            Cancelar
          </button>
          <button
            type="submit"
            class="btn btn-primary"
            :disabled="form.processing || Boolean(pedido.plan_pago)"
          >
            <span
              v-if="form.processing"
              class="spinner-border spinner-border-sm me-1"
            ></span>
            Crear plan de pago
          </button>
        </div>
      </form>
    </div>
  </div>
</template>

<style scoped>
.modal-mask {
  position: fixed;
  z-index: 9999;
  inset: 0;
  background: rgba(0, 0, 0, 0.5);
  display: flex;
  align-items: center;
  justify-content: center;
  backdrop-filter: blur(2px);
}

.modal-container {
  background: white;
  width: min(900px, 96%);
  max-height: 95vh;
  border-radius: 8px;
  box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
  display: flex;
  flex-direction: column;
}

.modal-header .btn-close-white {
  filter: invert(1) grayscale(100%) brightness(200%);
}
</style>
