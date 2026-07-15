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
import TableSearch from '@/Components/TableSearch.vue';
import { useTableSearch } from '@/Composables/useTableSearch';

const props = defineProps({
  compras: { type: Array, default: () => [] },
  proveedores: { type: Array, default: () => [] },
  productos: { type: Array, default: () => [] },
});

const page = usePage();

const privilegios = computed(
  () => page.props.auth?.privilegios?.Compra || {},
);

const canRead = computed(() => Boolean(privilegios.value.leer));
const canAdd = computed(() => Boolean(privilegios.value.agregar));
const canEdit = computed(() => Boolean(privilegios.value.modificar));
const canDelete = computed(() => Boolean(privilegios.value.borrar));

const showForm = ref(false);
const editando = ref(null);
const showDelete = ref(null);
const showDetails = ref(null);
const deleteProcessing = ref(false);

const productoId = ref('');
const cantidad = ref(1);
const precioCompra = ref(0);
const detalleError = ref('');

const estadosCompra = [
  { value: 'registrada', label: 'Registrada' },
  { value: 'recibida', label: 'Recibida' },
];

const {
  query: busqueda,
  filteredItems: comprasFiltradas,
  totalItems: totalCompras,
  filteredCount: comprasEncontradas,
} = useTableSearch(
  () => props.compras,
  compra => [
    compra.id,
    compra.fecha_compra,
    compra.total,
    compra.estado_compra,
    compra.observacion,
    compra.proveedor?.razon_social,
    compra.proveedor?.nombre_comercial,
    compra.proveedor?.nit,
    compra.proveedor?.nombre_contacto,
    compra.proveedor?.telefono,
    compra.proveedor?.email,
    (compra.detalles || []).flatMap(detalle => [
      detalle.producto?.nombre,
      detalle.producto?.codigo_qr,
      detalle.cantidad,
      detalle.precio_compra,
      detalle.subtotal,
    ]),
  ],
);

function hoyLocal() {
  const fecha = new Date();
  const year = fecha.getFullYear();
  const month = String(fecha.getMonth() + 1).padStart(2, '0');
  const day = String(fecha.getDate()).padStart(2, '0');

  return `${year}-${month}-${day}`;
}

const fechaMaxima = hoyLocal();

const form = useForm({
  fecha_compra: hoyLocal(),
  id_proveedor: '',
  estado_compra: 'registrada',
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

const proveedorSeleccionado = computed(() =>
  props.proveedores.find(
    proveedor =>
      Number(proveedor.id) === Number(form.id_proveedor),
  ) || null,
);

const productosProveedor = computed(() =>
  proveedorSeleccionado.value?.productos || [],
);

function formatMoney(value) {
  return `Bs ${Number(value || 0).toFixed(2)}`;
}

function nombreProveedor(proveedor) {
  if (!proveedor) return 'No asignado';

  return proveedor.razon_social
    || proveedor.nombre_comercial
    || `Proveedor #${proveedor.id}`;
}

function seleccionarProducto() {
  detalleError.value = '';

  const producto = productosProveedor.value.find(
    item => Number(item.id) === Number(productoId.value),
  );

  precioCompra.value = producto
    ? Number(
        producto.pivot?.precio_referencia
        ?? producto.precio_compra
        ?? 0,
      )
    : 0;
}

function limpiarDetalleTemporal() {
  productoId.value = '';
  cantidad.value = 1;
  precioCompra.value = 0;
  detalleError.value = '';
}

function cambiarProveedor() {
  limpiarDetalleTemporal();
  form.clearErrors('id_proveedor', 'detalles');

  if (form.detalles.length > 0) {
    form.detalles = [];
    detalleError.value =
      'Los productos anteriores fueron retirados porque '
      + 'cambió el proveedor.';
  }
}

function limpiarFormulario() {
  form.fecha_compra = hoyLocal();
  form.id_proveedor = '';
  form.estado_compra = 'registrada';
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

function abrirEditar(compra) {
  editando.value = compra;

  form.fecha_compra = String(
    compra.fecha_compra || hoyLocal(),
  ).slice(0, 10);

  form.id_proveedor = compra.id_proveedor || '';
  form.estado_compra =
    String(compra.estado_compra || 'registrada').toLowerCase();
  form.observacion = compra.observacion || '';

  form.detalles = (compra.detalles || []).map(detalle => ({
    id_producto: Number(detalle.id_producto),
    nombre:
      detalle.producto?.nombre
      || `Producto #${detalle.id_producto}`,
    cantidad: Number(detalle.cantidad || 1),
    precio_compra: Number(detalle.precio_compra || 0),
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

function tieneMasDeDosDecimales(value) {
  return Math.abs(value * 100 - Math.round(value * 100)) > 1e-8;
}

function agregarDetalle() {
  detalleError.value = '';

  const producto = productosProveedor.value.find(
    item => Number(item.id) === Number(productoId.value),
  );

  const cant = Number(cantidad.value);
  const precio = Number(precioCompra.value);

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
      'El precio de compra debe ser un número no negativo.';
    return;
  }

  if (precio > 99999999.99) {
    detalleError.value =
      'El precio de compra supera el máximo permitido.';
    return;
  }

  if (tieneMasDeDosDecimales(precio)) {
    detalleError.value =
      'El precio de compra puede tener como máximo 2 decimales.';
    return;
  }

  const existente = form.detalles.find(
    item =>
      Number(item.id_producto) === Number(producto.id),
  );

  if (existente) {
    const nuevaCantidad =
      Number(existente.cantidad) + cant;

    if (nuevaCantidad > 1000000) {
      detalleError.value =
        'La cantidad acumulada supera el máximo permitido.';
      return;
    }

    existente.cantidad = nuevaCantidad;
    existente.precio_compra = precio;
    existente.subtotal = Math.round(
      nuevaCantidad * precio * 100,
    ) / 100;
  } else {
    if (form.detalles.length >= 100) {
      detalleError.value =
        'Una compra no puede contener más de 100 productos.';
      return;
    }

    form.detalles.push({
      id_producto: Number(producto.id),
      nombre: producto.nombre,
      cantidad: cant,
      precio_compra: precio,
      subtotal: Math.round(cant * precio * 100) / 100,
    });
  }

  form.clearErrors('detalles');
  limpiarDetalleTemporal();
}

function eliminarDetalle(index) {
  if (form.processing) return;

  form.detalles.splice(index, 1);
  form.clearErrors('detalles');
}

function errorDetalle(index, field) {
  return form.errors[`detalles.${index}.${field}`] || '';
}

function validarFormulario() {
  form.clearErrors();

  if (!form.fecha_compra) {
    form.setError(
      'fecha_compra',
      'Debe ingresar la fecha de compra.',
    );
  } else if (form.fecha_compra > hoyLocal()) {
    form.setError(
      'fecha_compra',
      'La fecha de compra no puede ser posterior a hoy.',
    );
  }

  if (!form.id_proveedor) {
    form.setError(
      'id_proveedor',
      'Debe seleccionar un proveedor.',
    );
  }

  if (!['registrada', 'recibida'].includes(form.estado_compra)) {
    form.setError(
      'estado_compra',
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
      'Debe agregar al menos un producto a la compra.',
    );
  }

  const ids = new Set();

  form.detalles.forEach((detalle, index) => {
    if (ids.has(Number(detalle.id_producto))) {
      form.setError(
        `detalles.${index}.id_producto`,
        'No puede repetir el mismo producto.',
      );
    }

    ids.add(Number(detalle.id_producto));

    if (
      !Number.isInteger(Number(detalle.cantidad))
      || Number(detalle.cantidad) < 1
    ) {
      form.setError(
        `detalles.${index}.cantidad`,
        'La cantidad debe ser un entero mayor o igual a 1.',
      );
    }

    const precio = Number(detalle.precio_compra);

    if (!Number.isFinite(precio) || precio < 0) {
      form.setError(
        `detalles.${index}.precio_compra`,
        'El precio de compra no puede ser negativo.',
      );
    }
  });

  return !form.hasErrors;
}

function guardar() {
  if (form.processing || !validarFormulario()) return;

  const opciones = {
    preserveScroll: true,
    onSuccess: () => {
      showForm.value = false;
      editando.value = null;
      limpiarFormulario();
    },
  };

  form.transform(data => ({
    fecha_compra: data.fecha_compra,
    id_proveedor: Number(data.id_proveedor),
    estado_compra: data.estado_compra,
    observacion:
      typeof data.observacion === 'string'
        ? data.observacion.trim()
        : data.observacion,
    detalles: data.detalles.map(detalle => ({
      id_producto: Number(detalle.id_producto),
      cantidad: Number(detalle.cantidad),
      precio_compra: Number(detalle.precio_compra),
    })),
  }));

  if (editando.value) {
    form.put(
      route('compra.update', editando.value.id),
      opciones,
    );
  } else {
    form.post(route('compra.store'), opciones);
  }
}

function eliminarCompra() {
  if (!showDelete.value || deleteProcessing.value) return;

  deleteProcessing.value = true;

  router.delete(
    route('compra.destroy', showDelete.value.id),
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
  <Head title="Gestión de compras" />

  <AppLayout title="Gestión de compras">
    <section v-if="canRead" class="content">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h1 class="card-title mb-0">
          <i class="fas fa-truck-loading mr-2"></i>
          <b>GESTIONAR COMPRAS</b>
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
          <TableSearch
            v-model="busqueda"
            input-id="buscar_compra"
            placeholder="Buscar por ID, fecha, proveedor, estado, producto o total"
            :total="totalCompras"
            :filtered="comprasEncontradas"
            item-label="compra(s)"
          />

          <table class="table table-hover table-sm align-middle">
            <thead class="table-light">
              <tr>
                <th>ID</th>
                <th>FECHA</th>
                <th>PROVEEDOR</th>
                <th>TOTAL</th>
                <th>ESTADO</th>
                <th>OBSERVACIÓN</th>
                <th class="text-center">ACCIONES</th>
              </tr>
            </thead>

            <tbody>
              <tr
                v-for="compra in comprasFiltradas"
                :key="compra.id"
              >
                <td>{{ compra.id }}</td>
                <td>{{ compra.fecha_compra }}</td>
                <td>{{ nombreProveedor(compra.proveedor) }}</td>
                <td>{{ formatMoney(compra.total) }}</td>
                <td class="text-capitalize">
                  {{ compra.estado_compra }}
                </td>
                <td>{{ compra.observacion || '—' }}</td>
                <td class="text-center text-nowrap">
                  <button
                    type="button"
                    class="btn btn-primary btn-sm mr-1"
                    @click="showDetails = compra"
                  >
                    Ver detalle
                  </button>

                  <button
                    v-if="canEdit"
                    type="button"
                    class="btn btn-warning btn-sm mr-1"
                    title="Editar"
                    @click="abrirEditar(compra)"
                  >
                    <i class="fa fa-edit"></i>
                  </button>

                  <button
                    v-if="canDelete"
                    type="button"
                    class="btn btn-danger btn-sm"
                    title="Eliminar"
                    @click="showDelete = compra"
                  >
                    <i class="fa fa-trash"></i>
                  </button>
                </td>
              </tr>

              <tr v-if="!comprasFiltradas.length">
                <td
                  colspan="7"
                  class="text-center text-muted py-4"
                >
                  {{ totalCompras
                    ? 'No se encontraron compras.'
                    : 'No existen compras activas.'
                  }}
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
                {{ editando ? 'Editar compra' : 'Agregar compra' }}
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
                      for="fecha_compra"
                      class="form-label fw-bold"
                    >
                      Fecha
                      <span class="text-danger">*</span>
                    </label>

                    <input
                      id="fecha_compra"
                      v-model="form.fecha_compra"
                      type="date"
                      class="form-control"
                      :class="{
                        'is-invalid':
                          form.errors.fecha_compra,
                      }"
                      :max="fechaMaxima"
                      :disabled="form.processing"
                      required
                    />

                    <div
                      v-if="form.errors.fecha_compra"
                      class="invalid-feedback d-block"
                    >
                      {{ form.errors.fecha_compra }}
                    </div>
                  </div>

                  <div class="col-md-4">
                    <label
                      for="id_proveedor"
                      class="form-label fw-bold"
                    >
                      Proveedor
                      <span class="text-danger">*</span>
                    </label>

                    <select
                      id="id_proveedor"
                      v-model="form.id_proveedor"
                      class="form-control"
                      :class="{
                        'is-invalid':
                          form.errors.id_proveedor,
                      }"
                      :disabled="form.processing"
                      required
                      @change="cambiarProveedor"
                    >
                      <option value="">
                        Seleccionar proveedor
                      </option>
                      <option
                        v-for="proveedor in proveedores"
                        :key="proveedor.id"
                        :value="proveedor.id"
                      >
                        {{ nombreProveedor(proveedor) }}
                      </option>
                    </select>

                    <div
                      v-if="form.errors.id_proveedor"
                      class="invalid-feedback d-block"
                    >
                      {{ form.errors.id_proveedor }}
                    </div>

                    <small
                      v-if="!proveedores.length"
                      class="form-text text-muted"
                    >
                      No existen proveedores comerciales activos.
                    </small>
                  </div>

                  <div class="col-md-3">
                    <label
                      for="estado_compra"
                      class="form-label fw-bold"
                    >
                      Estado
                      <span class="text-danger">*</span>
                    </label>

                    <select
                      id="estado_compra"
                      v-model="form.estado_compra"
                      class="form-control"
                      :class="{
                        'is-invalid':
                          form.errors.estado_compra,
                      }"
                      :disabled="form.processing"
                      required
                    >
                      <option
                        v-for="estado in estadosCompra"
                        :key="estado.value"
                        :value="estado.value"
                      >
                        {{ estado.label }}
                      </option>
                    </select>

                    <div
                      v-if="form.errors.estado_compra"
                      class="invalid-feedback d-block"
                    >
                      {{ form.errors.estado_compra }}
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
                        || !form.id_proveedor
                        || !productosProveedor.length
                      "
                      @change="seleccionarProducto"
                    >
                      <option value="">
                        Seleccionar producto
                      </option>
                      <option
                        v-for="producto in productosProveedor"
                        :key="producto.id"
                        :value="producto.id"
                      >
                        {{ producto.nombre }}
                        —
                        {{
                          formatMoney(
                            producto.pivot?.precio_referencia
                            ?? producto.precio_compra
                          )
                        }}
                        —
                        Stock: {{ producto.stock_actual ?? 0 }}
                      </option>
                    </select>

                    <small
                      v-if="
                        form.id_proveedor
                        && !productosProveedor.length
                      "
                      class="form-text text-muted"
                    >
                      El proveedor seleccionado no tiene
                      productos asociados.
                    </small>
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
                      for="precio_compra"
                      class="form-label"
                    >
                      Precio de compra
                    </label>

                    <input
                      id="precio_compra"
                      v-model.number="precioCompra"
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
                        || !form.id_proveedor
                        || !productosProveedor.length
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

                <div class="table-responsive">
                  <table class="table table-bordered table-hover table-sm">
                    <thead class="table-light">
                      <tr>
                        <th>Producto</th>
                        <th>Cantidad</th>
                        <th>Precio compra</th>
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
                          {{ formatMoney(detalle.precio_compra) }}
                          <div
                            v-if="
                              errorDetalle(
                                index,
                                'precio_compra',
                              )
                            "
                            class="text-danger small"
                          >
                            {{
                              errorDetalle(
                                index,
                                'precio_compra',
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
                      ? 'Actualizar compra'
                      : 'Guardar compra'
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
                Detalle de la compra #{{ showDetails.id }}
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
                <b>Proveedor:</b>
                {{ nombreProveedor(showDetails.proveedor) }}
              </p>

              <p>
                <b>Fecha:</b>
                {{ showDetails.fecha_compra }}
                |
                <b>Estado:</b>
                <span class="text-capitalize">
                  {{ showDetails.estado_compra }}
                </span>
              </p>

              <table class="table table-bordered table-sm">
                <thead class="table-light">
                  <tr>
                    <th>Producto</th>
                    <th>Cantidad</th>
                    <th>Precio compra</th>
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
                      {{ formatMoney(detalle.precio_compra) }}
                    </td>
                    <td>
                      {{ formatMoney(detalle.subtotal) }}
                    </td>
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
                    <th>
                      {{ formatMoney(showDetails.total) }}
                    </th>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
        </div>
      </div>

      <div
        v-if="showDelete"
        class="modal-mask"
        role="dialog"
        aria-modal="true"
      >
        <div class="modal-container text-center">
          <h5>¿Eliminar compra?</h5>

          <p>
            Esta acción desactivará la compra
            <strong>#{{ showDelete.id }}</strong>
            y sus detalles.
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
              @click="eliminarCompra"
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
      mensaje="No tienes permisos para ver la gestión de compras."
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
