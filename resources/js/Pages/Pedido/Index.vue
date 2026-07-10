<script setup>
import { computed, ref } from 'vue';
import {
  Head,
  router,
  useForm,
  usePage,
} from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import NoPermiso from '@/Components/NoPermiso.vue';
import RegistrarPagoModal from './RegistrarPago.vue';
import PlanPagoModal from './PlanPago.vue';

const props = defineProps({
  pedidos: { type: Array, default: () => [] },
  clientes: { type: Array, default: () => [] },
  productos: { type: Array, default: () => [] },
});

const page = usePage();

const permisosPedido = computed(
  () => page.props.auth?.privilegios?.Pedido || {},
);
const permisosPago = computed(
  () => page.props.auth?.privilegios?.Pago || {},
);
const permisosPlan = computed(
  () => page.props.auth?.privilegios?.PlanPago || {},
);
const permisosCuota = computed(
  () => page.props.auth?.privilegios?.Cuota || {},
);

const canRead = computed(
  () => Boolean(permisosPedido.value.leer),
);
const canAdd = computed(
  () => Boolean(permisosPedido.value.agregar),
);
const canEdit = computed(
  () => Boolean(permisosPedido.value.modificar),
);
const canDelete = computed(
  () => Boolean(permisosPedido.value.borrar),
);
const canAddPayment = computed(
  () => Boolean(permisosPago.value.agregar),
);
const canAddPlan = computed(
  () => Boolean(permisosPlan.value.agregar),
);
const canModifyQuota = computed(
  () => Boolean(permisosCuota.value.modificar),
);

const showForm = ref(false);
const editando = ref(null);
const showDelete = ref(null);
const showDetails = ref(null);
const registrarPago = ref(null);
const planPago = ref(null);
const deleteProcessing = ref(false);

const productoId = ref('');
const cantidad = ref(1);
const precioVenta = ref(0);
const detalleError = ref('');

const estadosPedido = [
  { value: 'pendiente', label: 'Pendiente' },
  { value: 'confirmado', label: 'Confirmado' },
  { value: 'en preparacion', label: 'En preparación' },
  { value: 'enviado', label: 'Enviado' },
  { value: 'entregado', label: 'Entregado' },
  { value: 'cancelado', label: 'Cancelado' },
  { value: 'anulado', label: 'Anulado' },
];

function hoyLocal() {
  const fecha = new Date();
  const year = fecha.getFullYear();
  const month = String(fecha.getMonth() + 1).padStart(2, '0');
  const day = String(fecha.getDate()).padStart(2, '0');

  return `${year}-${month}-${day}`;
}

const fechaMaxima = hoyLocal();

const form = useForm({
  fecha_pedido: hoyLocal(),
  id_cliente: '',
  estado_pedido: 'pendiente',
  observacion: '',
  detalles: [],
});

const totalGeneral = computed(() =>
  Math.round(
    form.detalles.reduce(
      (total, item) =>
        total + Number(item.subtotal || 0),
      0,
    ) * 100,
  ) / 100,
);

const erroresFormulario = computed(() =>
  [...new Set(Object.values(form.errors || {}))],
);

function formatMoney(value) {
  return `Bs ${Number(value || 0).toFixed(2)}`;
}

function nombreCompleto(persona) {
  if (!persona) return 'No asignado';

  return `${persona.nombre || ''} ${persona.apellido || ''}`.trim()
    || `#${persona.id}`;
}

function estadoNormalizado(value) {
  return String(value || '').trim().toLowerCase();
}

function pedidoDescuentaStock(estado) {
  return !['cancelado', 'anulado'].includes(
    estadoNormalizado(estado),
  );
}

function tienePlanActivo(pedido) {
  return Boolean(pedido?.plan_pago);
}

function tienePagosActivos(pedido) {
  return (pedido?.pagos || []).some(
    pago => pago.state !== 'i',
  );
}

function tieneEntregaActiva(pedido) {
  return (pedido?.entregas || []).some(
    entrega => entrega.state !== 'i',
  );
}

function tieneTransaccionQr(pedido) {
  return Boolean(pedido?.pagofacil_transaction_id);
}

function pedidoEditable(pedido) {
  return !(
    tienePagosActivos(pedido)
    || tienePlanActivo(pedido)
    || tieneEntregaActiva(pedido)
    || tieneTransaccionQr(pedido)
  );
}

function motivoBloqueo(pedido) {
  if (tienePagosActivos(pedido)) {
    return 'El pedido tiene pagos registrados.';
  }

  if (tienePlanActivo(pedido)) {
    return 'El pedido tiene un plan de pago activo.';
  }

  if (tieneEntregaActiva(pedido)) {
    return 'El pedido tiene una entrega activa.';
  }

  if (tieneTransaccionQr(pedido)) {
    return 'El pedido tiene una transacción QR asociada.';
  }

  return '';
}

function puedeRegistrarPago(pedido) {
  if (!canAddPayment.value) return false;

  if (tienePlanActivo(pedido)) {
    return canModifyQuota.value;
  }

  return true;
}

function pedidoPagado(pedido) {
  return saldoPedido(pedido) <= 0
    || estadoNormalizado(pedido?.estado_pedido) === 'pagado';
}

function pedidoAceptaPago(pedido) {
  return !['cancelado', 'anulado'].includes(
    estadoNormalizado(pedido?.estado_pedido),
  );
}

function totalPagado(pedido) {
  return (pedido?.pagos || [])
    .filter(
      pago =>
        pago.state !== 'i'
        && estadoNormalizado(pago.estado_pago) === 'pagado',
    )
    .reduce(
      (total, pago) =>
        total + Number(pago.monto || 0),
      0,
    );
}

function saldoPedido(pedido) {
  return Math.max(
    0,
    Number(
      (
        Number(pedido?.total || 0)
        - totalPagado(pedido)
      ).toFixed(2),
    ),
  );
}

function seleccionarProducto() {
  detalleError.value = '';

  const producto = props.productos.find(
    item => Number(item.id) === Number(productoId.value),
  );

  precioVenta.value = producto
    ? Number(producto.precio_venta || 0)
    : 0;
}

function limpiarDetalleTemporal() {
  productoId.value = '';
  cantidad.value = 1;
  precioVenta.value = 0;
  detalleError.value = '';
}

function limpiarFormulario() {
  form.fecha_pedido = hoyLocal();
  form.id_cliente = '';
  form.estado_pedido = 'pendiente';
  form.observacion = '';
  form.detalles = [];
  form.clearErrors();
  limpiarDetalleTemporal();
}

function abrirCrear() {
  editando.value = null;
  limpiarFormulario();
  showForm.value = true;
}

function abrirEditar(pedido) {
  if (!pedidoEditable(pedido)) return;

  editando.value = pedido;

  form.fecha_pedido = String(
    pedido.fecha_pedido || hoyLocal(),
  ).slice(0, 10);

  form.id_cliente = pedido.id_cliente || '';

  const estado = estadoNormalizado(
    pedido.estado_pedido || 'pendiente',
  );

  form.estado_pedido = estado === 'en preparación'
    ? 'en preparacion'
    : estado;

  form.observacion = pedido.observacion || '';

  form.detalles = (pedido.detalles || []).map(detalle => ({
    id_producto: Number(detalle.id_producto),
    nombre:
      detalle.producto?.nombre
      || `Producto #${detalle.id_producto}`,
    cantidad: Number(detalle.cantidad || 1),
    precio_venta: Number(detalle.precio_venta || 0),
    subtotal: Number(detalle.subtotal || 0),
  }));

  form.clearErrors();
  limpiarDetalleTemporal();
  showForm.value = true;
}

function cerrarFormulario() {
  if (form.processing) return;

  showForm.value = false;
  editando.value = null;
  form.clearErrors();
  detalleError.value = '';
}

function cantidadOriginal(idProducto) {
  if (
    !editando.value
    || !pedidoDescuentaStock(
      editando.value.estado_pedido,
    )
  ) {
    return 0;
  }

  return (editando.value.detalles || [])
    .filter(
      detalle =>
        Number(detalle.id_producto)
        === Number(idProducto),
    )
    .reduce(
      (total, detalle) =>
        total + Number(detalle.cantidad || 0),
      0,
    );
}

function stockDisponible(producto) {
  return Number(producto?.stock_actual || 0)
    + cantidadOriginal(producto?.id);
}

function tieneMasDeDosDecimales(value) {
  return Math.abs(
    value * 100 - Math.round(value * 100),
  ) > 1e-8;
}

function agregarDetalle() {
  detalleError.value = '';

  const producto = props.productos.find(
    item => Number(item.id) === Number(productoId.value),
  );

  const cant = Number(cantidad.value);
  const precio = Number(precioVenta.value);

  if (!producto) {
    detalleError.value = 'Debe seleccionar un producto.';
    return;
  }

  if (!Number.isInteger(cant) || cant < 1) {
    detalleError.value =
      'La cantidad debe ser un número entero mayor o igual a 1.';
    return;
  }

  if (cant > 1000000) {
    detalleError.value =
      'La cantidad supera el máximo permitido.';
    return;
  }

  if (!Number.isFinite(precio) || precio < 0) {
    detalleError.value =
      'El precio de venta debe ser un número no negativo.';
    return;
  }

  if (precio > 99999999.99) {
    detalleError.value =
      'El precio de venta supera el máximo permitido.';
    return;
  }

  if (tieneMasDeDosDecimales(precio)) {
    detalleError.value =
      'El precio de venta puede tener como máximo 2 decimales.';
    return;
  }

  const existente = form.detalles.find(
    item =>
      Number(item.id_producto) === Number(producto.id),
  );

  const cantidadAcumulada = existente
    ? Number(existente.cantidad) + cant
    : cant;

  if (
    pedidoDescuentaStock(form.estado_pedido)
    && cantidadAcumulada > stockDisponible(producto)
  ) {
    detalleError.value =
      `Stock insuficiente. Disponible: ${stockDisponible(producto)} unidad(es).`;
    return;
  }

  if (existente) {
    existente.cantidad = cantidadAcumulada;
    existente.precio_venta = precio;
    existente.subtotal = Math.round(
      cantidadAcumulada * precio * 100,
    ) / 100;
  } else {
    if (form.detalles.length >= 100) {
      detalleError.value =
        'Un pedido no puede contener más de 100 productos.';
      return;
    }

    form.detalles.push({
      id_producto: Number(producto.id),
      nombre: producto.nombre,
      cantidad: cant,
      precio_venta: precio,
      subtotal: Math.round(cant * precio * 100) / 100,
    });
  }

  form.clearErrors('detalles', 'stock');
  limpiarDetalleTemporal();
}

function eliminarDetalle(index) {
  if (form.processing) return;

  form.detalles.splice(index, 1);
  form.clearErrors('detalles', 'stock');
}

function errorDetalle(index, field) {
  return form.errors[`detalles.${index}.${field}`] || '';
}

function validarFormulario() {
  form.clearErrors();

  if (!form.fecha_pedido) {
    form.setError(
      'fecha_pedido',
      'Debe ingresar la fecha del pedido.',
    );
  } else if (form.fecha_pedido > hoyLocal()) {
    form.setError(
      'fecha_pedido',
      'La fecha del pedido no puede ser posterior a hoy.',
    );
  }

  if (
    !estadosPedido.some(
      estado => estado.value === form.estado_pedido,
    )
  ) {
    form.setError(
      'estado_pedido',
      'Debe seleccionar un estado válido.',
    );
  }

  if (
    form.observacion
    && form.observacion.trim().length > 255
  ) {
    form.setError(
      'observacion',
      'La observación no puede superar los 255 caracteres.',
    );
  }

  if (form.detalles.length === 0) {
    form.setError(
      'detalles',
      'Debe agregar al menos un producto al pedido.',
    );
  }

  const ids = new Set();
  let total = 0;

  form.detalles.forEach((detalle, index) => {
    const idProducto = Number(detalle.id_producto);

    if (ids.has(idProducto)) {
      form.setError(
        `detalles.${index}.id_producto`,
        'No puede repetir el mismo producto.',
      );
    }

    ids.add(idProducto);

    const cant = Number(detalle.cantidad);
    const precio = Number(detalle.precio_venta);

    if (!Number.isInteger(cant) || cant < 1) {
      form.setError(
        `detalles.${index}.cantidad`,
        'La cantidad debe ser un entero mayor o igual a 1.',
      );
    }

    if (!Number.isFinite(precio) || precio < 0) {
      form.setError(
        `detalles.${index}.precio_venta`,
        'El precio de venta no puede ser negativo.',
      );
    }

    if (tieneMasDeDosDecimales(precio)) {
      form.setError(
        `detalles.${index}.precio_venta`,
        'El precio puede tener como máximo 2 decimales.',
      );
    }

    const producto = props.productos.find(
      item => Number(item.id) === idProducto,
    );

    if (
      producto
      && pedidoDescuentaStock(form.estado_pedido)
      && cant > stockDisponible(producto)
    ) {
      form.setError(
        `detalles.${index}.cantidad`,
        `Stock insuficiente. Disponible: ${stockDisponible(producto)}.`,
      );
    }

    total += cant * precio;
  });

  if (total <= 0 && form.detalles.length > 0) {
    form.setError(
      'detalles',
      'El total del pedido debe ser mayor a cero.',
    );
  }

  if (total > 99999999.99) {
    form.setError(
      'detalles',
      'El total del pedido supera el máximo permitido.',
    );
  }

  return Object.keys(form.errors).length === 0;
}

function guardar() {
  if (
    form.processing
    || !validarFormulario()
  ) {
    return;
  }

  const opciones = {
    preserveScroll: true,
    onSuccess: () => {
      showForm.value = false;
      editando.value = null;
      limpiarFormulario();
    },
  };

  form.transform(data => ({
    fecha_pedido: data.fecha_pedido,
    id_cliente: data.id_cliente || null,
    estado_pedido: data.estado_pedido,
    observacion:
      typeof data.observacion === 'string'
        ? data.observacion.trim()
        : data.observacion,
    detalles: data.detalles.map(detalle => ({
      id_producto: Number(detalle.id_producto),
      cantidad: Number(detalle.cantidad),
      precio_venta: Number(detalle.precio_venta),
    })),
  }));

  if (editando.value) {
    form.put(
      route('pedido.update', editando.value.id),
      opciones,
    );
  } else {
    form.post(route('pedido.store'), opciones);
  }
}

function eliminarPedido() {
  if (
    !showDelete.value
    || deleteProcessing.value
  ) {
    return;
  }

  deleteProcessing.value = true;

  router.delete(
    route('pedido.destroy', showDelete.value.id),
    {
      preserveScroll: true,
      onSuccess: () => {
        showDelete.value = null;
      },
      onFinish: () => {
        deleteProcessing.value = false;
      },
    },
  );
}
</script>

<template>
  <Head title="Gestión de pedidos" />

  <AppLayout title="Gestión de pedidos">
    <section v-if="canRead" class="content">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h1 class="card-title mb-0">
          <i class="fas fa-shopping-cart mr-2"></i>
          <b>GESTIONAR PEDIDOS</b>
        </h1>

        <button
          v-if="canAdd"
          type="button"
          class="btn btn-success ml-auto"
          @click="abrirCrear"
        >
          <i class="fa fa-plus"></i>
          &nbsp; Agregar
        </button>
      </div>

      <div class="card table-responsive mt-3">
        <div class="card-body">
          <table class="table table-hover table-sm align-middle">
            <thead class="table-light">
              <tr>
                <th>ID</th>
                <th>FECHA</th>
                <th>CLIENTE</th>
                <th>TOTAL</th>
                <th>ESTADO</th>
                <th>OBSERVACIÓN</th>
                <th class="text-center">ACCIONES</th>
              </tr>
            </thead>

            <tbody>
              <tr
                v-for="pedido in pedidos"
                :key="pedido.id"
              >
                <td>{{ pedido.id }}</td>
                <td>{{ pedido.fecha_pedido }}</td>
                <td>{{ nombreCompleto(pedido.cliente) }}</td>
                <td>{{ formatMoney(pedido.total) }}</td>
                <td class="text-capitalize">
                  {{ pedido.estado_pedido }}
                </td>
                <td>{{ pedido.observacion || '—' }}</td>

                <td class="text-center text-nowrap">
                  <button
                    type="button"
                    class="btn btn-primary btn-sm mr-1"
                    @click="showDetails = pedido"
                  >
                    Ver detalle
                  </button>

                  <button
                    v-if="puedeRegistrarPago(pedido)"
                    type="button"
                    class="btn btn-success btn-sm mr-1"
                    :disabled="
                      pedidoPagado(pedido)
                      || !pedidoAceptaPago(pedido)
                    "
                    @click="registrarPago = pedido"
                  >
                    Registrar pago
                  </button>

                  <button
                    v-if="canAddPlan"
                    type="button"
                    class="btn btn-info btn-sm mr-1"
                    :disabled="
                      tienePlanActivo(pedido)
                      || pedidoPagado(pedido)
                      || !pedidoAceptaPago(pedido)
                      || tienePagosActivos(pedido)
                    "
                    @click="planPago = pedido"
                  >
                    Plan de pago
                  </button>

                  <button
                    v-if="canEdit"
                    type="button"
                    class="btn btn-warning btn-sm mr-1"
                    :disabled="!pedidoEditable(pedido)"
                    :title="
                      pedidoEditable(pedido)
                        ? 'Editar'
                        : motivoBloqueo(pedido)
                    "
                    @click="abrirEditar(pedido)"
                  >
                    <i class="fa fa-edit"></i>
                  </button>

                  <button
                    v-if="canDelete"
                    type="button"
                    class="btn btn-danger btn-sm"
                    :disabled="!pedidoEditable(pedido)"
                    :title="
                      pedidoEditable(pedido)
                        ? 'Eliminar'
                        : motivoBloqueo(pedido)
                    "
                    @click="showDelete = pedido"
                  >
                    <i class="fa fa-trash"></i>
                  </button>
                </td>
              </tr>

              <tr v-if="!pedidos.length">
                <td
                  colspan="7"
                  class="text-center text-muted py-4"
                >
                  No existen pedidos activos.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div
        v-if="showForm"
        class="modal-mask"
        role="dialog"
        aria-modal="true"
      >
        <div class="modal-dialog modal-xl">
          <div class="modal-content">
            <div class="modal-header d-flex justify-content-between align-items-center">
              <h5 class="modal-title">
                {{ editando ? 'Editar pedido' : 'Agregar pedido' }}
              </h5>

              <button
                type="button"
                class="btn-close"
                :disabled="form.processing"
                aria-label="Cerrar"
                @click="cerrarFormulario"
              ></button>
            </div>

            <form @submit.prevent="guardar">
              <div class="modal-body">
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

                <div class="row mb-3">
                  <div class="col-md-3">
                    <label
                      for="fecha_pedido"
                      class="form-label fw-bold"
                    >
                      Fecha
                      <span class="text-danger">*</span>
                    </label>

                    <input
                      id="fecha_pedido"
                      v-model="form.fecha_pedido"
                      type="date"
                      class="form-control"
                      :class="{
                        'is-invalid':
                          form.errors.fecha_pedido,
                      }"
                      :max="fechaMaxima"
                      :disabled="form.processing"
                      required
                    />

                    <div
                      v-if="form.errors.fecha_pedido"
                      class="invalid-feedback d-block"
                    >
                      {{ form.errors.fecha_pedido }}
                    </div>
                  </div>

                  <div class="col-md-4">
                    <label
                      for="id_cliente"
                      class="form-label fw-bold"
                    >
                      Cliente
                    </label>

                    <select
                      id="id_cliente"
                      v-model="form.id_cliente"
                      class="form-control"
                      :class="{
                        'is-invalid':
                          form.errors.id_cliente,
                      }"
                      :disabled="form.processing"
                    >
                      <option value="">
                        Sin cliente asignado
                      </option>

                      <option
                        v-for="cliente in clientes"
                        :key="cliente.id"
                        :value="cliente.id"
                      >
                        {{ nombreCompleto(cliente) }}
                      </option>
                    </select>

                    <div
                      v-if="form.errors.id_cliente"
                      class="invalid-feedback d-block"
                    >
                      {{ form.errors.id_cliente }}
                    </div>

                    <small
                      v-if="!clientes.length"
                      class="form-text text-muted"
                    >
                      No existen usuarios activos con rol Cliente.
                    </small>
                  </div>

                  <div class="col-md-3">
                    <label
                      for="estado_pedido"
                      class="form-label fw-bold"
                    >
                      Estado
                      <span class="text-danger">*</span>
                    </label>

                    <select
                      id="estado_pedido"
                      v-model="form.estado_pedido"
                      class="form-control"
                      :class="{
                        'is-invalid':
                          form.errors.estado_pedido,
                      }"
                      :disabled="form.processing"
                      required
                    >
                      <option
                        v-for="estado in estadosPedido"
                        :key="estado.value"
                        :value="estado.value"
                      >
                        {{ estado.label }}
                      </option>
                    </select>

                    <div
                      v-if="form.errors.estado_pedido"
                      class="invalid-feedback d-block"
                    >
                      {{ form.errors.estado_pedido }}
                    </div>
                  </div>

                  <div class="col-md-2">
                    <label class="form-label fw-bold">
                      Total
                    </label>

                    <input
                      type="text"
                      class="form-control"
                      :value="formatMoney(totalGeneral)"
                      disabled
                    />
                  </div>
                </div>

                <div class="mb-3">
                  <label
                    for="observacion"
                    class="form-label"
                  >
                    Observación
                  </label>

                  <textarea
                    id="observacion"
                    v-model="form.observacion"
                    class="form-control"
                    :class="{
                      'is-invalid':
                        form.errors.observacion,
                    }"
                    rows="2"
                    maxlength="255"
                    :disabled="form.processing"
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

                <div class="row mb-3 bg-light p-3 rounded mx-1">
                  <div class="col-md-5">
                    <label
                      for="producto_id"
                      class="form-label"
                    >
                      Producto
                    </label>

                    <select
                      id="producto_id"
                      v-model="productoId"
                      class="form-control"
                      :disabled="
                        form.processing
                        || !productos.length
                      "
                      @change="seleccionarProducto"
                    >
                      <option value="">
                        Seleccionar producto
                      </option>

                      <option
                        v-for="producto in productos"
                        :key="producto.id"
                        :value="producto.id"
                      >
                        {{ producto.nombre }}
                        —
                        {{ formatMoney(producto.precio_venta) }}
                        —
                        Disponible:
                        {{ stockDisponible(producto) }}
                      </option>
                    </select>
                  </div>

                  <div class="col-md-2">
                    <label
                      for="cantidad"
                      class="form-label"
                    >
                      Cantidad
                    </label>

                    <input
                      id="cantidad"
                      v-model.number="cantidad"
                      type="number"
                      min="1"
                      max="1000000"
                      step="1"
                      class="form-control"
                      :disabled="form.processing"
                    />
                  </div>

                  <div class="col-md-3">
                    <label
                      for="precio_venta"
                      class="form-label"
                    >
                      Precio de venta
                    </label>

                    <input
                      id="precio_venta"
                      v-model.number="precioVenta"
                      type="number"
                      min="0"
                      max="99999999.99"
                      step="0.01"
                      class="form-control"
                      :disabled="form.processing"
                    />
                  </div>

                  <div class="col-md-2 align-self-end">
                    <button
                      type="button"
                      class="btn btn-success w-100"
                      :disabled="
                        form.processing
                        || !productos.length
                      "
                      @click="agregarDetalle"
                    >
                      <i class="fas fa-plus"></i>
                      Agregar
                    </button>
                  </div>

                  <div
                    v-if="detalleError"
                    class="col-12 text-danger small mt-2"
                  >
                    {{ detalleError }}
                  </div>
                </div>

                <div
                  v-if="form.errors.detalles"
                  class="alert alert-danger py-2"
                >
                  {{ form.errors.detalles }}
                </div>

                <div
                  v-if="form.errors.stock"
                  class="alert alert-danger py-2"
                >
                  {{ form.errors.stock }}
                </div>

                <div class="table-responsive">
                  <table class="table table-bordered table-hover table-sm">
                    <thead class="table-light">
                      <tr>
                        <th>Producto</th>
                        <th>Cantidad</th>
                        <th>Precio venta</th>
                        <th>Subtotal</th>
                        <th style="width: 55px;"></th>
                      </tr>
                    </thead>

                    <tbody>
                      <tr
                        v-for="(detalle, index) in form.detalles"
                        :key="detalle.id_producto"
                      >
                        <td>
                          {{ detalle.nombre }}

                          <div
                            v-if="
                              errorDetalle(
                                index,
                                'id_producto',
                              )
                            "
                            class="text-danger small"
                          >
                            {{
                              errorDetalle(
                                index,
                                'id_producto',
                              )
                            }}
                          </div>
                        </td>

                        <td>
                          {{ detalle.cantidad }}

                          <div
                            v-if="
                              errorDetalle(
                                index,
                                'cantidad',
                              )
                            "
                            class="text-danger small"
                          >
                            {{
                              errorDetalle(
                                index,
                                'cantidad',
                              )
                            }}
                          </div>
                        </td>

                        <td>
                          {{ formatMoney(detalle.precio_venta) }}

                          <div
                            v-if="
                              errorDetalle(
                                index,
                                'precio_venta',
                              )
                            "
                            class="text-danger small"
                          >
                            {{
                              errorDetalle(
                                index,
                                'precio_venta',
                              )
                            }}
                          </div>
                        </td>

                        <td class="fw-bold">
                          {{ formatMoney(detalle.subtotal) }}
                        </td>

                        <td class="text-center">
                          <button
                            type="button"
                            class="btn btn-danger btn-sm"
                            :disabled="form.processing"
                            title="Quitar producto"
                            @click="eliminarDetalle(index)"
                          >
                            <i class="fas fa-times"></i>
                          </button>
                        </td>
                      </tr>

                      <tr v-if="form.detalles.length === 0">
                        <td
                          colspan="5"
                          class="text-center text-muted"
                        >
                          No hay productos agregados.
                        </td>
                      </tr>
                    </tbody>

                    <tfoot>
                      <tr>
                        <th
                          colspan="3"
                          class="text-end"
                        >
                          TOTAL:
                        </th>

                        <th colspan="2">
                          {{ formatMoney(totalGeneral) }}
                        </th>
                      </tr>
                    </tfoot>
                  </table>
                </div>
              </div>

              <div class="modal-footer text-end">
                <button
                  type="button"
                  class="btn btn-secondary"
                  :disabled="form.processing"
                  @click="cerrarFormulario"
                >
                  Cancelar
                </button>

                <button
                  type="submit"
                  class="btn btn-primary"
                  :disabled="form.processing"
                >
                  <span
                    v-if="form.processing"
                    class="spinner-border spinner-border-sm mr-1"
                  ></span>

                  {{
                    editando
                      ? 'Actualizar pedido'
                      : 'Guardar pedido'
                  }}
                </button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <div
        v-if="showDetails"
        class="modal-mask"
        role="dialog"
        aria-modal="true"
      >
        <div class="modal-dialog modal-lg">
          <div class="modal-content">
            <div class="modal-header d-flex justify-content-between align-items-center">
              <h5 class="modal-title">
                Detalle del pedido #{{ showDetails.id }}
              </h5>

              <button
                type="button"
                class="btn-close"
                aria-label="Cerrar"
                @click="showDetails = null"
              ></button>
            </div>

            <div class="modal-body">
              <p>
                <b>Cliente:</b>
                {{ nombreCompleto(showDetails.cliente) }}
              </p>

              <p>
                <b>Fecha:</b>
                {{ showDetails.fecha_pedido }}
                |
                <b>Estado:</b>
                <span class="text-capitalize">
                  {{ showDetails.estado_pedido }}
                </span>
              </p>

              <p>
                <b>Pagado:</b>
                {{ formatMoney(totalPagado(showDetails)) }}
                |
                <b>Saldo:</b>
                {{ formatMoney(saldoPedido(showDetails)) }}
              </p>

              <table class="table table-bordered table-sm">
                <thead class="table-light">
                  <tr>
                    <th>Producto</th>
                    <th>Cantidad</th>
                    <th>Precio venta</th>
                    <th>Subtotal</th>
                  </tr>
                </thead>

                <tbody>
                  <tr
                    v-for="detalle in showDetails.detalles || []"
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
                    <td>{{ formatMoney(detalle.subtotal) }}</td>
                  </tr>

                  <tr
                    v-if="
                      !(showDetails.detalles || []).length
                    "
                  >
                    <td
                      colspan="4"
                      class="text-center text-muted"
                    >
                      No hay detalle registrado.
                    </td>
                  </tr>
                </tbody>

                <tfoot>
                  <tr>
                    <th
                      colspan="3"
                      class="text-end"
                    >
                      TOTAL:
                    </th>
                    <th>{{ formatMoney(showDetails.total) }}</th>
                  </tr>
                </tfoot>
              </table>

              <div
                v-if="showDetails.plan_pago"
                class="mt-4"
              >
                <h6 class="fw-bold">Plan de pago</h6>

                <table class="table table-bordered table-sm">
                  <thead class="table-light">
                    <tr>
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
                        showDetails.plan_pago.cuotas || []
                      "
                      :key="cuota.id"
                    >
                      <td>{{ cuota.numero_cuota }}</td>
                      <td>{{ formatMoney(cuota.monto) }}</td>
                      <td>{{ cuota.fecha_vencimiento }}</td>
                      <td class="text-capitalize">
                        {{ cuota.estado_cuota }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>

      <RegistrarPagoModal
        v-if="registrarPago"
        :show="Boolean(registrarPago)"
        :pedido="registrarPago"
        @close="registrarPago = null"
      />

      <PlanPagoModal
        v-if="planPago"
        :show="Boolean(planPago)"
        :pedido="planPago"
        @close="planPago = null"
      />

      <div
        v-if="showDelete"
        class="modal-mask"
        role="dialog"
        aria-modal="true"
      >
        <div class="modal-container text-center">
          <h5>¿Eliminar pedido?</h5>

          <p>
            Esta acción desactivará el pedido
            <strong>#{{ showDelete.id }}</strong>
            y devolverá su stock.
          </p>

          <div class="modal-footer text-end">
            <button
              type="button"
              class="btn btn-secondary"
              :disabled="deleteProcessing"
              @click="showDelete = null"
            >
              Cancelar
            </button>

            <button
              type="button"
              class="btn btn-danger"
              :disabled="deleteProcessing"
              @click="eliminarPedido"
            >
              <span
                v-if="deleteProcessing"
                class="spinner-border spinner-border-sm mr-1"
              ></span>
              Eliminar
            </button>
          </div>
        </div>
      </div>
    </section>

    <NoPermiso
      v-else
      mensaje="No tienes permisos para ver la gestión de pedidos."
    />
  </AppLayout>
</template>

<style scoped>
.modal-mask {
  position: fixed;
  z-index: 9999;
  inset: 0;
  background: rgba(0, 0, 0, 0.35);
  display: flex;
  align-items: flex-start;
  justify-content: center;
  overflow-y: auto;
  padding: 2rem 0;
}

.modal-dialog {
  width: 100%;
  margin: 0 auto;
}

.modal-content,
.modal-container {
  background: white;
  border-radius: 8px;
  padding: 20px;
}

.modal-container {
  width: min(440px, 94%);
}
</style>
