<script setup>
import { Link, useForm, usePage, router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ControlSidebar from '../Components/ControlSidebar.vue';
import Footer from '../Components/Footer.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const flashSuccess = computed(() => page.props.flash?.success);
const errors = computed(() => page.props.errors || {});
const hasErrors = computed(() => Object.keys(errors.value).length > 0);
const userEstilo = computed(() => user.value ? user.value.estilo : null);
const menu = computed(() => page.props.auth?.menu ?? []);
const notificaciones = ref(
  page.props.auth?.notificaciones ?? { no_leidas: 0, items: [] },
);
const notificacionesNoLeidas = computed(
  () => Number(notificaciones.value?.no_leidas || 0),
);
const etiquetaNotificaciones = computed(() => {
  const cantidad = notificacionesNoLeidas.value;

  if (cantidad === 0) return 'No tienes notificaciones nuevas';
  if (cantidad === 1) return 'Tienes 1 notificación nueva';

  return `Tienes ${cantidad} notificaciones nuevas`;
});
const contadorCampana = computed(() => (
  notificacionesNoLeidas.value > 99
    ? '99+'
    : notificacionesNoLeidas.value
));
const openMenu = ref(null);
let intervaloNotificaciones = null;
const fontSize = ref(localStorage.getItem('dc-font-size') || 'normal');
const highContrast = ref(localStorage.getItem('dc-high-contrast') === '1');
const logoUrl = '/inf513/grupo12sc/proyecto2/public/logo.png';

const can = (funcionalidad) => {
  return page.props.auth.privilegios?.[funcionalidad]?.leer;
};

const normalizePath = (value) => {
  const path = String(value || '/').split('?')[0].replace(/\/+$/, '');
  return path || '/';
};

const isActive = (path) => {
  const currentPath = normalizePath(page.url);
  const targetPath = normalizePath(path);

  return currentPath === targetPath
    || (targetPath !== '/' && currentPath.startsWith(`${targetPath}/`));
};

const menuHasActiveChild = (item) => (
  Array.isArray(item.children)
  && item.children.some(child => isActive(child.active_path || child.ruta))
);

const toggleMenu = (menuKey) => {
  openMenu.value = openMenu.value === menuKey ? null : menuKey;
};

const setInitialMenu = () => {
  const activeGroup = menu.value.find(item => menuHasActiveChild(item));
  openMenu.value = activeGroup?.clave ?? null;
};

const temaPorHorario = () => {
  const hora = new Date().getHours();
  return hora >= 6 && hora < 19 ? 2 : 4;
};

const tema = (estilo) => {
  const estiloReal = Number(estilo) === 5 ? temaPorHorario() : Number(estilo || 2);

  const temas = {
    1: {
      nombre: 'jovenes',
      bg: '#edf4ff', surface: '#ffffff', surface2: '#f7fbff', sidebar: '#1f3b73', sidebarText: '#f8fbff',
      text: '#18233f', muted: '#5f6f8f', border: '#c9d8f2', primary: '#2563eb', primaryText: '#ffffff', input: '#ffffff',
    },
    2: {
      nombre: 'adultos',
      bg: '#f4f6f9', surface: '#ffffff', surface2: '#fafafa', sidebar: '#263238', sidebarText: '#ffffff',
      text: '#1f2937', muted: '#6b7280', border: '#d6dce5', primary: '#0f766e', primaryText: '#ffffff', input: '#ffffff',
    },
    3: {
      nombre: 'ninos',
      bg: '#fff7da', surface: '#ffffff', surface2: '#fff1ba', sidebar: '#ff7a59', sidebarText: '#1f2937',
      text: '#263238', muted: '#5d4e3f', border: '#ffd166', primary: '#00a7b5', primaryText: '#ffffff', input: '#ffffff',
    },
    4: {
      nombre: 'noche',
      bg: '#111827', surface: '#1f2937', surface2: '#243244', sidebar: '#0b1220', sidebarText: '#f9fafb',
      text: '#f9fafb', muted: '#cbd5e1', border: '#374151', primary: '#60a5fa', primaryText: '#0b1220', input: '#111827',
    },
  };

  return temas[estiloReal] || temas[2];
};

const cambiarFondo = (estilo) => {
  const t = tema(estilo);
  document.body.className = `dc-theme-${t.nombre} hold-transition sidebar-mini layout-fixed`;

  const cssRules = `
    :root{
      --dc-bg:${t.bg};
      --dc-surface:${t.surface};
      --dc-surface-2:${t.surface2};
      --dc-sidebar:${t.sidebar};
      --dc-sidebar-text:${t.sidebarText};
      --dc-text:${t.text};
      --dc-muted:${t.muted};
      --dc-border:${t.border};
      --dc-primary:${t.primary};
      --dc-primary-text:${t.primaryText};
      --dc-input:${t.input};
    }
    body, .wrapper{background:var(--dc-bg)!important;color:var(--dc-text)!important;}
    .content-wrapper{background:var(--dc-bg)!important;color:var(--dc-text)!important;}
    .main-header{background:var(--dc-surface)!important;border-bottom:1px solid var(--dc-border)!important;color:var(--dc-text)!important;}
    .main-header .nav-link,.main-header a{color:var(--dc-text)!important;background:transparent!important;}
    .main-sidebar,.sidebar{background:var(--dc-sidebar)!important;color:var(--dc-sidebar-text)!important;}
    .brand-link{background:rgba(0,0,0,.08)!important;color:var(--dc-sidebar-text)!important;border-bottom:1px solid rgba(255,255,255,.12)!important;}
    .nav-sidebar .nav-link{color:var(--dc-sidebar-text)!important;border-radius:10px;margin:2px 8px;}
    .nav-sidebar .nav-link p,.nav-sidebar .nav-icon,.nav-sidebar .right{color:var(--dc-sidebar-text)!important;}
    .nav-sidebar .nav-link:hover,.nav-sidebar .menu-open>.nav-link,.nav-sidebar .nav-link.active{background:rgba(255,255,255,.18)!important;color:var(--dc-sidebar-text)!important;}
    .nav-treeview{padding-left:.25rem;}
    .nav-treeview .nav-link{background:rgba(255,255,255,.08)!important;margin-left:14px;}
    .card,.modal-content,.dropdown-menu{background:var(--dc-surface)!important;color:var(--dc-text)!important;border-color:var(--dc-border)!important;}
    .card-header,.modal-header,.modal-footer{background:var(--dc-surface-2)!important;color:var(--dc-text)!important;border-color:var(--dc-border)!important;}
    .card-body{background:var(--dc-surface)!important;color:var(--dc-text)!important;}
    .table,.table th,.table td,.table-hover tbody tr:hover{color:var(--dc-text)!important;border-color:var(--dc-border)!important;}
    .table thead th{background:var(--dc-surface-2)!important;color:var(--dc-text)!important;border-color:var(--dc-border)!important;}
    .table-striped tbody tr:nth-of-type(odd){background-color:rgba(127,127,127,.08)!important;}
    .form-control,.custom-select,input,select,textarea{background:var(--dc-input)!important;color:var(--dc-text)!important;border-color:var(--dc-border)!important;}
    .form-control::placeholder{color:var(--dc-muted)!important;}
    label,.text-muted,.help-block{color:var(--dc-muted)!important;}
    .btn-primary{background:var(--dc-primary)!important;border-color:var(--dc-primary)!important;color:var(--dc-primary-text)!important;}
    .pagination .page-link{background:var(--dc-surface)!important;color:var(--dc-text)!important;border-color:var(--dc-border)!important;}
    .pagination .active .page-link{background:var(--dc-primary)!important;color:var(--dc-primary-text)!important;}
    .main-footer{background:var(--dc-surface)!important;color:var(--dc-text)!important;border-top:1px solid var(--dc-border)!important;}
    .dropdown-item{color:var(--dc-text)!important;}
    .dropdown-item:hover{background:var(--dc-surface-2)!important;}
    .dc-high-contrast body,.dc-high-contrast .content-wrapper,.dc-high-contrast .card,.dc-high-contrast .card-body,.dc-high-contrast .main-header,.dc-high-contrast .main-footer{background:#000!important;color:#fff!important;}
    .dc-high-contrast .table,.dc-high-contrast .table th,.dc-high-contrast .table td,.dc-high-contrast label,.dc-high-contrast p,.dc-high-contrast h1,.dc-high-contrast h2,.dc-high-contrast h3,.dc-high-contrast h4,.dc-high-contrast h5{color:#fff!important;}
    .dc-high-contrast .form-control,.dc-high-contrast input,.dc-high-contrast select,.dc-high-contrast textarea{background:#000!important;color:#fff!important;border-color:#fff!important;}
    .dc-font-small{font-size:14px;}
    .dc-font-normal{font-size:16px;}
    .dc-font-large{font-size:18px;}
    .dc-font-large .table,.dc-font-large .form-control,.dc-font-large .btn{font-size:1.05rem;}
  `;

  let hoja = document.getElementById('dc-theme-style');
  if (!hoja) {
    hoja = document.createElement('style');
    hoja.id = 'dc-theme-style';
    document.head.appendChild(hoja);
  }
  hoja.innerHTML = cssRules;
};

const aplicarAccesibilidad = () => {
  document.documentElement.classList.remove('dc-font-small', 'dc-font-normal', 'dc-font-large', 'dc-high-contrast');
  document.documentElement.classList.add(`dc-font-${fontSize.value}`);
  if (highContrast.value) document.documentElement.classList.add('dc-high-contrast');
  localStorage.setItem('dc-font-size', fontSize.value);
  localStorage.setItem('dc-high-contrast', highContrast.value ? '1' : '0');
};

const cambiarTamanoLetra = (tamano) => {
  fontSize.value = tamano;
  aplicarAccesibilidad();
};

const alternarContraste = () => {
  highContrast.value = !highContrast.value;
  aplicarAccesibilidad();
};

watch(userEstilo, (nuevoEstilo) => {
  cambiarFondo(nuevoEstilo);
}, { immediate: true });

watch([() => page.url, menu], () => setInitialMenu(), { deep: true });

watch(
  () => page.props.auth?.notificaciones,
  (nuevoResumen) => {
    if (nuevoResumen) {
      notificaciones.value = nuevoResumen;
    }
  },
  { deep: true },
);

const refrescarNotificaciones = async () => {
  if (!user.value || document.hidden) return;

  try {
    const response = await fetch(route('notificaciones.resumen'), {
      method: 'GET',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    });

    if (!response.ok) return;

    notificaciones.value = await response.json();
  } catch (error) {
    // El sondeo es auxiliar: una falla temporal no interrumpe la aplicación.
  }
};

const abrirNotificacion = (notificacion) => {
  const destino = notificacion?.url || '#';

  router.post(
    route('notificaciones.leer', notificacion.id),
    {},
    {
      preserveScroll: true,
      onSuccess: () => {
        if (destino && destino !== '#') {
          router.visit(destino);
        } else {
          refrescarNotificaciones();
        }
      },
    },
  );
};

const marcarTodasLeidas = () => {
  if (notificacionesNoLeidas.value === 0) return;

  router.post(
    route('notificaciones.leerTodas'),
    {},
    {
      preserveScroll: true,
      onSuccess: () => refrescarNotificaciones(),
    },
  );
};

onMounted(() => {
  setInitialMenu();
  aplicarAccesibilidad();
  nextTick(() => {
    if (window.$) {
      window.$('[data-widget="pushmenu"]').PushMenu?.('init');
    }
  });

  refrescarNotificaciones();
  intervaloNotificaciones = window.setInterval(
    refrescarNotificaciones,
    20000,
  );
});

onBeforeUnmount(() => {
  if (intervaloNotificaciones !== null) {
    window.clearInterval(intervaloNotificaciones);
  }
});

const form = useForm({
  buscar: ''
});

const realizarBusqueda = () => {
  form.buscar = String(form.buscar || '').trim();

  if (!form.buscar) {
    form.setError(
      'buscar',
      'Escriba un término para realizar la búsqueda.',
    );
    return;
  }

  form.clearErrors('buscar');

  form.get(route('reportes.buscar'), {
    preserveState: false,
    replace: true,
  });
};

const logout = () => {
  router.post(route('logout'));
};
</script>

<template>
  <a
    href="#main-content"
    class="dc-skip-link"
  >
    Saltar al contenido principal
  </a>

  <div class="wrapper">
    <div class="preloader flex-column justify-content-center align-items-center" v-if="false">
      <img class="animation__shake" :src="logoUrl" alt="A" height="60" width="60">
    </div>

    <nav
      class="main-header navbar navbar-expand navbar-white navbar-light"
      aria-label="Navegación principal"
    >
      <ul class="navbar-nav">
        <li class="nav-item">
          <a
            class="nav-link"
            data-widget="pushmenu"
            href="#"
            role="button"
            aria-label="Abrir o cerrar menú lateral"
            title="Menú lateral"
          >
            <i class="fas fa-bars" aria-hidden="true"></i>
          </a>
        </li>
        <li class="nav-item d-none d-sm-inline-block">
          <Link :href="route('dashboard')" class="nav-link">Principal</Link>
        </li>
        <li class="nav-item d-none d-sm-inline-block">
          <a
            href="/"
            class="nav-link"
            target="_blank"
            rel="noopener noreferrer"
            title="Abrir el sitio público en una pestaña nueva"
          >
            Sitio público
          </a>
        </li>
      </ul>

      <ul class="navbar-nav ml-auto">
        <li class="nav-item d-none d-md-block mr-2">
          <form class="form-inline" @submit.prevent="realizarBusqueda">
            <div class="input-group input-group-sm dc-global-search">
              <input class="form-control" type="search" name="buscar" placeholder="Buscar productos, proveedores, pedidos, pagos, usuarios..."
                v-model="form.buscar"
                aria-label="Buscar en el sistema"
                autocomplete="off"
                :class="{ 'is-invalid': form.errors.buscar }"
                :disabled="form.processing"
              >
              <div class="input-group-append">
                <button
                  class="btn btn-primary"
                  type="submit"
                  aria-label="Ejecutar búsqueda"
                  title="Buscar"
                  :disabled="form.processing"
                >
                  <i class="fas fa-search" aria-hidden="true"></i>
                </button>
              </div>
            </div>
          </form>
        </li>

        <li class="nav-item dropdown">
          <a
            class="nav-link"
            data-toggle="dropdown"
            href="#"
            role="button"
            aria-haspopup="true"
            :aria-label="etiquetaNotificaciones"
            title="Notificaciones"
          >
            <i class="far fa-bell" aria-hidden="true"></i>
            <span
              v-if="notificacionesNoLeidas > 0"
              class="badge badge-warning navbar-badge"
            >
              {{ contadorCampana }}
            </span>
          </a>

          <div
            class="dropdown-menu dropdown-menu-lg dropdown-menu-right dc-notifications-menu"
          >
            <span class="dropdown-item dropdown-header">
              {{ etiquetaNotificaciones }}
            </span>
            <div class="dropdown-divider"></div>

            <template v-if="notificaciones.items?.length">
              <button
                v-for="notificacion in notificaciones.items"
                :key="notificacion.id"
                type="button"
                class="dropdown-item dc-notification-item"
                :class="{ 'dc-notification-unread': !notificacion.leida }"
                @click="abrirNotificacion(notificacion)"
              >
                <div class="d-flex align-items-start">
                  <i
                    :class="[notificacion.icono, 'mr-3', 'mt-1']"
                    aria-hidden="true"
                  ></i>
                  <span class="dc-notification-content">
                    <strong class="d-block">
                      {{ notificacion.titulo }}
                    </strong>
                    <span class="d-block text-sm">
                      {{ notificacion.mensaje }}
                    </span>
                    <small class="text-muted">
                      {{ notificacion.creada_hace }}
                    </small>
                  </span>
                </div>
              </button>
              <div class="dropdown-divider"></div>
              <button
                type="button"
                class="dropdown-item dropdown-footer text-center"
                :disabled="notificacionesNoLeidas === 0"
                @click="marcarTodasLeidas"
              >
                Marcar todas como leídas
              </button>
            </template>

            <span v-else class="dropdown-item text-center text-muted py-3">
              No tienes notificaciones.
            </span>
          </div>
        </li>

        <li class="nav-item dropdown">
          <a
            class="nav-link dropdown-toggle"
            data-toggle="dropdown"
            href="#"
            role="button"
            aria-haspopup="true"
            aria-label="Opciones de la cuenta"
          >
            {{ user ? user.email : 'Invitado' }}
          </a>
          <div class="dropdown-menu dropdown-menu-lg dropdown-menu-right">
            <Link :href="route('profile.edit')" class="dropdown-item">
              Perfil
            </Link>
            <Link
              v-if="can('MisCuotas')"
              :href="route('mis-cuotas.index')"
              class="dropdown-item"
            >
              <i class="fas fa-file-invoice-dollar mr-2"></i>
              Mis cuotas
            </Link>
            <div class="dropdown-divider"></div>
            <button @click="logout" class="dropdown-item">Cerrar sesión</button>
          </div>
        </li>

        <li class="nav-item dropdown">
          <a
            class="nav-link dropdown-toggle"
            data-toggle="dropdown"
            href="#"
            role="button"
            aria-haspopup="true"
          >
            Temas
          </a>
          <div class="dropdown-menu dropdown-menu-right">
            <Link :href="route('cargarEstilo', { estilo: '1' })" class="dropdown-item">Jóvenes</Link>
            <Link :href="route('cargarEstilo', { estilo: '2' })" class="dropdown-item">Adultos / Día</Link>
            <Link :href="route('cargarEstilo', { estilo: '3' })" class="dropdown-item">Niños</Link>
            <Link :href="route('cargarEstilo', { estilo: '4' })" class="dropdown-item">Noche</Link>
            <Link :href="route('cargarEstilo', { estilo: '5' })" class="dropdown-item">Automático día/noche</Link>
          </div>
        </li>

        <li class="nav-item dropdown">
          <a
            class="nav-link dropdown-toggle"
            data-toggle="dropdown"
            href="#"
            role="button"
            aria-haspopup="true"
          >
            Accesibilidad
          </a>
          <div class="dropdown-menu dropdown-menu-right">
            <button class="dropdown-item" type="button" @click="cambiarTamanoLetra('small')">Letra pequeña</button>
            <button class="dropdown-item" type="button" @click="cambiarTamanoLetra('normal')">Letra normal</button>
            <button class="dropdown-item" type="button" @click="cambiarTamanoLetra('large')">Letra grande</button>
            <div class="dropdown-divider"></div>
            <button class="dropdown-item" type="button" @click="alternarContraste">
              {{ highContrast ? 'Desactivar alto contraste' : 'Activar alto contraste' }}
            </button>
          </div>
        </li>

        <li class="nav-item">
          <a
            class="nav-link"
            data-widget="fullscreen"
            href="#"
            role="button"
            aria-label="Activar pantalla completa"
            title="Pantalla completa"
          >
            <i
              class="fas fa-expand-arrows-alt"
              aria-hidden="true"
            ></i>
          </a>
        </li>
      </ul>
    </nav>

    <aside class="main-sidebar sidebar-dark-primary elevation-4">
      <Link :href="route('dashboard')" class="brand-link" style="text-decoration: none;">
        <img :src="logoUrl" alt="DC" class="brand-image img-circle elevation-3" style="opacity: .8">
        <span><b>Distribuidora Carla</b></span>
      </Link>

      <div class="sidebar">
        <nav class="mt-2">
          <ul class="nav nav-pills nav-sidebar flex-column" role="menu">
            <li
              v-for="item in menu"
              :key="item.id"
              class="nav-item"
              :class="{
                'menu-is-opening menu-open': item.children.length > 0
                  && openMenu === item.clave,
              }"
            >
              <template v-if="item.children.length > 0">
                <a
                  href="#"
                  class="nav-link"
                  :class="{ active: menuHasActiveChild(item) }"
                  :aria-expanded="openMenu === item.clave"
                  @click.prevent="toggleMenu(item.clave)"
                >
                  <i :class="['nav-icon', item.icono]" aria-hidden="true"></i>
                  <p>
                    {{ item.nombre }}
                    <i class="right fas fa-angle-left" aria-hidden="true"></i>
                  </p>
                </a>

                <ul
                  class="nav nav-treeview"
                  v-show="openMenu === item.clave"
                >
                  <li
                    v-for="child in item.children"
                    :key="child.id"
                    class="nav-item"
                  >
                    <Link
                      :href="child.ruta"
                      class="nav-link"
                      :class="{
                        active: isActive(child.active_path || child.ruta),
                      }"
                    >
                      <i
                        :class="[child.icono, 'nav-icon']"
                        aria-hidden="true"
                      ></i>
                      <p>{{ child.nombre }}</p>
                    </Link>
                  </li>
                </ul>
              </template>

              <Link
                v-else
                :href="item.ruta"
                class="nav-link"
                :class="{ active: isActive(item.active_path || item.ruta) }"
              >
                <i :class="['nav-icon', item.icono]" aria-hidden="true"></i>
                <p>{{ item.nombre }}</p>
              </Link>
            </li>
          </ul>
        </nav>
      </div>
    </aside>

    <main
      id="main-content"
      class="content-wrapper"
      tabindex="-1"
    >
      <br>
      <section class="content">
        <div class="container-fluid">
          <div v-if="flashSuccess" class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="icon fas fa-check"></i> {{ flashSuccess }}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
          </div>

          <div v-if="hasErrors" class="alert alert-danger alert-dismissible fade show" role="alert">
            <h5><i class="icon fas fa-ban"></i> ¡Atención!</h5>
            <ul class="mb-0 pl-3"><li v-for="(error, key) in errors" :key="key">{{ error }}</li></ul>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
          </div>

          <div v-if="form.processing" class="loading-content">
            <i class="fas fa-circle-notch fa-spin fa-3x text-primary"></i>
            <h4 class="text-primary mt-3 font-weight-light">Buscando...</h4>
          </div>

          <div class="app"><slot /></div>
        </div>
      </section>
    </main>

    <Footer />

    <ControlSidebar />
  </div>
</template>

<style scoped>
.loading-content { text-align: center; }
.nav-treeview { display: block; }
.nav-sidebar .menu-open > .nav-link .right { transform: rotate(-90deg); transition: transform .2s ease; }
.dc-notifications-menu { max-height: 70vh; overflow-y: auto; }
.dc-notification-item { white-space: normal; border: 0; }
.dc-notification-content { min-width: 0; flex: 1; }
.dc-notification-unread { border-left: 3px solid var(--dc-primary); background: var(--dc-surface-2) !important; }
.dc-notification-item:disabled { cursor: default; }
</style>
