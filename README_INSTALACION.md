# Parche: buscadores funcionales en todos los listados

## Objetivo

Este parche estandariza el buscador de los listados del sistema Distribuidora Carla.

Características:

- búsqueda instantánea sin recargar la página;
- ignora mayúsculas y minúsculas;
- ignora tildes y diacríticos;
- permite escribir varias palabras y exige que todas coincidan;
- botón para limpiar la búsqueda;
- contador de registros encontrados;
- mensaje cuando no existen coincidencias;
- conserva permisos, botones, modales y acciones actuales;
- no requiere migraciones ni cambios en PostgreSQL;
- no agrega dependencias NPM.

## Módulos cubiertos

1. Usuarios.
2. Roles y matriz de acceso.
3. Registro de clientes.
4. Proveedores.
5. Productos.
6. Compras.
7. Inventario.
8. Pedidos / Mis pedidos.
9. Entregas.
10. Pagos.
11. Planes de pago.
12. Cuotas.
13. Mis cuotas del cliente.

El módulo Reportes conserva sus filtros especializados por fecha y producto, porque no es un CRUD de listado único.

## Archivos nuevos

- `resources/js/Components/TableSearch.vue`
- `resources/js/Composables/useTableSearch.js`

## Archivos modificados

- `resources/js/Components/CrudIndex.vue`
- `resources/js/Pages/Usuario/Index.vue`
- `resources/js/Pages/Rol/Index.vue`
- `resources/js/Pages/Cliente/Index.vue`
- `resources/js/Pages/Cliente/MisCuotas.vue`
- `resources/js/Pages/Proveedor/Index.vue`
- `resources/js/Pages/Producto/Index.vue`
- `resources/js/Pages/Compra/Index.vue`
- `resources/js/Pages/Inventario/Index.vue`
- `resources/js/Pages/Pedido/Index.vue`
- `resources/js/Pages/Entrega/Index.vue`
- `resources/js/Pages/Pago/Index.vue`
- `resources/js/Pages/Planes/Index.vue`
- `resources/js/Pages/Cuota/Index.vue`

## Instalación segura

Ejecutar desde la raíz del proyecto:

```powershell
git add .
git commit -m "Respaldo antes de unificar buscadores"
```

Descomprimir el ZIP y copiar la carpeta `resources` sobre la raíz del proyecto, aceptando reemplazar los archivos indicados.

Después ejecutar:

```powershell
Remove-Item public\hot -Force -ErrorAction SilentlyContinue
php artisan optimize:clear
npm run build
```

Para iniciar Laravel:

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

No ejecutar:

```powershell
php artisan migrate:fresh
```

Este parche no incluye migraciones ni seeders.

## Validación funcional

En cada módulo:

1. Confirmar que aparece el buscador sobre la tabla.
2. Buscar por un texto visible del registro.
3. Probar una palabra con mayúsculas y minúsculas.
4. Probar una palabra con y sin tilde, por ejemplo `José` y `Jose`.
5. Escribir dos palabras, por ejemplo `cliente ana`.
6. Confirmar que el contador cambia.
7. Pulsar el botón `X` para limpiar.
8. Confirmar que los botones Editar, Eliminar, Ver detalle, Pago y QR mantienen su comportamiento.

Pruebas rápidas recomendadas:

- Usuarios: nombre, CI, correo, usuario o rol.
- Roles: nombre, descripción, cantidad de usuarios o funcionalidad.
- Proveedores: razón social, NIT, contacto o producto.
- Compras: ID, fecha, proveedor, producto, estado o total.
- Pedidos: ID, cliente, fecha, producto, estado o total.
- Inventario: producto, tipo, origen, fecha o descripción.
- Cuotas: plan, pedido, número, vencimiento, monto o estado.

## Reversión

Antes de hacer un nuevo commit, se puede restaurar el respaldo con:

```powershell
git restore resources/js/Components/CrudIndex.vue
git restore resources/js/Pages/Usuario/Index.vue
git restore resources/js/Pages/Rol/Index.vue
git restore resources/js/Pages/Cliente/Index.vue
git restore resources/js/Pages/Cliente/MisCuotas.vue
git restore resources/js/Pages/Proveedor/Index.vue
git restore resources/js/Pages/Producto/Index.vue
git restore resources/js/Pages/Compra/Index.vue
git restore resources/js/Pages/Inventario/Index.vue
git restore resources/js/Pages/Pedido/Index.vue
git restore resources/js/Pages/Entrega/Index.vue
git restore resources/js/Pages/Pago/Index.vue
git restore resources/js/Pages/Planes/Index.vue
git restore resources/js/Pages/Cuota/Index.vue

Remove-Item resources\js\Components\TableSearch.vue -Force
Remove-Item resources\js\Composables\useTableSearch.js -Force

php artisan optimize:clear
npm run build
```
