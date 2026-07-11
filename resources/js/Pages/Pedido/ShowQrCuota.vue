<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps({
  cuota: {
    type: Object,
    required: true,
  },
  qrImage: {
    type: String,
    default: null,
  },
  montoQr: {
    type: Number,
    required: true,
  },
  montoObjetivo: {
    type: Number,
    required: true,
  },
  modoPago: {
    type: String,
    default: 'real',
  },
  paymentNumber: {
    type: String,
    default: '',
  },
});

function formatMoney(value) {
  return new Intl.NumberFormat('es-BO', {
    style: 'currency',
    currency: 'BOB',
    minimumFractionDigits: 2,
  }).format(Number(value || 0));
}
</script>

<template>
  <Head title="QR Cuota" />

  <AppLayout title="Pago de cuota con QR">
    <div class="container py-4">
      <div class="row justify-content-center">
        <div class="col-12 col-md-7 col-lg-5">
          <div class="text-center mb-4">
            <h2 class="fw-bold text-dark">
              Pago con QR PagoFácil
            </h2>

            <p class="text-muted mb-1">
              Pedido #{{ cuota.plan_pago?.pedido?.id }}
              – Cuota #{{ cuota.numero_cuota }}
            </p>
          </div>

          <div class="card shadow border-0 rounded-3">
            <div class="card-body p-4 text-center">
              <div
                v-if="modoPago === 'real'"
                class="alert alert-success text-start"
              >
                <b>Modo real:</b>
                el QR cobra exactamente
                {{ formatMoney(montoQr) }}.
              </div>

              <div
                v-else
                class="alert alert-warning text-start"
              >
                <b>Modo académico:</b>
                PagoFácil realizará una transacción real de
                {{ formatMoney(montoQr) }}. Para la demostración
                académica, al confirmarse se aplicará a la cuota
                el monto comercial de
                {{ formatMoney(montoObjetivo) }}.
              </div>

              <div class="mb-4 d-flex justify-content-center gap-2 flex-wrap">
                <span class="badge rounded-pill bg-primary px-3 py-2">
                  Cuota {{ cuota.numero_cuota }}
                </span>

                <span
                  v-if="cuota.pagofacil_transaction_id"
                  class="badge rounded-pill bg-info px-3 py-2"
                >
                  ID: {{ cuota.pagofacil_transaction_id }}
                </span>
              </div>

              <div class="d-flex justify-content-center mb-4">
                <div
                  v-if="qrImage"
                  class="border rounded bg-white shadow-sm p-2"
                >
                  <img
                    :src="'data:image/png;base64,' + qrImage"
                    alt="QR PagoFácil"
                    class="img-fluid"
                    style="max-width: 320px; height: auto;"
                  />
                </div>

                <div
                  v-else
                  class="bg-light border rounded d-flex flex-column align-items-center justify-content-center"
                  style="width: 300px; height: 300px;"
                >
                  <div
                    class="spinner-border text-secondary mb-2"
                    role="status"
                  ></div>

                  <span class="small text-muted">
                    Generando QR...
                  </span>
                </div>
              </div>

              <div class="border-top pt-3 text-start">
                <div class="d-flex justify-content-between mb-1">
                  <span class="text-muted">
                    Monto de la cuota:
                  </span>

                  <b>{{ formatMoney(montoObjetivo) }}</b>
                </div>

                <div class="d-flex justify-content-between mb-1">
                  <span class="text-muted">
                    Monto del QR:
                  </span>

                  <b>{{ formatMoney(montoQr) }}</b>
                </div>

                <div
                  v-if="paymentNumber"
                  class="small text-muted text-break mt-2"
                >
                  Referencia: {{ paymentNumber }}
                </div>
              </div>

              <Link
                :href="route('pedido.index')"
                class="btn btn-primary w-100 mt-4"
              >
                Volver a pedidos
              </Link>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
