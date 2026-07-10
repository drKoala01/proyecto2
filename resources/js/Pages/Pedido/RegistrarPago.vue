<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

const props = defineProps({
  show: {
    type: Boolean,
    default: false,
  },
  pedido: {
    type: Object,
    default: null,
  },
});

const emit = defineEmits(['close']);

const form = useForm({
  cuotas: [],
  monto: 0,
  tipo_pago: 'efectivo',
  estado_pago: 'pagado',
  observacion: '',
});

const tienePlan = computed(() => Boolean(props.pedido?.plan_pago));

const cuotasPendientes = computed(() => {
  return props.pedido?.plan_pago?.cuotas?.filter(
    cuota => cuota.estado_cuota !== 'pagado'
  ) || [];
});

const totalPagado = computed(() => {
  const pagos = props.pedido?.pagos || [];

  return pagos
    .filter(
      pago =>
        pago.state !== 'i' &&
        String(pago.estado_pago || '').toLowerCase() === 'pagado'
    )
    .reduce(
      (total, pago) => total + Number(pago.monto || 0),
      0
    );
});

const saldoPendiente = computed(() => {
  const totalPedido = Number(props.pedido?.total || 0);
  const saldo = totalPedido - totalPagado.value;

  return Math.max(0, Number(saldo.toFixed(2)));
});

const tienePagoParcial = computed(() => {
  return totalPagado.value > 0 && saldoPendiente.value > 0;
});

const pedidoPagado = computed(() => {
  return saldoPendiente.value <= 0;
});

watch(
  () => props.pedido,
  pedido => {
    if (!pedido) {
      return;
    }

    form.reset();
    form.clearErrors();

    form.cuotas = [];
    form.monto = saldoPendiente.value;
    form.tipo_pago = 'efectivo';
    form.estado_pago = 'pagado';
    form.observacion = '';
  },
  {
    immediate: true,
    deep: true,
  }
);

watch(
  () => form.tipo_pago,
  tipoPago => {
    if (tipoPago === 'qr') {
      form.monto = saldoPendiente.value;
    }
  }
);

function formatMoney(value) {
  return new Intl.NumberFormat('es-BO', {
    style: 'currency',
    currency: 'BOB',
    minimumFractionDigits: 2,
  }).format(Number(value || 0));
}

function cerrarModal() {
  if (form.processing) {
    return;
  }

  form.clearErrors();
  emit('close');
}

function validarPagoNormal() {
  form.clearErrors();

  const monto = Number(form.monto || 0);
  const saldo = Number(saldoPendiente.value || 0);

  if (pedidoPagado.value) {
    form.setError(
      'monto',
      'El pedido ya se encuentra completamente pagado.'
    );

    return false;
  }

  if (!form.tipo_pago) {
    form.setError(
      'tipo_pago',
      'Debe seleccionar un tipo de pago.'
    );

    return false;
  }

  if (!Number.isFinite(monto) || monto <= 0) {
    form.setError(
      'monto',
      'El monto debe ser mayor a cero.'
    );

    return false;
  }

  if (monto > saldo) {
    form.setError(
      'monto',
      `El monto no puede superar el saldo pendiente de ${formatMoney(saldo)}.`
    );

    return false;
  }

  /*
   * La integración QR actual genera el pago utilizando el total
   * completo del pedido. Para evitar sobrepagos, temporalmente no
   * permitimos QR cuando ya existe un pago parcial.
   */
  if (form.tipo_pago === 'qr' && tienePagoParcial.value) {
    form.setError(
      'tipo_pago',
      'El pago QR parcial todavía no está habilitado. Complete el saldo mediante efectivo, transferencia o tarjeta.'
    );

    return false;
  }

  return true;
}

function submit() {
  if (!props.pedido || form.processing) {
    return;
  }

  form.clearErrors();

  if (tienePlan.value) {
    if (form.cuotas.length === 0) {
      form.setError(
        'cuotas',
        'Debe seleccionar al menos una cuota pendiente.'
      );

      return;
    }

    form.post(
      route('planes.pedido.pagarCuota', props.pedido.id),
      {
        preserveScroll: true,
        onSuccess: () => cerrarModal(),
      }
    );

    return;
  }

  if (!validarPagoNormal()) {
    return;
  }

  if (form.tipo_pago === 'qr') {
    form.get(
      route('planes.pedido.pagarQR', props.pedido.id),
      {
        preserveScroll: true,
        onSuccess: () => cerrarModal(),
      }
    );

    return;
  }

  form.post(
    route('pagos.store', props.pedido.id),
    {
      preserveScroll: true,
      onSuccess: () => cerrarModal(),
    }
  );
}
</script>

<template>
  <div
    v-if="show && pedido"
    class="modal-mask"
    @click.self="cerrarModal"
  >
    <div class="modal-container">
      <div
        class="modal-header bg-success text-white p-3 rounded-top d-flex justify-content-between align-items-center"
      >
        <h5 class="modal-title m-0">
          Registrar pago – Pedido #{{ pedido.id }}
        </h5>

        <button
          type="button"
          class="btn-close btn-close-white"
          aria-label="Cerrar"
          :disabled="form.processing"
          @click="cerrarModal"
        ></button>
      </div>

      <form @submit.prevent="submit">
        <div
          class="modal-body p-4 overflow-auto"
          style="max-height: 72vh;"
        >
          <h6 class="fw-bold">Detalle del pedido:</h6>

          <div class="table-responsive mb-4">
            <table class="table table-bordered table-sm mb-0">
              <thead class="table-light">
                <tr>
                  <th>Producto</th>
                  <th>Cantidad</th>
                  <th>P/U</th>
                  <th>Subtotal</th>
                </tr>
              </thead>

              <tbody>
                <tr
                  v-for="detalle in pedido.detalles || []"
                  :key="detalle.id"
                >
                  <td>
                    {{
                      detalle.producto?.nombre ||
                      `Producto #${detalle.id_producto}`
                    }}
                  </td>

                  <td>{{ detalle.cantidad }}</td>

                  <td>
                    {{ formatMoney(detalle.precio_venta) }}
                  </td>

                  <td>
                    {{ formatMoney(detalle.subtotal) }}
                  </td>
                </tr>

                <tr v-if="!(pedido.detalles || []).length">
                  <td
                    colspan="4"
                    class="text-center text-muted"
                  >
                    El pedido no tiene detalles registrados.
                  </td>
                </tr>
              </tbody>

              <tfoot>
                <tr>
                  <th
                    colspan="3"
                    class="text-end"
                  >
                    Total real:
                  </th>

                  <th>
                    {{ formatMoney(pedido.total) }}
                  </th>
                </tr>
              </tfoot>
            </table>
          </div>

          <div v-if="tienePlan">
            <h5 class="mt-3 border-bottom pb-2">
              Cuotas del plan de pago
            </h5>

            <div class="alert alert-info py-2">
              Seleccione una cuota pendiente. Se generará un QR de
              prueba y el monto real aparecerá en el detalle del QR.
            </div>

            <div class="table-responsive">
              <table class="table table-bordered mt-2">
                <thead class="table-light">
                  <tr>
                    <th>#</th>
                    <th>Monto real</th>
                    <th>Vencimiento</th>
                    <th>Estado</th>
                    <th class="text-center">
                      Pagar por QR
                    </th>
                  </tr>
                </thead>

                <tbody>
                  <tr
                    v-for="cuota in pedido.plan_pago.cuotas || []"
                    :key="cuota.id"
                  >
                    <td>{{ cuota.numero_cuota }}</td>

                    <td>{{ formatMoney(cuota.monto) }}</td>

                    <td>{{ cuota.fecha_vencimiento }}</td>

                    <td>
                      <span
                        v-if="cuota.estado_cuota === 'pagado'"
                        class="badge bg-success"
                      >
                        Pagado
                      </span>

                      <span
                        v-else
                        class="badge bg-warning text-dark"
                      >
                        {{ cuota.estado_cuota }}
                      </span>
                    </td>

                    <td class="text-center">
                      <input
                        v-if="cuota.estado_cuota !== 'pagado'"
                        v-model="form.cuotas"
                        type="checkbox"
                        :value="cuota.id"
                        class="form-check-input"
                      >
                    </td>
                  </tr>

                  <tr v-if="!pedido.plan_pago.cuotas?.length">
                    <td
                      colspan="5"
                      class="text-center text-muted"
                    >
                      No hay cuotas registradas.
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div
              v-if="form.errors.cuotas"
              class="text-danger small"
            >
              {{ form.errors.cuotas }}
            </div>

            <div
              v-if="cuotasPendientes.length === 0"
              class="alert alert-success py-2"
            >
              Todas las cuotas están pagadas.
            </div>
          </div>

          <div v-else>
            <div class="row mb-3">
              <div class="col-md-4 mb-2">
                <label class="form-label fw-bold">
                  Total del pedido
                </label>

                <input
                  type="text"
                  class="form-control"
                  :value="formatMoney(pedido.total)"
                  readonly
                >
              </div>

              <div class="col-md-4 mb-2">
                <label class="form-label fw-bold">
                  Total pagado
                </label>

                <input
                  type="text"
                  class="form-control"
                  :value="formatMoney(totalPagado)"
                  readonly
                >
              </div>

              <div class="col-md-4 mb-2">
                <label class="form-label fw-bold">
                  Saldo pendiente
                </label>

                <input
                  type="text"
                  class="form-control"
                  :value="formatMoney(saldoPendiente)"
                  readonly
                >
              </div>
            </div>

            <div
              v-if="pedidoPagado"
              class="alert alert-success"
            >
              Este pedido ya se encuentra completamente pagado.
            </div>

            <div class="mb-3">
              <label class="form-label">
                Monto real a pagar
              </label>

              <input
                v-model.number="form.monto"
                type="number"
                class="form-control"
                step="0.01"
                min="0.01"
                :max="saldoPendiente"
                :readonly="form.tipo_pago === 'qr' || pedidoPagado"
                :disabled="pedidoPagado"
                required
              >

              <small
                v-if="form.tipo_pago === 'qr'"
                class="text-muted"
              >
                Para pagos QR se utilizará automáticamente el saldo
                pendiente.
              </small>

              <small
                v-else
                class="text-muted"
              >
                Puede registrar un pago parcial o pagar todo el saldo
                pendiente.
              </small>

              <div
                v-if="form.errors.monto"
                class="text-danger small mt-1"
              >
                {{ form.errors.monto }}
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label">
                Tipo de pago
              </label>

              <select
                v-model="form.tipo_pago"
                class="form-select"
                :disabled="pedidoPagado"
                required
              >
                <option
                  value=""
                  disabled
                >
                  Seleccione...
                </option>

                <option value="efectivo">
                  Efectivo
                </option>

                <option value="transferencia">
                  Transferencia
                </option>

                <option value="tarjeta">
                  Tarjeta
                </option>

                <option value="qr">
                  QR PagoFácil
                </option>
              </select>

              <div
                v-if="form.errors.tipo_pago"
                class="text-danger small mt-1"
              >
                {{ form.errors.tipo_pago }}
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label">
                Observación
              </label>

              <textarea
                v-model.trim="form.observacion"
                class="form-control"
                rows="2"
                maxlength="255"
                placeholder="Observación opcional"
                :disabled="pedidoPagado"
              ></textarea>

              <div
                v-if="form.errors.observacion"
                class="text-danger small mt-1"
              >
                {{ form.errors.observacion }}
              </div>
            </div>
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
            class="btn btn-success"
            :disabled="
              form.processing ||
              pedidoPagado ||
              (tienePlan && cuotasPendientes.length === 0)
            "
          >
            <span
              v-if="form.processing"
              class="spinner-border spinner-border-sm me-1"
            ></span>

            {{
              tienePlan
                ? 'Generar QR de cuota'
                : 'Registrar pago'
            }}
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
  background: rgba(0, 0, 0, 0.5);
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  backdrop-filter: blur(2px);
}

.modal-container {
  background: white;
  width: min(850px, 96%);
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