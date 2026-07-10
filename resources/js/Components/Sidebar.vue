<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();

const privilegios = computed(
  () => page.props.auth?.privilegios ?? {},
);

const puede = (funcionalidad, accion = 'leer') => Boolean(
  privilegios.value?.[funcionalidad]?.[accion],
);

const puedeAlguno = funcionalidades => funcionalidades.some(
  funcionalidad => puede(funcionalidad),
);

const rutaActiva = patron => route().current(patron);

const grupoActivo = patrones => patrones.some(
  patron => rutaActiva(patron),
);
</script>

<template>
  <div class="sidebar">
    <nav class="mt-2">
      <ul
        class="nav nav-pills nav-sidebar flex-column"
        data-widget="treeview"
        role="menu"
        data-accordion="false"
      >
        <li
          v-if="puedeAlguno(['Usuario', 'Rol'])"
          class="nav-item"
          :class="{ 'menu-open': grupoActivo(['usuario.*', 'rol.*']) }"
        >
          <a
            href="#"
            class="nav-link"
            :class="{ active: grupoActivo(['usuario.*', 'rol.*']) }"
            @click.prevent
          >
            <i class="nav-icon fas fa-users-cog"></i>
            <p>
              Administración
              <i class="right fas fa-angle-left"></i>
            </p>
          </a>

          <ul class="nav nav-treeview">
            <li v-if="puede('Usuario')" class="nav-item">
              <Link
                :href="route('usuario.index')"
                class="nav-link"
                :class="{ active: rutaActiva('usuario.*') }"
              >
                <i class="far fa-circle nav-icon"></i>
                <p>Usuarios</p>
              </Link>
            </li>

            <li v-if="puede('Rol')" class="nav-item">
              <Link
                :href="route('rol.index')"
                class="nav-link"
                :class="{ active: rutaActiva('rol.*') }"
              >
                <i class="far fa-circle nav-icon"></i>
                <p>Roles y permisos</p>
              </Link>
            </li>
          </ul>
        </li>

        <li
          v-if="puedeAlguno(['Producto', 'Compra', 'Inventario'])"
          class="nav-item"
          :class="{
            'menu-open': grupoActivo([
              'producto.*',
              'compra.*',
              'inventario.*',
            ]),
          }"
        >
          <a
            href="#"
            class="nav-link"
            :class="{
              active: grupoActivo([
                'producto.*',
                'compra.*',
                'inventario.*',
              ]),
            }"
            @click.prevent
          >
            <i class="nav-icon fas fa-boxes"></i>
            <p>
              Abastecimiento
              <i class="right fas fa-angle-left"></i>
            </p>
          </a>

          <ul class="nav nav-treeview">
            <li v-if="puede('Producto')" class="nav-item">
              <Link
                :href="route('producto.index')"
                class="nav-link"
                :class="{ active: rutaActiva('producto.*') }"
              >
                <i class="far fa-circle nav-icon"></i>
                <p>Productos</p>
              </Link>
            </li>

            <li v-if="puede('Compra')" class="nav-item">
              <Link
                :href="route('compra.index')"
                class="nav-link"
                :class="{ active: rutaActiva('compra.*') }"
              >
                <i class="far fa-circle nav-icon"></i>
                <p>Compras</p>
              </Link>
            </li>

            <li v-if="puede('Inventario')" class="nav-item">
              <Link
                :href="route('inventario.index')"
                class="nav-link"
                :class="{ active: rutaActiva('inventario.*') }"
              >
                <i class="far fa-circle nav-icon"></i>
                <p>Inventario</p>
              </Link>
            </li>
          </ul>
        </li>

        <li
          v-if="puedeAlguno([
            'Pedido',
            'Entrega',
            'Pago',
            'PlanPago',
            'Cuota',
          ])"
          class="nav-item"
          :class="{
            'menu-open': grupoActivo([
              'pedido.*',
              'entrega.*',
              'pago.*',
              'pagos.*',
              'planes.*',
              'cuota.*',
            ]),
          }"
        >
          <a
            href="#"
            class="nav-link"
            :class="{
              active: grupoActivo([
                'pedido.*',
                'entrega.*',
                'pago.*',
                'pagos.*',
                'planes.*',
                'cuota.*',
              ]),
            }"
            @click.prevent
          >
            <i class="nav-icon fas fa-truck-loading"></i>
            <p>
              Operaciones
              <i class="right fas fa-angle-left"></i>
            </p>
          </a>

          <ul class="nav nav-treeview">
            <li v-if="puede('Pedido')" class="nav-item">
              <Link
                :href="route('pedido.index')"
                class="nav-link"
                :class="{ active: rutaActiva('pedido.*') }"
              >
                <i class="far fa-circle nav-icon"></i>
                <p>Pedidos</p>
              </Link>
            </li>

            <li v-if="puede('Entrega')" class="nav-item">
              <Link
                :href="route('entrega.index')"
                class="nav-link"
                :class="{ active: rutaActiva('entrega.*') }"
              >
                <i class="far fa-circle nav-icon"></i>
                <p>Entregas</p>
              </Link>
            </li>

            <li v-if="puede('Pago')" class="nav-item">
              <Link
                :href="route('pago.index')"
                class="nav-link"
                :class="{
                  active: grupoActivo(['pago.*', 'pagos.*']),
                }"
              >
                <i class="far fa-circle nav-icon"></i>
                <p>Pagos</p>
              </Link>
            </li>

            <li v-if="puede('PlanPago')" class="nav-item">
              <Link
                :href="route('planes.index')"
                class="nav-link"
                :class="{ active: rutaActiva('planes.*') }"
              >
                <i class="far fa-circle nav-icon"></i>
                <p>Planes de pago</p>
              </Link>
            </li>

            <li v-if="puede('Cuota')" class="nav-item">
              <Link
                :href="route('cuota.index')"
                class="nav-link"
                :class="{ active: rutaActiva('cuota.*') }"
              >
                <i class="far fa-circle nav-icon"></i>
                <p>Cuotas</p>
              </Link>
            </li>
          </ul>
        </li>

        <li
          v-if="puede('Reportes')"
          class="nav-item"
          :class="{
            'menu-open': grupoActivo([
              'reportes.*',
              'estadisticas.*',
            ]),
          }"
        >
          <a
            href="#"
            class="nav-link"
            :class="{
              active: grupoActivo([
                'reportes.*',
                'estadisticas.*',
              ]),
            }"
            @click.prevent
          >
            <i class="nav-icon fas fa-chart-bar"></i>
            <p>
              Reportes
              <i class="right fas fa-angle-left"></i>
            </p>
          </a>

          <ul class="nav nav-treeview">
            <li class="nav-item">
              <Link
                :href="route('reportes.index')"
                class="nav-link"
                :class="{ active: rutaActiva('reportes.*') }"
              >
                <i class="far fa-circle nav-icon"></i>
                <p>Resumen general</p>
              </Link>
            </li>

            <li class="nav-item">
              <Link
                :href="route('estadisticas.index')"
                class="nav-link"
                :class="{ active: rutaActiva('estadisticas.*') }"
              >
                <i class="far fa-circle nav-icon"></i>
                <p>Estadísticas de acceso</p>
              </Link>
            </li>
          </ul>
        </li>

        <li class="nav-item">
          <Link
            :href="route('profile.edit')"
            class="nav-link"
            :class="{ active: rutaActiva('profile.*') }"
          >
            <i class="nav-icon fas fa-user-circle"></i>
            <p>Mi perfil</p>
          </Link>
        </li>
      </ul>
    </nav>
  </div>
</template>
