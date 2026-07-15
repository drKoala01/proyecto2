# Fase 1 — Proveedor como entidad comercial independiente

## Alcance de esta fase

Esta entrega realiza una transición desplegable y conservadora:

1. Crea la tabla `proveedores`.
2. Crea la relación muchos a muchos `proveedor_producto`.
3. Migra los usuarios con rol Proveedor hacia `proveedores`.
4. Cambia `compras.id_proveedor` para que apunte a `proveedores.id`.
5. Desactiva el antiguo rol Proveedor y sus cuentas de usuario.
6. Mantiene las compras y detalles existentes.
7. Relaciona inicialmente los proveedores migrados con los productos activos.
8. Obliga a seleccionar un proveedor en cada compra.
9. Filtra en el formulario de Compras los productos asociados al proveedor.
10. Valida nuevamente la relación proveedor-producto en el backend.

En esta fase todavía no se incorpora el CRUD independiente de Proveedores.
Ese será el siguiente cambio verificable.

## Archivos nuevos

- `app/Models/Proveedor.php`
- `app/Models/ProveedorProducto.php`
- `database/migrations/2026_07_15_000001_separar_proveedores_de_usuarios.php`
- `database/seeders/ProveedorSeeder.php`
- `database/seeders/ProveedorProductoSeeder.php`

## Archivos reemplazados

- `app/Models/Compra.php`
- `app/Models/Producto.php`
- `app/Http/Controllers/CompraController.php`
- `resources/js/Pages/Compra/Index.vue`
- `database/seeders/CompraSeeder.php`
- `database/seeders/DetalleCompraSeeder.php`
- `database/seeders/RoleSeeder.php`
- `database/seeders/UserSeeder.php`

## Antes de instalar

Desde la raíz del proyecto:

```powershell
git add .
git commit -m "Respaldo antes de separar proveedores"
```

También se recomienda realizar un respaldo de PostgreSQL antes de migrar.

## Instalación

Descomprima el ZIP en la raíz del proyecto y acepte reemplazar los archivos.

Luego ejecute:

```powershell
php artisan optimize:clear
php artisan migrate
php artisan db:seed --class=ProveedorSeeder
php artisan db:seed --class=ProveedorProductoSeeder
php artisan db:seed --class=RoleSeeder
php artisan db:seed --class=UserSeeder
npm run build
```

No ejecute `migrate:fresh` ni `db:wipe`, porque eliminarían los datos actuales.

## Validación en Tinker

```powershell
php artisan tinker
```

```php
Schema::hasTable('proveedores');
Schema::hasTable('proveedor_producto');

App\Models\Proveedor::withCount('productos')
    ->get(['id', 'razon_social', 'nit', 'state']);

App\Models\Compra::with('proveedor')
    ->get(['id', 'id_proveedor', 'total']);

App\Models\Role::whereRaw(
    'LOWER(nombre) = ?',
    ['proveedor']
)->first(['id', 'nombre', 'state']);

App\Models\Usuario::where(
    'email',
    'proveedor@carla.com'
)->first(['id', 'email', 'state']);
```

Resultados esperados:

- `proveedores` y `proveedor_producto`: `true`.
- El proveedor migrado debe tener productos asociados.
- Las compras deben cargar la relación `proveedor`.
- El antiguo rol Proveedor debe quedar con `state = i`.
- La antigua cuenta `proveedor@carla.com` debe quedar con `state = i`.

## Prueba funcional

1. Ingrese como Administrador o Almacenero.
2. Abra **Compras**.
3. Pulse **Agregar**.
4. Confirme que Proveedor es obligatorio.
5. Seleccione un proveedor.
6. Verifique que recién entonces aparezcan sus productos asociados.
7. Registre una compra.
8. Confirme que el stock aumente igual que antes.
9. Edite la compra y confirme que conserva proveedor y detalles.

## Reversión

La reversión preferida es restaurar el respaldo de PostgreSQL.

Para una reversión inmediata, antes de crear nuevos proveedores o compras:

```powershell
php artisan migrate:rollback --step=1
git restore .
php artisan optimize:clear
npm run build
```

El rollback técnico puede volver a enlazar compras con el usuario histórico cuando
coinciden el correo o NIT. Después de registrar nuevos proveedores, debe utilizarse
el respaldo de base de datos, porque el modelo anterior no puede representar
correctamente múltiples proveedores comerciales.
