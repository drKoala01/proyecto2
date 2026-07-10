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

function hoyLocal() {
  const fecha = new Date();
  const year = fecha.getFullYear();
  const month = String(fecha.getMonth() + 1).padStart(2, '0');
  const day = String(fecha.getDate()).padStart(2, '0');

  return `${year}-${month}-${day}`;
}

const form = useForm({
  cuota_id: null,
  fecha_pago: hoyLocal(),
  monto: 0,
  tipo_pago: 'efectivo',
  estado_pago: 'pagado',
  observacion: '',
});

const tienePlan = computed(
  () => Boolean(props.pedido?.plan_pago),
);

const fechaMinima = computed(
  () => String(
    props.pedido?.fecha_pedido || '',
  ).slice(0, 10),
);

const fechaMaxima = hoyLocal();

const cuotasPendientes = computed(() =>
  (props.pedido?.plan_pago?.cuotas || []).filter(
    cuota =>
      cuota.state !== 'i'
      && String(
        cuota.estado_cuota || '',
      ).toLowerCase() !== 'pagado',
  ),
);

const cuotaSeleccionada = computed(
  () =>
    cuotasPendientes.value.find(
      cuota =>
        Number(cuota.id)
        === Number(form.cuota_id),
    ) || null,
);

const totalPagado = computed(() =>
  (props.pedido?.pagos || [])
    .filter(
      pago =>
        pago.state !== 'i'
        && String(
          pago.estado_pago || '',
        ).toLowerCase() === 'pagado',
    )
    .reduce(
      (total, pago) =>
        total + Number(pago.monto || 0),
      0,
    ),
);

const saldoPendiente = computed(() => {
  const totalPedido = Number(
    props.pedido?.total || 0,
  );

  return Math.max(
    0,
    Number(
      (
        totalPedido - totalPagado.value
      ).toFixed(2),
    ),
  );
});

const pedidoPagado = computed(
  () => saldoPendiente.value <= 0,
);

const erroresFormulario = computed(() =>
  [...new Set(Object.values(form.errors || {}))],
);

watch(
  () => props.pedido,
  pedido => {
    if (!pedido) return;

    form.reset();
    form.clearErrors();
    form.cuota_id = null;
    form.fecha_pago = hoyLocal();
    form.monto = saldoPendiente.value;
    form.tipo_pago = 'efectivo';
    form.estado_pago = 'pagado';
    form.observacion = '';
  },
  {
    immediate: true,
    deep: true,
  },
);

watch(
  () => form.tipo_pago,
  tipoPago => {
    if (
      !tienePlan.value
      && tipoPago === 'qr'
    ) {
      form.monto = saldoPendiente.value;
    }
  },
);

watch(
  () => form.cuota_id,
  () => {
    if (cuotaSeleccionada.value) {
      form.monto = Number(
        cuotaSeleccionada.value.monto || 0,
      );
    }
  },
);

function formatMoney(value) {
  return new Intl.NumberFormat('es-BO', {
    style: 'currency',
    currency: 'BOB',
    minimumFractionDigits: 2,
  }).format(Number(value || 0));
}

function cerrarModal() {
  if (form.processing) return;

  form.clearErrors();
  emit('close');
}

function tieneMasDeDosDecimales(value) {
  return Math.abs(
    value * 100 - Math.round(value * 100),
  ) > 1e-8;
}

function validarFecha() {
  if (!form.fecha_pago) {
    form.setError(
      'fecha_pago',
      'Debe ingresar la fecha del pago.',
    );
    return false;
  }

  if (form.fecha_pago > hoyLocal()) {
    form.setError(
      'fecha_pago',
      'La fecha del pago no puede ser posterior a hoy.',
    );
    return false;
  }

  if (
    fechaMinima.value
    && form.fecha_pago < fechaMinima.value
  ) {
    form.setError(
      'fecha_pago',
      'La fecha del pago no puede ser anterior a la fecha del pedido.',
    );
    return false;
  }

  return true;
}

function validarObservacion() {
  if (
    form.observacion
    && form.observacion.trim().length > 255
  ) {
    form.setError(
      'observacion',
      'La observación no puede superar los 255 caracteres.',
    );
    return false;
  }

  return true;
}

function validarPagoDirecto() {
  form.clearErrors();

  const monto = Number(form.monto);
  const saldo = Number(saldoPendiente.value);

  if (!validarFecha()) return false;
  if (!validarObservacion()) return false;

  if (pedidoPagado.value) {
    form.setError(
      'monto',
      'El pedido ya se encuentra completamente pagado.',
    );
    return false;
  }

  if (
    ![
      'efectivo',
      'transferencia',
      'tarjeta',
      'qr',
    ].includes(form.tipo_pago)
  ) {
    form.setError(
      'tipo_pago',
      'Debe seleccionar un método de pago válido.',
    );
    return false;
  }

  if (!Number.isFinite(monto) || monto <= 0) {
    form.setError(
      'monto',
      'El monto debe ser mayor a cero.',
    );
    return false;
  }

  if (monto > 99999999.99) {
    form.setError(
      'monto',
      'El monto supera el máximo permitido.',
    );
    return false;
  }

  if (tieneMasDeDosDecimales(monto)) {
    form.setError(
      'monto',
      'El monto puede tener como máximo 2 decimales.',
    );
    return false;
  }

  if (monto > saldo) {
    form.setError(
      'monto',
      `El monto no puede superar el saldo pendiente de ${formatMoney(saldo)}.`,
    );
    return false;
  }

  return true;
}

function validarPagoCuota() {
  form.clearErrors();

  if (!validarFecha()) return false;
  if (!validarObservacion()) return false;

  if (
    !form.cuota_id
    || !cuotaSeleccionada.value
  ) {
    form.setError(
      'cuota_id',
      'Debe seleccionar una cuota pendiente.',
    );
    return false;
  }

  if (
    ![
      'efectivo',
      'transferencia',
      'tarjeta',
      'qr',
    ].includes(form.tipo_pago)
  ) {
    form.setError(
      'tipo_pago',
      'Debe seleccionar un método de pago válido.',
    );
    return false;
  }

  return true;
}

function submit() {
  if (!props.pedido || form.processing) return;

  const payload = data => ({
    cuota_id: data.cuota_id,
    fecha_pago: data.fecha_pago,
    monto: Number(data.monto),
    tipo_pago: data.tipo_pago,
    estado_pago: 'pagado',
    observacion:
      typeof data.observacion === 'string'
        ? data.observacion.trim()
        : data.observacion,
  });

  form.transform(payload);

  if (tienePlan.value) {
    if (!validarPagoCuota()) return;

    if (form.tipo_pago === 'qr') {
      form.get(
        route(
          'planes.cuota.pagarQR',
          form.cuota_id,
        ),
        {
          preserveScroll: true,
          onSuccess: () => cerrarModal(),
        },
      );

      return;
    }

    form.post(
      route(
        'planes.pedido.pagarCuotaManual',
        props.pedido.id,
      ),
      {
        preserveScroll: true,
        onSuccess: () => cerrarModal(),
      },
    );

    return;
  }

  if (!validarPagoDirecto()) return;

  if (form.tipo_pago === 'qr') {
    form.get(
      route(
        'planes.pedido.pagarQR',
        props.pedido.id,
      ),
      {
        preserveScroll: true,
        onSuccess: () => cerrarModal(),
      },
    );

    return;
  }

  form.post(
    route('pagos.store', props.pedido.id),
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
      <div class="modal-header bg-success text-white p-3 rounded-top d-flex justify-content-between align-items-center">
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
          <div
            v-if="erroresFormulario.length"
            class="alert alert-danger"
          >
            <strong>
              Corrija los siguientes datos:
            </strong>

            <ul class="mb-0 mt-2">
              <li
                v-for="error in erroresFormulario"
                :key="error"
              >
                {{ error }}
              </li>
            </ul>
          </div>

          <h6 class="fw-bold">
            Detalle del pedido:
          </h6>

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
                      detalle.producto?.nombre
                      || `Producto #${detalle.id_producto}`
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

                <tr
                  v-if="!(pedido.detalles || []).length"
                >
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
                  <th colspan="3" class="text-end">
                    Total real:
                  </th>
                  <th>{{ formatMoney(pedido.total) }}</th>
                </tr>
              </tfoot>
            </table>
          </div>

          <div class="mb-3">
            <label
              for="fecha_pago"
              class="form-label fw-bold"
            >
              Fecha del pago
              <span class="text-danger">*</span>
            </label>

            <input
              id="fecha_pago"
              v-model="form.fecha_pago"
              type="date"
              class="form-control"
              :class="{
                'is-invalid':
                  form.errors.fecha_pago,
              }"
              :min="fechaMinima"
              :max="fechaMaxima"
              :disabled="form.processing"
              required
            />

            <div
              v-if="form.errors.fecha_pago"
              class="invalid-feedback d-block"
            >
              {{ form.errors.fecha_pago }}
            </div>
          </div>

          <div v-if="tienePlan">
            <div class="row mb-3">
              <div class="col-md-4 mb-2">
                <label class="form-label fw-bold">
                  Total del plan
                </label>

                <input
                  type="text"
                  class="form-control"
                  :value="
                    formatMoney(
                      pedido.plan_pago.total_deuda,
                    )
                  "
                  readonly
                />
              </div>

              <div class="col-md-4 mb-2">
                <label class="form-label fw-bold">
                  Saldo del plan
                </label>

                <input
                  type="text"
                  class="form-control"
                  :value="
                    formatMoney(
                      pedido.plan_pago.saldo_pendiente,
                    )
                  "
                  readonly
                />
              </div>

              <div class="col-md-4 mb-2">
                <label class="form-label fw-bold">
                  Estado del plan
                </label>

                <input
                  type="text"
                  class="form-control"
                  :value="pedido.plan_pago.estado_plan"
                  readonly
                />
              </div>
            </div>

            <h5 class="mt-3 border-bottom pb-2">
              Seleccione la cuota a pagar
            </h5>

            <div class="alert alert-info py-2">
              Cada cuota puede pagarse mediante efectivo,
              transferencia, tarjeta o QR PagoFácil.
            </div>

            <div class="table-responsive">
              <table class="table table-bordered mt-2">
                <thead class="table-light">
                  <tr>
                    <th class="text-center">
                      Seleccionar
                    </th>
                    <th>#</th>
                    <th>Monto</th>
                    <th>Vencimiento</th>
                    <th>Estado</th>
                  </tr>
                </thead>

                <tbody>
                  <tr
                    v-for="
                      cuota in
                      pedido.plan_pago.cuotas || []
                    "
                    :key="cuota.id"
                  >
                    <td class="text-center">
                      <input
                        v-if="
                          cuota.state !== 'i'
                          && String(
                            cuota.estado_cuota,
                          ).toLowerCase() !== 'pagado'
                        "
                        v-model="form.cuota_id"
                        type="radio"
                        name="cuota_id"
                        :value="cuota.id"
                        class="form-check-input"
                        :disabled="form.processing"
                      />
                    </td>

                    <td>{{ cuota.numero_cuota }}</td>
                    <td>
                      {{ formatMoney(cuota.monto) }}
                    </td>
                    <td>{{ cuota.fecha_vencimiento }}</td>
                    <td>
                      <span
                        v-if="
                          String(
                            cuota.estado_cuota,
                          ).toLowerCase() === 'pagado'
                        "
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
                  </tr>

                  <tr
                    v-if="
                      !pedido.plan_pago.cuotas?.length
                    "
                  >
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
              v-if="form.errors.cuota_id"
              class="text-danger small mb-3"
            >
              {{ form.errors.cuota_id }}
            </div>

            <div
              v-if="cuotaSeleccionada"
              class="alert alert-secondary py-2"
            >
              Cuota seleccionada:
              <strong>
                #{{ cuotaSeleccionada.numero_cuota }}
              </strong>
              — Monto:
              <strong>
                {{ formatMoney(cuotaSeleccionada.monto) }}
              </strong>
            </div>

            <div class="mb-3">
              <label
                for="metodo_pago_cuota"
                class="form-label fw-bold"
              >
                Método de pago
              </label>

              <select
                id="metodo_pago_cuota"
                v-model="form.tipo_pago"
                class="form-select"
                :class="{
                  'is-invalid':
                    form.errors.tipo_pago,
                }"
                :disabled="
                  form.processing
                  || cuotasPendientes.length === 0
                "
                required
              >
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
                class="invalid-feedback d-block"
              >
                {{ form.errors.tipo_pago }}
              </div>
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
                />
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
                />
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
                />
              </div>
            </div>

            <div
              v-if="pedidoPagado"
              class="alert alert-success"
            >
              Este pedido ya se encuentra completamente pagado.
            </div>

            <div class="mb-3">
              <label
                for="monto_pago"
                class="form-label"
              >
                Monto real a pagar
                <span class="text-danger">*</span>
              </label>

              <input
                id="monto_pago"
                v-model.number="form.monto"
                type="number"
                class="form-control"
                :class="{
                  'is-invalid':
                    form.errors.monto,
                }"
                step="0.01"
                min="0.01"
                max="99999999.99"
                :readonly="
                  form.tipo_pago === 'qr'
                  || pedidoPagado
                "
                :disabled="
                  form.processing
                  || pedidoPagado
                "
                required
              />

              <small
                v-if="form.tipo_pago === 'qr'"
                class="text-muted"
              >
                Para pagos QR se utilizará automáticamente
                el saldo pendiente.
              </small>

              <small v-else class="text-muted">
                Puede registrar un pago parcial o pagar todo
                el saldo pendiente.
              </small>

              <div
                v-if="form.errors.monto"
                class="invalid-feedback d-block"
              >
                {{ form.errors.monto }}
              </div>
            </div>

            <div class="mb-3">
              <label
                for="metodo_pago"
                class="form-label"
              >
                Método de pago
                <span class="text-danger">*</span>
              </label>

              <select
                id="metodo_pago"
                v-model="form.tipo_pago"
                class="form-select"
                :class="{
                  'is-invalid':
                    form.errors.tipo_pago,
                }"
                :disabled="
                  form.processing
                  || pedidoPagado
                "
                required
              >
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
                class="invalid-feedback d-block"
              >
                {{ form.errors.tipo_pago }}
              </div>
            </div>
          </div>

          <div class="mb-3">
            <label
              for="observacion_pago"
              class="form-label"
            >
              Observación
            </label>

            <textarea
              id="observacion_pago"
              v-model="form.observacion"
              class="form-control"
              :class="{
                'is-invalid':
                  form.errors.observacion,
              }"
              rows="2"
              maxlength="255"
              placeholder="Referencia, número de transferencia u observación opcional"
              :disabled="
                form.processing
                || (
                  tienePlan
                  && cuotasPendientes.length === 0
                )
                || (
                  !tienePlan
                  && pedidoPagado
                )
              "
            ></textarea>

            <div class="d-flex justify-content-between">
              <div
                v-if="form.errors.observacion"
                class="invalid-feedback d-block"
              >
                {{ form.errors.observacion }}
              </div>

              <small class="text-muted ml-auto">
                {{ form.observacion.length }}/255
              </small>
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
              form.processing
              || (!tienePlan && pedidoPagado)
              || (
                tienePlan
                && cuotasPendientes.length === 0
              )
            "
          >
            <span
              v-if="form.processing"
              class="spinner-border spinner-border-sm me-1"
            ></span>

            <template v-if="tienePlan">
              {{
                form.tipo_pago === 'qr'
                  ? 'Generar QR de cuota'
                  : 'Registrar pago de cuota'
              }}
            </template>

            <template v-else>
              {{
                form.tipo_pago === 'qr'
                  ? 'Generar QR'
                  : 'Registrar pago'
              }}
            </template>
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
