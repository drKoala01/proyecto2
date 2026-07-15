<script setup>
import {
  Head,
  Link,
} from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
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
    default: 0,
  },
  montoObjetivo: {
    type: Number,
    default: 0,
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

function money(valor) {
  return new Intl.NumberFormat('es-BO', {
    style: 'currency',
    currency: 'BOB',
    minimumFractionDigits: 2,
  }).format(Number(valor || 0));
}
</script>

<template>
  <Head title="Pago QR de cuota" />

  <AppLayout>
    <section class="content">
      <div class="container-fluid">
        <div class="row justify-content-center">
          <div class="col-12 col-md-8 col-lg-6">
            <div class="card card-outline card-primary">
              <div class="card-header text-center">
                <h1 class="h5 font-weight-bold mb-1">
                  Pago de cuota con QR PagoFácil
                </h1>
                <div class="text-muted">
                  Pedido
                  #{{ cuota.plan_pago?.pedido?.id }}
                  — Cuota #{{ cuota.numero_cuota }}
                </div>
              </div>

              <div class="card-body text-center">
                <div
                  v-if="modoPago === 'academico'"
                  class="alert alert-info text-left"
                >
                  <strong>Modo académico:</strong>
                  el sistema aplicará
                  {{ money(montoObjetivo) }}
                  a la cuota, mientras el QR realizará
                  un cobro real controlado de
                  {{ money(montoQr) }}.
                </div>

                <div
                  v-else
                  class="alert alert-success text-left"
                >
                  El QR fue generado por el monto total
                  de la cuota:
                  <strong>{{ money(montoObjetivo) }}</strong>.
                </div>

                <div class="qr-wrapper mx-auto mb-4">
                  <img
                    v-if="qrImage"
                    :src="`data:image/png;base64,${qrImage}`"
                    alt="Código QR para pagar la cuota"
                    class="img-fluid"
                  >

                  <div v-else class="qr-placeholder">
                    <i
                      class="fas fa-spinner fa-spin
                             fa-3x text-primary"
                    ></i>
                    <span class="mt-3">Generando QR...</span>
                  </div>
                </div>

                <div class="table-responsive">
                  <table class="table table-bordered">
                    <tbody>
                      <tr>
                        <th class="text-left">
                          Monto comercial de la cuota
                        </th>
                        <td class="text-right font-weight-bold">
                          {{ money(montoObjetivo) }}
                        </td>
                      </tr>
                      <tr>
                        <th class="text-left">
                          Monto solicitado en el QR
                        </th>
                        <td class="text-right font-weight-bold">
                          {{ money(montoQr) }}
                        </td>
                      </tr>
                      <tr>
                        <th class="text-left">
                          Identificador de pago
                        </th>
                        <td class="text-right">
                          {{ paymentNumber || '—' }}
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>

                <p class="text-muted">
                  Después de realizar el pago, PagoFácil
                  notificará al sistema. Al volver a
                  <strong>Mis cuotas</strong> podrás comprobar
                  el estado actualizado.
                </p>

                <Link
                  :href="route('mis-cuotas.index')"
                  class="btn btn-primary btn-block"
                >
                  <i class="fas fa-arrow-left mr-1"></i>
                  Volver a Mis cuotas
                </Link>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  </AppLayout>
</template>

<style scoped>
.qr-wrapper {
  width: min(100%, 360px);
  min-height: 320px;
  padding: 12px;
  border: 1px solid var(--dc-border, #dee2e6);
  border-radius: 8px;
  background: #fff;
}

.qr-placeholder {
  min-height: 294px;
  display: flex;
  flex-direction: column;
  justify-content: center;
  align-items: center;
}
</style>
