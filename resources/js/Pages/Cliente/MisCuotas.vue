<script setup>
import {
  Head,
  router,
} from '@inertiajs/vue3';
import {
  computed,
  ref,
} from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import TableSearch from '@/Components/TableSearch.vue';
import { useTableSearch } from '@/Composables/useTableSearch';

const props = defineProps({
  planes: {
    type: Array,
    default: () => [],
  },
  resumen: {
    type: Object,
    default: () => ({
      planes_activos: 0,
      cuotas_pendientes: 0,
      cuotas_vencidas: 0,
      cuotas_pagadas: 0,
      saldo_pendiente: 0,
    }),
  },
  cliente: {
    type: Object,
    default: null,
  },
  num: {
    type: Number,
    default: 0,
  },
});

const generandoId = ref(null);

const {
  query: busqueda,
  filteredItems: planesFiltrados,
  totalItems: totalPlanes,
  filteredCount: planesEncontrados,
} = useTableSearch(
  () => props.planes,
  plan => [
    plan.id,
    plan.id_pedido,
    plan.fecha_inicio,
    plan.total_deuda,
    plan.saldo_pendiente,
    plan.estado_plan,
    (plan.pedido?.detalles || []).flatMap(detalle => [
      detalle.producto?.nombre,
      detalle.producto?.codigo_qr,
    ]),
    (plan.cuotas || []).flatMap(cuota => [
      cuota.id,
      cuota.numero_cuota,
      cuota.fecha_vencimiento,
      cuota.monto,
      cuota.estado_cuota,
      cuota.estado_visual,
      cuota.fecha_pago,
      cuota.transaccion_qr?.estado,
    ]),
  ],
);

const nombreCliente = computed(() => {
  if (!props.cliente) return 'Cliente';

  return [
    props.cliente.nombre,
    props.cliente.apellido,
  ]
    .filter(Boolean)
    .join(' ')
    .trim() || props.cliente.email || 'Cliente';
});

function money(valor) {
  return new Intl.NumberFormat('es-BO', {
    style: 'currency',
    currency: 'BOB',
    minimumFractionDigits: 2,
  }).format(Number(valor || 0));
}

function fecha(valor) {
  if (!valor) return '—';

  const [year, month, day] = String(valor)
    .slice(0, 10)
    .split('-');

  return year && month && day
    ? `${day}/${month}/${year}`
    : valor;
}

function claseEstado(estado) {
  const clases = {
    pagada: 'badge-success',
    vencida: 'badge-danger',
    pendiente: 'badge-warning',
  };

  return clases[estado] || 'badge-secondary';
}

function textoEstado(cuota) {
  if (cuota.estado_visual === 'pagada') {
    return 'Pagada';
  }

  if (cuota.estado_visual === 'vencida') {
    return cuota.dias_atraso > 0
      ? `Vencida (${cuota.dias_atraso} días)`
      : 'Vencida';
  }

  return 'Pendiente';
}

function nombresProductos(plan) {
  const productos = (
    plan.pedido?.detalles || []
  )
    .map(detalle => detalle.producto?.nombre)
    .filter(Boolean);

  return productos.length
    ? productos.join(', ')
    : 'Sin detalle disponible';
}

function generarQr(cuota) {
  if (
    !cuota.puede_pagar
    || generandoId.value !== null
  ) {
    return;
  }

  generandoId.value = cuota.id;

  router.post(
    route('mis-cuotas.pagarQR', cuota.id),
    {},
    {
      preserveScroll: true,
      onFinish: () => {
        generandoId.value = null;
      },
    },
  );
}
</script>

<template>
  <Head title="Mis cuotas - Distribuidora Carla" />

  <AppLayout>
    <section class="content">
      <div class="container-fluid">
        <div class="card card-outline card-primary">
          <div class="card-header">
            <h1 class="card-title mb-0">
              <i class="fas fa-file-invoice-dollar mr-2"></i>
              <b>MIS CUOTAS</b>
            </h1>
          </div>

          <div class="card-body">
            <div class="alert alert-info">
              <i class="fas fa-user-shield mr-1"></i>
              <strong>{{ nombreCliente }}</strong>,
              aquí se muestran únicamente las cuotas
              asociadas a tus propios pedidos. El único
              método habilitado es el pago mediante QR.
            </div>

            <div class="row">
              <div class="col-6 col-lg-3">
                <div class="small-box bg-info">
                  <div class="inner">
                    <h3>{{ resumen.planes_activos }}</h3>
                    <p>Planes activos</p>
                  </div>
                  <div class="icon">
                    <i class="fas fa-file-contract"></i>
                  </div>
                </div>
              </div>

              <div class="col-6 col-lg-3">
                <div class="small-box bg-warning">
                  <div class="inner">
                    <h3>{{ resumen.cuotas_pendientes }}</h3>
                    <p>Cuotas pendientes</p>
                  </div>
                  <div class="icon">
                    <i class="fas fa-clock"></i>
                  </div>
                </div>
              </div>

              <div class="col-6 col-lg-3">
                <div class="small-box bg-danger">
                  <div class="inner">
                    <h3>{{ resumen.cuotas_vencidas }}</h3>
                    <p>Cuotas vencidas</p>
                  </div>
                  <div class="icon">
                    <i class="fas fa-exclamation-triangle"></i>
                  </div>
                </div>
              </div>

              <div class="col-6 col-lg-3">
                <div class="small-box bg-success">
                  <div class="inner">
                    <h3 class="h4">
                      {{ money(resumen.saldo_pendiente) }}
                    </h3>
                    <p>Saldo pendiente</p>
                  </div>
                  <div class="icon">
                    <i class="fas fa-wallet"></i>
                  </div>
                </div>
              </div>
            </div>

            <TableSearch
              v-model="busqueda"
              input-id="buscar_mis_cuotas"
              placeholder="Buscar por plan, pedido, producto, estado, fecha o monto"
              :total="totalPlanes"
              :filtered="planesEncontrados"
              item-label="plan(es)"
            />

            <div
              v-for="plan in planesFiltrados"
              :key="plan.id"
              class="card card-outline card-secondary mt-3"
            >
              <div
                class="card-header d-flex flex-wrap
                       justify-content-between align-items-center"
              >
                <div>
                  <h2 class="h6 font-weight-bold mb-1">
                    Plan #{{ plan.id }}
                    — Pedido #{{ plan.id_pedido }}
                  </h2>

                  <div class="small text-muted">
                    Inicio: {{ fecha(plan.fecha_inicio) }}
                    · Productos: {{ nombresProductos(plan) }}
                  </div>
                </div>

                <div class="text-right mt-2 mt-md-0">
                  <div>
                    Total:
                    <strong>{{ money(plan.total_deuda) }}</strong>
                  </div>
                  <div>
                    Saldo:
                    <strong class="text-danger">
                      {{ money(plan.saldo_pendiente) }}
                    </strong>
                  </div>
                </div>
              </div>

              <div class="card-body p-0">
                <div class="table-responsive">
                  <table
                    class="table table-hover table-striped
                           table-bordered mb-0"
                  >
                    <thead>
                      <tr>
                        <th class="text-center">Cuota</th>
                        <th>Vencimiento</th>
                        <th>Monto</th>
                        <th>Estado</th>
                        <th>Fecha de pago</th>
                        <th>QR</th>
                        <th class="text-center">Acción</th>
                      </tr>
                    </thead>

                    <tbody>
                      <tr
                        v-for="cuota in plan.cuotas"
                        :key="cuota.id"
                      >
                        <td class="text-center">
                          #{{ cuota.numero_cuota }}
                        </td>
                        <td>{{ fecha(cuota.fecha_vencimiento) }}</td>
                        <td>
                          <strong>{{ money(cuota.monto) }}</strong>
                        </td>
                        <td>
                          <span
                            class="badge"
                            :class="
                              claseEstado(cuota.estado_visual)
                            "
                          >
                            {{ textoEstado(cuota) }}
                          </span>
                        </td>
                        <td>{{ fecha(cuota.fecha_pago) }}</td>
                        <td>
                          <span
                            v-if="
                              cuota.transaccion_qr
                              && [
                                'solicitado',
                                'qr_generado',
                              ].includes(
                                cuota.transaccion_qr.estado
                              )
                            "
                            class="badge badge-info"
                          >
                            QR generado
                          </span>
                          <span
                            v-else-if="
                              cuota.estado_visual === 'pagada'
                            "
                            class="badge badge-success"
                          >
                            Confirmado
                          </span>
                          <span v-else class="text-muted">—</span>
                        </td>
                        <td class="text-center text-nowrap">
                          <button
                            v-if="cuota.puede_pagar"
                            type="button"
                            class="btn btn-primary btn-sm"
                            :disabled="generandoId !== null"
                            @click="generarQr(cuota)"
                          >
                            <i
                              :class="
                                generandoId === cuota.id
                                  ? 'fas fa-spinner fa-spin mr-1'
                                  : 'fas fa-qrcode mr-1'
                              "
                            ></i>
                            {{
                              cuota.transaccion_qr
                                ? 'Generar nuevo QR'
                                : 'Pagar con QR'
                            }}
                          </button>

                          <span
                            v-else
                            class="text-success font-weight-bold"
                          >
                            <i class="fas fa-check-circle mr-1"></i>
                            Pagada
                          </span>
                        </td>
                      </tr>

                      <tr v-if="!plan.cuotas?.length">
                        <td
                          colspan="7"
                          class="text-center text-muted py-3"
                        >
                          Este plan no tiene cuotas activas.
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            <div
              v-if="!planesFiltrados.length"
              class="text-center py-5"
            >
              <i
                class="fas fa-file-invoice-dollar
                       fa-4x text-muted mb-3"
              ></i>
              <h2 class="h5">
                {{ totalPlanes
                  ? 'No se encontraron planes o cuotas.'
                  : 'No tienes planes de pago activos'
                }}
              </h2>
              <p class="text-muted mb-0">
                {{ totalPlanes
                  ? 'Prueba con otro término o limpia la búsqueda.'
                  : 'Cuando un pedido tenga un plan de pago, sus cuotas aparecerán aquí.'
                }}
              </p>
            </div>
          </div>
        </div>
      </div>
    </section>
  </AppLayout>
</template>

<style scoped>
.small-box .inner h3 {
  overflow-wrap: anywhere;
}

.table th {
  white-space: nowrap;
}
</style>
