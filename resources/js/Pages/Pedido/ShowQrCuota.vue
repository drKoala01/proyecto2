<script setup>
import { Head, Link } from '@inertiajs/vue3';

import {

  onBeforeUnmount,

  onMounted,

  ref,

} from 'vue';

import axios from 'axios';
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



const pagoConfirmado = ref(false);

const verificandoPago = ref(false);



let temporizadorEstado = null;



function detenerConsultaEstado() {

  if (temporizadorEstado !== null) {

    window.clearInterval(temporizadorEstado);

    temporizadorEstado = null;

  }

}





function mostrarConfirmacionPago() {

  if (

    document.getElementById(

      'pago-confirmado-overlay',

    )

  ) {

    return;

  }



  const overlay = document.createElement('div');



  overlay.id = 'pago-confirmado-overlay';



  overlay.style.cssText = [

    'position: fixed',

    'inset: 0',

    'z-index: 99999',

    'display: flex',

    'align-items: center',

    'justify-content: center',

    'padding: 20px',

    'background: rgba(0, 0, 0, 0.60)',

  ].join(';');



  const tarjeta = document.createElement('div');



  tarjeta.style.cssText = [

    'width: 100%',

    'max-width: 430px',

    'padding: 38px 30px',

    'background: white',

    'border-radius: 16px',

    'box-shadow: 0 20px 60px rgba(0,0,0,.30)',

    'text-align: center',

    'font-family: Arial, sans-serif',

  ].join(';');



  tarjeta.innerHTML = `

    <div style="

      width: 88px;

      height: 88px;

      margin: 0 auto 22px;

      border-radius: 50%;

      display: flex;

      align-items: center;

      justify-content: center;

      background: #198754;

      color: white;

      font-size: 52px;

      font-weight: bold;

    ">

      ✓

    </div>



    <h2 style="

      margin: 0 0 14px;

      color: #198754;

      font-size: 25px;

      font-weight: 700;

    ">

      ¡Pago realizado correctamente!

    </h2>



    <p style="

      margin: 0 0 25px;

      color: #606770;

      font-size: 16px;

      line-height: 1.5;

    ">

      La cuota fue confirmada y registrada

      correctamente en el sistema.

    </p>



    <button

      type="button"

      id="cerrar-pago-confirmado"

      style="

        width: 100%;

        padding: 12px 20px;

        border: 0;

        border-radius: 7px;

        background: #198754;

        color: white;

        font-size: 16px;

        font-weight: 600;

        cursor: pointer;

      "

    >

      Cerrar

    </button>

  `;



  overlay.appendChild(tarjeta);

  document.body.appendChild(overlay);



  document

    .getElementById('cerrar-pago-confirmado')

    .addEventListener('click', () => {

      window.location.href =

        window.location.pathname.replace(

          /\/cuotas\/\d+\/pagar-qr\/?$/,

          '/pedido',

        );

    });

}



async function consultarEstadoPagoCuota() {

  if (

    pagoConfirmado.value

    || verificandoPago.value

  ) {

    return;

  }



  const pedidoId =

    props.cuota.plan_pago?.pedido?.id;



  if (!pedidoId) {

    console.error(

      'No se encontró el pedido asociado a la cuota.',

    );

    return;

  }



  verificandoPago.value = true;



  try {

    const urlEstado =

      window.location.pathname.replace(

        /\/cuotas\/\d+\/pagar-qr\/?$/,

        `/pedidos/${pedidoId}/estado-pagofacil`,

      );



    const respuesta = await axios.get(

      urlEstado,

      {

        params: {

          payment_number:

            props.paymentNumber,

        },

        headers: {

          Accept: 'application/json',

        },

      },

    );



    if (respuesta.data.pagado === true) {

      pagoConfirmado.value = true;

      mostrarConfirmacionPago();

      detenerConsultaEstado();

    }

  } catch (error) {

    console.error(

      'No se pudo consultar el estado de la cuota.',

      error,

    );

  } finally {

    verificandoPago.value = false;

  }

}



onMounted(() => {

  consultarEstadoPagoCuota();



  temporizadorEstado = window.setInterval(

    consultarEstadoPagoCuota,

    3000,

  );

});



onBeforeUnmount(() => {

  detenerConsultaEstado();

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


    <div

      v-if="false"

      class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center p-3"

      style="z-index: 2000; background: rgba(0, 0, 0, 0.55);"

    >

      <div

        class="card border-0 shadow-lg text-center"

        style="width: 100%; max-width: 430px;"

      >

        <div class="card-body p-4 p-md-5">

          <div

            class="d-flex align-items-center justify-content-center mx-auto mb-4 rounded-circle bg-success text-white"

            style="width: 90px; height: 90px; font-size: 52px;"

          >

            ✓

          </div>



          <h3 class="fw-bold text-success mb-3">

            ¡Pago de cuota realizado correctamente!

          </h3>



          <p class="text-muted mb-2">

            La cuota #{{ cuota.numero_cuota }}

            del pedido

            #{{ cuota.plan_pago?.pedido?.id }}

            fue confirmada y registrada.

          </p>



          <p class="fw-bold mb-4">

            Monto aplicado:

            {{ formatMoney(montoObjetivo) }}

          </p>



          <Link

            :href="route('pedido.index')"

            class="btn btn-success w-100"

          >

            Cerrar

          </Link>

        </div>

      </div>

    </div>



  </AppLayout>
</template>
