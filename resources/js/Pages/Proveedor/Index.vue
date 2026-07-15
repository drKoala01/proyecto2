<script setup>
import {
  Head,
  router,
  useForm,
  usePage,
} from '@inertiajs/vue3';
import {
  computed,
  onBeforeUnmount,
  onMounted,
  ref,
} from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import NoPermiso from '@/Components/NoPermiso.vue';

const props = defineProps({
  proveedores: {
    type: Array,
    default: () => [],
  },
  productos: {
    type: Array,
    default: () => [],
  },
  num: {
    type: Number,
    default: 0,
  },
});

const page = usePage();
const busqueda = ref('');
const modalAbierto = ref(false);
const editandoId = ref(null);
const eliminandoId = ref(null);

const privilegios = computed(
  () => page.props.auth?.privilegios?.Proveedor || {},
);

const canRead = computed(
  () => Boolean(privilegios.value.leer),
);
const canAdd = computed(
  () => Boolean(privilegios.value.agregar),
);
const canEdit = computed(
  () => Boolean(privilegios.value.modificar),
);
const canDelete = computed(
  () => Boolean(privilegios.value.borrar),
);

const form = useForm({
  razon_social: '',
  nombre_comercial: '',
  nit: '',
  nombre_contacto: '',
  telefono: '',
  email: '',
  direccion: '',
  observacion: '',
  productos: [],
});

const proveedoresFiltrados = computed(() => {
  const termino = String(busqueda.value || '')
    .trim()
    .toLowerCase();

  if (!termino) {
    return props.proveedores;
  }

  return props.proveedores.filter(proveedor => {
    const productos = (proveedor.productos || [])
      .map(producto => producto.nombre)
      .join(' ');

    return [
      proveedor.razon_social,
      proveedor.nombre_comercial,
      proveedor.nit,
      proveedor.nombre_contacto,
      proveedor.telefono,
      proveedor.email,
      proveedor.direccion,
      productos,
    ]
      .filter(Boolean)
      .join(' ')
      .toLowerCase()
      .includes(termino);
  });
});

const tituloModal = computed(() =>
  editandoId.value
    ? 'MODIFICAR PROVEEDOR'
    : 'AGREGAR PROVEEDOR',
);

const erroresFormulario = computed(() =>
  [...new Set(Object.values(form.errors || {}))],
);

function money(valor) {
  return `Bs ${Number(valor || 0).toFixed(2)}`;
}

function limpiarFormulario() {
  editandoId.value = null;
  form.reset();
  form.clearErrors();
}

function abrirNuevo() {
  limpiarFormulario();
  modalAbierto.value = true;
}

function abrirEditar(proveedor) {
  editandoId.value = proveedor.id;

  form.razon_social = proveedor.razon_social || '';
  form.nombre_comercial =
    proveedor.nombre_comercial || '';
  form.nit = proveedor.nit || '';
  form.nombre_contacto =
    proveedor.nombre_contacto || '';
  form.telefono = proveedor.telefono || '';
  form.email = proveedor.email || '';
  form.direccion = proveedor.direccion || '';
  form.observacion = proveedor.observacion || '';
  form.productos = (proveedor.productos || [])
    .map(producto => ({
      id_producto: Number(producto.id),
      codigo_proveedor:
        producto.pivot?.codigo_proveedor || '',
      precio_referencia:
        producto.pivot?.precio_referencia
        ?? producto.precio_compra
        ?? '',
      plazo_entrega_dias:
        producto.pivot?.plazo_entrega_dias ?? '',
    }));

  form.clearErrors();
  modalAbierto.value = true;
}

function cerrarModal() {
  if (form.processing) return;

  modalAbierto.value = false;
  limpiarFormulario();
}

function detalleProducto(idProducto) {
  return form.productos.find(
    item =>
      Number(item.id_producto) === Number(idProducto),
  );
}

function estaSeleccionado(idProducto) {
  return Boolean(detalleProducto(idProducto));
}

function alternarProducto(producto) {
  const indice = form.productos.findIndex(
    item =>
      Number(item.id_producto) === Number(producto.id),
  );

  if (indice >= 0) {
    form.productos.splice(indice, 1);
    return;
  }

  form.productos.push({
    id_producto: Number(producto.id),
    codigo_proveedor: '',
    precio_referencia:
      Number(producto.precio_compra || 0).toFixed(2),
    plazo_entrega_dias: '',
  });
}

function guardar() {
  form.clearErrors();

  const opciones = {
    preserveScroll: true,
    onSuccess: cerrarModal,
  };

  if (editandoId.value) {
    form.put(
      route('proveedor.update', editandoId.value),
      opciones,
    );

    return;
  }

  form.post(route('proveedor.store'), opciones);
}

function eliminarProveedor(proveedor) {
  if (!canDelete.value || eliminandoId.value) return;

  const confirmado = window.confirm(
    `¿Desactivar al proveedor "${proveedor.razon_social}"? `
    + 'Las compras históricas no serán eliminadas.',
  );

  if (!confirmado) return;

  eliminandoId.value = proveedor.id;

  router.delete(
    route('proveedor.destroy', proveedor.id),
    {
      preserveScroll: true,
      onFinish: () => {
        eliminandoId.value = null;
      },
    },
  );
}

function cerrarConEscape(evento) {
  if (evento.key === 'Escape' && modalAbierto.value) {
    cerrarModal();
  }
}

onMounted(() => {
  document.addEventListener('keydown', cerrarConEscape);
});

onBeforeUnmount(() => {
  document.removeEventListener(
    'keydown',
    cerrarConEscape,
  );
});
</script>

<template>
  <Head title="Proveedores - Distribuidora Carla" />

  <AppLayout>
    <section v-if="canRead" class="content">
      <div class="container-fluid">
        <div class="card card-outline card-primary">
          <div
            class="card-header d-flex flex-wrap
                   align-items-center justify-content-between"
          >
            <h1 class="card-title mb-0">
              <i class="fas fa-building mr-2"></i>
              <b>GESTIONAR PROVEEDORES</b>
            </h1>

            <button
              v-if="canAdd"
              type="button"
              class="btn btn-primary btn-sm"
              @click="abrirNuevo"
            >
              <i class="fas fa-plus mr-1"></i>
              Agregar
            </button>
          </div>

          <div class="card-body">
            <div class="row mb-3">
              <div class="col-lg-6">
                <label
                  for="buscar-proveedor"
                  class="sr-only"
                >
                  Buscar proveedores
                </label>

                <div class="input-group">
                  <div class="input-group-prepend">
                    <span class="input-group-text">
                      <i class="fas fa-search"></i>
                    </span>
                  </div>

                  <input
                    id="buscar-proveedor"
                    v-model="busqueda"
                    type="search"
                    class="form-control"
                    placeholder="
                      Buscar por razón social, NIT,
                      contacto, correo o producto
                    "
                    autocomplete="off"
                  >
                </div>
              </div>

              <div
                class="col-lg-6 text-lg-right
                       text-muted mt-2 mt-lg-0"
              >
                {{ proveedoresFiltrados.length }}
                proveedor(es) activo(s)
              </div>
            </div>

            <div class="table-responsive">
              <table
                class="table table-hover table-striped
                       table-bordered mb-0"
              >
                <thead>
                  <tr>
                    <th>Razón social</th>
                    <th>NIT</th>
                    <th>Contacto</th>
                    <th>Teléfono</th>
                    <th>Correo</th>
                    <th>Productos</th>
                    <th
                      v-if="canEdit || canDelete"
                      class="text-center"
                    >
                      Acciones
                    </th>
                  </tr>
                </thead>

                <tbody>
                  <tr
                    v-for="proveedor in proveedoresFiltrados"
                    :key="proveedor.id"
                  >
                    <td>
                      <strong>
                        {{ proveedor.razon_social }}
                      </strong>

                      <div
                        v-if="proveedor.nombre_comercial"
                        class="small text-muted"
                      >
                        {{ proveedor.nombre_comercial }}
                      </div>
                    </td>

                    <td>{{ proveedor.nit || '—' }}</td>

                    <td>
                      {{ proveedor.nombre_contacto || '—' }}
                    </td>

                    <td>{{ proveedor.telefono || '—' }}</td>

                    <td>{{ proveedor.email || '—' }}</td>

                    <td style="min-width: 260px;">
                      <span
                        v-for="producto in proveedor.productos"
                        :key="producto.id"
                        class="badge badge-info mr-1 mb-1"
                        :title="
                          producto.pivot?.precio_referencia
                            ? money(
                                producto.pivot.precio_referencia
                              )
                            : 'Sin precio de referencia'
                        "
                      >
                        {{ producto.nombre }}
                      </span>

                      <span
                        v-if="!proveedor.productos?.length"
                        class="text-muted"
                      >
                        Sin productos asociados
                      </span>
                    </td>

                    <td
                      v-if="canEdit || canDelete"
                      class="text-center text-nowrap"
                    >
                      <button
                        v-if="canEdit"
                        type="button"
                        class="btn btn-warning btn-sm mr-1"
                        title="Modificar proveedor"
                        @click="abrirEditar(proveedor)"
                      >
                        <i class="fas fa-edit"></i>
                      </button>

                      <button
                        v-if="canDelete"
                        type="button"
                        class="btn btn-danger btn-sm"
                        title="Desactivar proveedor"
                        :disabled="
                          eliminandoId === proveedor.id
                        "
                        @click="eliminarProveedor(proveedor)"
                      >
                        <i
                          :class="
                            eliminandoId === proveedor.id
                              ? 'fas fa-spinner fa-spin'
                              : 'fas fa-trash'
                          "
                        ></i>
                      </button>
                    </td>
                  </tr>

                  <tr v-if="!proveedoresFiltrados.length">
                    <td
                      :colspan="
                        canEdit || canDelete ? 7 : 6
                      "
                      class="text-center text-muted py-4"
                    >
                      No existen proveedores que coincidan
                      con la búsqueda.
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </section>

    <NoPermiso
      v-else
      mensaje="
        No tienes permisos para consultar proveedores.
      "
    />

    <div
      v-if="modalAbierto"
      class="modal fade show"
      style="display: block;"
      tabindex="-1"
      role="dialog"
      aria-modal="true"
      aria-labelledby="proveedor-modal-title"
      @click.self="cerrarModal"
    >
      <div
        class="modal-dialog modal-xl modal-dialog-scrollable"
        role="document"
      >
        <div class="modal-content">
          <form @submit.prevent="guardar">
            <div class="modal-header">
              <h2
                id="proveedor-modal-title"
                class="modal-title h5"
              >
                {{ tituloModal }}
              </h2>

              <button
                type="button"
                class="close"
                aria-label="Cerrar"
                :disabled="form.processing"
                @click="cerrarModal"
              >
                <span aria-hidden="true">&times;</span>
              </button>
            </div>

            <div class="modal-body">
              <div
                v-if="erroresFormulario.length"
                class="alert alert-danger"
                role="alert"
              >
                <strong>
                  Corrige los siguientes datos:
                </strong>

                <ul class="mb-0 pl-3">
                  <li
                    v-for="error in erroresFormulario"
                    :key="error"
                  >
                    {{ error }}
                  </li>
                </ul>
              </div>

              <h3 class="h6 font-weight-bold">
                Información comercial
              </h3>

              <div class="row">
                <div class="col-md-6 form-group">
                  <label for="razon-social">
                    Razón social
                    <span class="text-danger">*</span>
                  </label>

                  <input
                    id="razon-social"
                    v-model="form.razon_social"
                    type="text"
                    class="form-control"
                    :class="{
                      'is-invalid':
                        form.errors.razon_social,
                    }"
                    maxlength="255"
                    required
                    autocomplete="organization"
                  >

                  <div
                    v-if="form.errors.razon_social"
                    class="invalid-feedback"
                  >
                    {{ form.errors.razon_social }}
                  </div>
                </div>

                <div class="col-md-6 form-group">
                  <label for="nombre-comercial">
                    Nombre comercial
                  </label>

                  <input
                    id="nombre-comercial"
                    v-model="form.nombre_comercial"
                    type="text"
                    class="form-control"
                    maxlength="255"
                  >
                </div>

                <div class="col-md-4 form-group">
                  <label for="nit">NIT</label>

                  <input
                    id="nit"
                    v-model="form.nit"
                    type="text"
                    class="form-control"
                    maxlength="50"
                    autocomplete="off"
                  >
                </div>

                <div class="col-md-4 form-group">
                  <label for="contacto">
                    Nombre de contacto
                  </label>

                  <input
                    id="contacto"
                    v-model="form.nombre_contacto"
                    type="text"
                    class="form-control"
                    maxlength="255"
                    autocomplete="name"
                  >
                </div>

                <div class="col-md-4 form-group">
                  <label for="telefono">Teléfono</label>

                  <input
                    id="telefono"
                    v-model="form.telefono"
                    type="tel"
                    class="form-control"
                    maxlength="30"
                    autocomplete="tel"
                  >
                </div>

                <div class="col-md-6 form-group">
                  <label for="correo">Correo</label>

                  <input
                    id="correo"
                    v-model="form.email"
                    type="email"
                    class="form-control"
                    maxlength="255"
                    autocomplete="email"
                  >
                </div>

                <div class="col-md-6 form-group">
                  <label for="direccion">Dirección</label>

                  <input
                    id="direccion"
                    v-model="form.direccion"
                    type="text"
                    class="form-control"
                    maxlength="255"
                    autocomplete="street-address"
                  >
                </div>

                <div class="col-12 form-group">
                  <label for="observacion">
                    Observación
                  </label>

                  <textarea
                    id="observacion"
                    v-model="form.observacion"
                    class="form-control"
                    rows="2"
                    maxlength="255"
                  ></textarea>
                </div>
              </div>

              <hr>

              <div
                class="d-flex flex-wrap
                       justify-content-between
                       align-items-center mb-2"
              >
                <div>
                  <h3 class="h6 font-weight-bold mb-1">
                    Productos suministrados
                  </h3>

                  <p class="text-muted small mb-0">
                    Selecciona los productos que pueden
                    comprarse a este proveedor.
                  </p>
                </div>

                <span class="badge badge-primary">
                  {{ form.productos.length }}
                  seleccionado(s)
                </span>
              </div>

              <div class="table-responsive product-table">
                <table
                  class="table table-sm table-bordered mb-0"
                >
                  <thead>
                    <tr>
                      <th class="text-center">Asignar</th>
                      <th>Producto</th>
                      <th>Código del proveedor</th>
                      <th>Precio de referencia</th>
                      <th>Plazo de entrega</th>
                    </tr>
                  </thead>

                  <tbody>
                    <tr
                      v-for="producto in productos"
                      :key="producto.id"
                    >
                      <td class="text-center align-middle">
                        <input
                          :id="`producto-${producto.id}`"
                          type="checkbox"
                          :checked="
                            estaSeleccionado(producto.id)
                          "
                          :disabled="form.processing"
                          @change="alternarProducto(producto)"
                        >
                      </td>

                      <td class="align-middle">
                        <label
                          :for="`producto-${producto.id}`"
                          class="mb-0 font-weight-normal"
                        >
                          {{ producto.nombre }}
                        </label>

                        <div class="small text-muted">
                          Precio actual:
                          {{ money(producto.precio_compra) }}
                        </div>
                      </td>

                      <td>
                        <input
                          v-if="
                            estaSeleccionado(producto.id)
                          "
                          v-model="
                            detalleProducto(producto.id)
                              .codigo_proveedor
                          "
                          type="text"
                          class="form-control form-control-sm"
                          maxlength="100"
                          placeholder="Código opcional"
                        >

                        <span v-else class="text-muted">—</span>
                      </td>

                      <td>
                        <input
                          v-if="
                            estaSeleccionado(producto.id)
                          "
                          v-model="
                            detalleProducto(producto.id)
                              .precio_referencia
                          "
                          type="number"
                          class="form-control form-control-sm"
                          min="0"
                          step="0.01"
                          placeholder="0.00"
                        >

                        <span v-else class="text-muted">—</span>
                      </td>

                      <td>
                        <div
                          v-if="
                            estaSeleccionado(producto.id)
                          "
                          class="input-group input-group-sm"
                        >
                          <input
                            v-model="
                              detalleProducto(producto.id)
                                .plazo_entrega_dias
                            "
                            type="number"
                            class="form-control"
                            min="0"
                            max="3650"
                            step="1"
                            placeholder="0"
                          >

                          <div class="input-group-append">
                            <span class="input-group-text">
                              días
                            </span>
                          </div>
                        </div>

                        <span v-else class="text-muted">—</span>
                      </td>
                    </tr>

                    <tr v-if="!productos.length">
                      <td
                        colspan="5"
                        class="text-center text-muted py-3"
                      >
                        No existen productos activos para
                        asociar.
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <div class="modal-footer">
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
                :disabled="form.processing"
              >
                <i
                  :class="
                    form.processing
                      ? 'fas fa-spinner fa-spin mr-1'
                      : 'fas fa-save mr-1'
                  "
                ></i>

                {{
                  editandoId
                    ? 'Guardar cambios'
                    : 'Registrar proveedor'
                }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <div
      v-if="modalAbierto"
      class="modal-backdrop fade show"
    ></div>
  </AppLayout>
</template>

<style scoped>
.modal {
  overflow-y: auto;
}

.product-table {
  max-height: 420px;
  overflow-y: auto;
}

.product-table th {
  position: sticky;
  top: 0;
  z-index: 2;
  background: var(--dc-surface-2, #f8f9fa);
}

.table th {
  white-space: nowrap;
}

textarea {
  resize: vertical;
}
</style>
