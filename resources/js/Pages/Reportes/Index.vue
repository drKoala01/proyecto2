<script setup>
import { Head, router, usePage } from '@inertiajs/vue3';
import { Chart, registerables } from 'chart.js';
import { nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import NoPermiso from '@/Components/NoPermiso.vue';

Chart.register(...registerables);

const props = defineProps({
  filtros: { type: Object, default: () => ({}) },
  productos: { type: Array, default: () => [] },
  cantidadPedidos: Number,
  cantidadCompras: Number,
  cantidadProductos: Number,
  cantidadUsuarios: Number,
  totalVendido: Number,
  totalComprado: Number,
  totalPagado: Number,
  saldoPendiente: Number,
  cuotasPendientes: Number,
  cuotasVencidasCantidad: Number,
  cantidadVisitas: Number,
  mes: { type: Array, default: () => [] },
  cantidad: { type: Array, default: () => [] },
  productosTop: { type: Array, default: () => [] },
  stockBajo: { type: Array, default: () => [] },
  inventarioResumen: { type: Array, default: () => [] },
  comprasDetalle: { type: Array, default: () => [] },
  ventasDetalle: { type: Array, default: () => [] },
  pagosDetalle: { type: Array, default: () => [] },
  planesDetalle: { type: Array, default: () => [] },
  cuotasVencidas: { type: Array, default: () => [] },
  loginAceptados: Number,
  loginFallados: Number,
  ultimosAccesos: { type: Array, default: () => [] },
  recursosMasAccedidos: { type: Array, default: () => [] },
});

const page = usePage();
const graficoPedidosRef = ref(null);
const graficoRecursosRef = ref(null);
let graficoPedidos = null;
let graficoRecursos = null;

const formulario = reactive({
  fecha_desde: props.filtros?.fecha_desde ?? '',
  fecha_hasta: props.filtros?.fecha_hasta ?? '',
  producto_id: props.filtros?.producto_id ?? '',
});

const can = funcionalidad => Boolean(
  page.props.auth?.privilegios?.[funcionalidad]?.leer
);

const money = value => `Bs ${Number(value || 0).toFixed(2)}`;

const date = value => {
  if (!value) return '—';

  const [year, month, day] = String(value).slice(0, 10).split('-');
  return year && month && day ? `${day}/${month}/${year}` : value;
};

const badgeClass = estado => {
  const value = String(estado || '').toLowerCase();

  if (['pagado', 'finalizado', 'entregado', 'registrada'].includes(value)) {
    return 'badge-success';
  }

  if (['pendiente', 'pago parcial', 'en curso', 'plan de pago'].includes(value)) {
    return 'badge-warning';
  }

  if (['cancelado', 'vencido', 'fallado'].includes(value)) {
    return 'badge-danger';
  }

  return 'badge-secondary';
};

function aplicarFiltros() {
  router.get(
    route('reportes.index'),
    {
      fecha_desde: formulario.fecha_desde || undefined,
      fecha_hasta: formulario.fecha_hasta || undefined,
      producto_id: formulario.producto_id || undefined,
    },
    {
      preserveState: true,
      preserveScroll: true,
      replace: true,
    },
  );
}

function limpiarFiltros() {
  formulario.fecha_desde = '';
  formulario.fecha_hasta = '';
  formulario.producto_id = '';

  router.get(
    route('reportes.index'),
    {},
    {
      preserveState: true,
      preserveScroll: true,
      replace: true,
    },
  );
}

function imprimir() {
  window.print();
}

function destruirGraficos() {
  graficoPedidos?.destroy();
  graficoRecursos?.destroy();
  graficoPedidos = null;
  graficoRecursos = null;
}

async function renderizarGraficos() {
  await nextTick();
  destruirGraficos();

  if (!can('Reportes')) return;

  if (graficoPedidosRef.value && props.mes.length) {
    graficoPedidos = new Chart(graficoPedidosRef.value, {
      type: 'bar',
      data: {
        labels: props.mes,
        datasets: [
          {
            label: 'Pedidos por mes',
            data: props.cantidad,
            borderWidth: 1,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: {
            beginAtZero: true,
            ticks: { precision: 0 },
          },
        },
      },
    });
  }

  if (graficoRecursosRef.value && props.recursosMasAccedidos.length) {
    graficoRecursos = new Chart(graficoRecursosRef.value, {
      type: 'bar',
      data: {
        labels: props.recursosMasAccedidos.map(item => item.nombre),
        datasets: [
          {
            label: 'Visitas por recurso',
            data: props.recursosMasAccedidos.map(item => item.visitas),
            borderWidth: 1,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: {
            beginAtZero: true,
            ticks: { precision: 0 },
          },
        },
      },
    });
  }
}

watch(
  () => props.filtros,
  filtros => {
    formulario.fecha_desde = filtros?.fecha_desde ?? '';
    formulario.fecha_hasta = filtros?.fecha_hasta ?? '';
    formulario.producto_id = filtros?.producto_id ?? '';
  },
  { deep: true },
);

watch(
  [
    () => props.mes,
    () => props.cantidad,
    () => props.recursosMasAccedidos,
  ],
  renderizarGraficos,
  { deep: true, immediate: true },
);

onBeforeUnmount(destruirGraficos);
</script>

<template>
  <Head title="Reportes - Distribuidora Carla" />

  <AppLayout>
    <section v-if="can('Reportes')" class="content report-page">
      <div class="container-fluid">
        <div class="card card-outline card-primary no-print">
          <div class="card-header">
            <h3 class="card-title mb-0">
              <i class="fas fa-filter mr-2"></i>
              Filtros del reporte
            </h3>
          </div>

          <form class="card-body" @submit.prevent="aplicarFiltros">
            <div class="form-row align-items-end">
              <div class="form-group col-md-3">
                <label for="fecha_desde">Fecha desde</label>
                <input
                  id="fecha_desde"
                  v-model="formulario.fecha_desde"
                  type="date"
                  class="form-control"
                >
              </div>

              <div class="form-group col-md-3">
                <label for="fecha_hasta">Fecha hasta</label>
                <input
                  id="fecha_hasta"
                  v-model="formulario.fecha_hasta"
                  type="date"
                  class="form-control"
                >
              </div>

              <div class="form-group col-md-4">
                <label for="producto_id">Producto</label>
                <select
                  id="producto_id"
                  v-model="formulario.producto_id"
                  class="form-control"
                >
                  <option value="">Todos los productos</option>
                  <option
                    v-for="producto in productos"
                    :key="producto.id"
                    :value="producto.id"
                  >
                    {{ producto.nombre }}
                  </option>
                </select>
              </div>

              <div class="form-group col-md-2 d-flex">
                <button type="submit" class="btn btn-primary mr-2 flex-fill">
                  <i class="fas fa-search mr-1"></i>
                  Aplicar
                </button>

                <button
                  type="button"
                  class="btn btn-outline-secondary flex-fill"
                  title="Limpiar filtros"
                  @click="limpiarFiltros"
                >
                  <i class="fas fa-eraser"></i>
                </button>
              </div>
            </div>

            <div class="d-flex justify-content-end">
              <button type="button" class="btn btn-dark" @click="imprimir">
                <i class="fas fa-print mr-1"></i>
                Imprimir reporte
              </button>
            </div>
          </form>
        </div>

        <div class="row">
          <div class="col-xl-3 col-md-6">
            <div class="small-box bg-info">
              <div class="inner">
                <h3>{{ cantidadPedidos ?? 0 }}</h3>
                <p>Pedidos registrados</p>
              </div>
              <div class="icon"><i class="ion ion-bag"></i></div>
            </div>
          </div>

          <div class="col-xl-3 col-md-6">
            <div class="small-box bg-success">
              <div class="inner">
                <h3>{{ money(totalVendido) }}</h3>
                <p>Ventas en pedidos</p>
              </div>
              <div class="icon"><i class="ion ion-stats-bars"></i></div>
            </div>
          </div>

          <div class="col-xl-3 col-md-6">
            <div class="small-box bg-teal">
              <div class="inner">
                <h3>{{ money(totalPagado) }}</h3>
                <p>Pagos confirmados</p>
              </div>
              <div class="icon"><i class="ion ion-cash"></i></div>
            </div>
          </div>

          <div class="col-xl-3 col-md-6">
            <div class="small-box bg-warning">
              <div class="inner">
                <h3>{{ money(saldoPendiente) }}</h3>
                <p>Saldo por cobrar</p>
              </div>
              <div class="icon"><i class="ion ion-alert-circled"></i></div>
            </div>
          </div>
        </div>

        <div class="row">
          <div class="col-xl-3 col-md-6">
            <div class="small-box bg-secondary">
              <div class="inner">
                <h3>{{ cantidadCompras ?? 0 }}</h3>
                <p>Compras registradas</p>
              </div>
              <div class="icon"><i class="ion ion-archive"></i></div>
            </div>
          </div>

          <div class="col-xl-3 col-md-6">
            <div class="small-box bg-primary">
              <div class="inner">
                <h3>{{ money(totalComprado) }}</h3>
                <p>Total comprado</p>
              </div>
              <div class="icon"><i class="ion ion-card"></i></div>
            </div>
          </div>

          <div class="col-xl-3 col-md-6">
            <div class="small-box bg-danger">
              <div class="inner">
                <h3>{{ cuotasPendientes ?? 0 }}</h3>
                <p>Cuotas pendientes</p>
              </div>
              <div class="icon"><i class="ion ion-calendar"></i></div>
            </div>
          </div>

          <div class="col-xl-3 col-md-6">
            <div class="small-box bg-maroon">
              <div class="inner">
                <h3>{{ cuotasVencidasCantidad ?? 0 }}</h3>
                <p>Cuotas vencidas</p>
              </div>
              <div class="icon"><i class="ion ion-clock"></i></div>
            </div>
          </div>
        </div>

        <div class="row">
          <section class="col-lg-6 mb-4">
            <div class="card h-100">
              <div class="card-header">
                <h4 class="card-title mb-0">Pedidos por mes</h4>
              </div>
              <div class="card-body chart-container">
                <canvas v-if="mes.length" ref="graficoPedidosRef"></canvas>
                <p v-else class="text-muted mb-0">No hay pedidos para los filtros seleccionados.</p>
              </div>
            </div>
          </section>

          <section class="col-lg-6 mb-4 no-print">
            <div class="card h-100">
              <div class="card-header">
                <h4 class="card-title mb-0">Recursos más accedidos</h4>
              </div>
              <div class="card-body chart-container">
                <canvas
                  v-if="recursosMasAccedidos.length"
                  ref="graficoRecursosRef"
                ></canvas>
                <p v-else class="text-muted mb-0">Todavía no existen visitas registradas.</p>
              </div>
            </div>
          </section>
        </div>

        <section class="card card-outline card-info">
          <div class="card-header">
            <h4 class="card-title mb-0">Resumen de inventario</h4>
          </div>
          <div class="card-body table-responsive p-0">
            <table class="table table-hover table-striped mb-0">
              <thead>
                <tr>
                  <th>Producto</th>
                  <th>Entradas</th>
                  <th>Salidas</th>
                  <th>Movimientos</th>
                  <th>Stock actual</th>
                  <th>Stock mínimo</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in inventarioResumen" :key="item.id">
                  <td>{{ item.producto }}</td>
                  <td>{{ item.entradas }}</td>
                  <td>{{ item.salidas }}</td>
                  <td>{{ item.movimientos }}</td>
                  <td>
                    <strong>{{ item.stock_actual }}</strong>
                  </td>
                  <td>{{ item.stock_minimo }}</td>
                </tr>
                <tr v-if="!inventarioResumen.length">
                  <td colspan="6" class="text-center text-muted">No hay datos de inventario.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <div class="row">
          <section class="col-xl-6 mb-4">
            <div class="card card-outline card-primary h-100">
              <div class="card-header">
                <h4 class="card-title mb-0">Detalle de compras</h4>
              </div>
              <div class="card-body table-responsive p-0">
                <table class="table table-hover table-sm mb-0">
                  <thead>
                    <tr>
                      <th>Compra</th>
                      <th>Fecha</th>
                      <th>Producto</th>
                      <th>Cantidad</th>
                      <th>P/U</th>
                      <th>Subtotal</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="item in comprasDetalle" :key="`${item.compra_id}-${item.producto}`">
                      <td>#{{ item.compra_id }}</td>
                      <td>{{ date(item.fecha_compra) }}</td>
                      <td>{{ item.producto }}</td>
                      <td>{{ item.cantidad }}</td>
                      <td>{{ money(item.precio_compra) }}</td>
                      <td>{{ money(item.subtotal) }}</td>
                    </tr>
                    <tr v-if="!comprasDetalle.length">
                      <td colspan="6" class="text-center text-muted">No hay compras para los filtros seleccionados.</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </section>

          <section class="col-xl-6 mb-4">
            <div class="card card-outline card-success h-100">
              <div class="card-header">
                <h4 class="card-title mb-0">Detalle de ventas</h4>
              </div>
              <div class="card-body table-responsive p-0">
                <table class="table table-hover table-sm mb-0">
                  <thead>
                    <tr>
                      <th>Pedido</th>
                      <th>Fecha</th>
                      <th>Producto</th>
                      <th>Cantidad</th>
                      <th>P/U</th>
                      <th>Subtotal</th>
                      <th>Estado</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="item in ventasDetalle" :key="`${item.pedido_id}-${item.producto}`">
                      <td>#{{ item.pedido_id }}</td>
                      <td>{{ date(item.fecha_pedido) }}</td>
                      <td>{{ item.producto }}</td>
                      <td>{{ item.cantidad }}</td>
                      <td>{{ money(item.precio_venta) }}</td>
                      <td>{{ money(item.subtotal) }}</td>
                      <td>
                        <span class="badge" :class="badgeClass(item.estado_pedido)">
                          {{ item.estado_pedido }}
                        </span>
                      </td>
                    </tr>
                    <tr v-if="!ventasDetalle.length">
                      <td colspan="7" class="text-center text-muted">No hay ventas para los filtros seleccionados.</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </section>
        </div>

        <section class="card card-outline card-success">
          <div class="card-header">
            <h4 class="card-title mb-0">Pagos registrados</h4>
          </div>
          <div class="card-body table-responsive p-0">
            <table class="table table-hover table-sm mb-0">
              <thead>
                <tr>
                  <th>Pago</th>
                  <th>Pedido</th>
                  <th>Cuota</th>
                  <th>Fecha</th>
                  <th>Método</th>
                  <th>Monto</th>
                  <th>Estado</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in pagosDetalle" :key="item.pago_id">
                  <td>#{{ item.pago_id }}</td>
                  <td>{{ item.id_pedido ? `#${item.id_pedido}` : '—' }}</td>
                  <td>{{ item.id_cuota ? `#${item.id_cuota}` : '—' }}</td>
                  <td>{{ date(item.fecha_pago) }}</td>
                  <td>{{ item.tipo_pago || '—' }}</td>
                  <td>{{ money(item.monto) }}</td>
                  <td>
                    <span class="badge" :class="badgeClass(item.estado_pago)">
                      {{ item.estado_pago }}
                    </span>
                  </td>
                </tr>
                <tr v-if="!pagosDetalle.length">
                  <td colspan="7" class="text-center text-muted">No hay pagos para los filtros seleccionados.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <div class="row">
          <section class="col-xl-7 mb-4">
            <div class="card card-outline card-warning h-100">
              <div class="card-header">
                <h4 class="card-title mb-0">Planes de pago</h4>
              </div>
              <div class="card-body table-responsive p-0">
                <table class="table table-hover table-sm mb-0">
                  <thead>
                    <tr>
                      <th>Plan</th>
                      <th>Pedido</th>
                      <th>Cuotas</th>
                      <th>Total</th>
                      <th>Saldo</th>
                      <th>Estado</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="item in planesDetalle" :key="item.plan_id">
                      <td>#{{ item.plan_id }}</td>
                      <td>#{{ item.id_pedido }}</td>
                      <td>{{ item.cantidad_cuotas }}</td>
                      <td>{{ money(item.total_deuda) }}</td>
                      <td>{{ money(item.saldo_pendiente) }}</td>
                      <td>
                        <span class="badge" :class="badgeClass(item.estado_plan)">
                          {{ item.estado_plan }}
                        </span>
                      </td>
                    </tr>
                    <tr v-if="!planesDetalle.length">
                      <td colspan="6" class="text-center text-muted">No hay planes de pago.</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </section>

          <section class="col-xl-5 mb-4">
            <div class="card card-outline card-danger h-100">
              <div class="card-header">
                <h4 class="card-title mb-0">Cuotas vencidas</h4>
              </div>
              <div class="card-body table-responsive p-0">
                <table class="table table-hover table-sm mb-0">
                  <thead>
                    <tr>
                      <th>Pedido</th>
                      <th>Cuota</th>
                      <th>Vencimiento</th>
                      <th>Monto</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="item in cuotasVencidas" :key="item.cuota_id">
                      <td>#{{ item.id_pedido }}</td>
                      <td>{{ item.numero_cuota }}</td>
                      <td>{{ date(item.fecha_vencimiento) }}</td>
                      <td>{{ money(item.monto) }}</td>
                    </tr>
                    <tr v-if="!cuotasVencidas.length">
                      <td colspan="4" class="text-center text-muted">No existen cuotas vencidas.</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </section>
        </div>

        <div class="row">
          <section class="col-lg-6 mb-4">
            <div class="card h-100">
              <div class="card-header">
                <h4 class="card-title mb-0">Productos más vendidos</h4>
              </div>
              <div class="card-body table-responsive p-0">
                <table class="table table-striped table-sm mb-0">
                  <thead>
                    <tr>
                      <th>Producto</th>
                      <th>Unidades</th>
                      <th>Importe</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="producto in productosTop" :key="producto.id">
                      <td>{{ producto.producto }}</td>
                      <td>{{ producto.total_vendido }}</td>
                      <td>{{ money(producto.importe_vendido) }}</td>
                    </tr>
                    <tr v-if="!productosTop.length">
                      <td colspan="3" class="text-center text-muted">No existen productos vendidos.</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </section>

          <section class="col-lg-6 mb-4">
            <div class="card h-100">
              <div class="card-header">
                <h4 class="card-title mb-0">Alerta de stock mínimo</h4>
              </div>
              <div class="card-body table-responsive p-0">
                <table class="table table-hover table-sm mb-0">
                  <thead>
                    <tr>
                      <th>Producto</th>
                      <th>Stock actual</th>
                      <th>Stock mínimo</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="item in stockBajo" :key="item.id">
                      <td>{{ item.nombre }}</td>
                      <td>{{ item.stock_actual }}</td>
                      <td>{{ item.stock_minimo }}</td>
                    </tr>
                    <tr v-if="!stockBajo.length">
                      <td colspan="3" class="text-center text-muted">No hay productos por debajo del mínimo.</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </section>
        </div>

        <div class="row no-print">
          <section class="col-lg-4 mb-4">
            <div class="small-box bg-success">
              <div class="inner">
                <h3>{{ loginAceptados ?? 0 }}</h3>
                <p>Login aceptados</p>
              </div>
              <div class="icon"><i class="fas fa-user-check"></i></div>
            </div>
          </section>

          <section class="col-lg-4 mb-4">
            <div class="small-box bg-danger">
              <div class="inner">
                <h3>{{ loginFallados ?? 0 }}</h3>
                <p>Login fallados</p>
              </div>
              <div class="icon"><i class="fas fa-user-times"></i></div>
            </div>
          </section>

          <section class="col-lg-4 mb-4">
            <div class="small-box bg-info">
              <div class="inner">
                <h3>{{ cantidadVisitas ?? 0 }}</h3>
                <p>Visitas registradas</p>
              </div>
              <div class="icon"><i class="fas fa-chart-line"></i></div>
            </div>
          </section>
        </div>

        <section class="card no-print">
          <div class="card-header">
            <h4 class="card-title mb-0">Bitácora de accesos recientes</h4>
          </div>
          <div class="card-body table-responsive p-0">
            <table class="table table-hover table-sm mb-0">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Usuario</th>
                  <th>Evento</th>
                  <th>Estado</th>
                  <th>IP</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="acceso in ultimosAccesos"
                  :key="`${acceso.fecha}-${acceso.email}-${acceso.evento}`"
                >
                  <td>{{ acceso.fecha }}</td>
                  <td>{{ acceso.usuario }}</td>
                  <td>{{ acceso.evento }}</td>
                  <td>{{ acceso.estado }}</td>
                  <td>{{ acceso.ip }}</td>
                </tr>
                <tr v-if="!ultimosAccesos.length">
                  <td colspan="5" class="text-center text-muted">Aún no hay registros de acceso.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>
    </section>

    <NoPermiso v-else mensaje="No tienes permisos para ver los reportes." />
  </AppLayout>
</template>

<style scoped>
.chart-container {
  position: relative;
  height: 320px;
  min-height: 320px;
  max-height: 320px;
  overflow: hidden;
}

.chart-container canvas {
  display: block;
  width: 100% !important;
  height: 100% !important;
  max-height: 320px !important;
}

.table th {
  white-space: nowrap;
}

@media print {
  .no-print {
    display: none !important;
  }

  .report-page {
    font-size: 11px;
  }

  .card {
    break-inside: avoid;
    box-shadow: none !important;
  }
}
</style>
