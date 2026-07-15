# Fase 2 — CRUD completo de Proveedores

## Funcionalidad incorporada

Esta fase agrega el módulo independiente **Proveedores**:

- listado de proveedores activos;
- búsqueda por razón social, NIT, contacto, correo y producto;
- registro y modificación de datos comerciales;
- desactivación lógica;
- asignación de uno o varios productos;
- código del producto utilizado por el proveedor;
- precio de referencia;
- plazo estimado de entrega;
- permisos backend mediante `permiso:Proveedor,*`;
- visibilidad dinámica en el menú;
- contador automático de visitas;
- permisos completos para Administrador y Almacenero;
- conservación de las compras históricas al desactivar un proveedor.

## Archivos nuevos

- `app/Http/Controllers/ProveedorController.php`
- `resources/js/Pages/Proveedor/Index.vue`

## Archivos reemplazados

- `app/Models/Privilegio.php`
- `app/Models/Contador.php`
- `routes/web.php`
- `resources/js/Layouts/AppLayout.vue`
- `database/seeders/PrivilegioSeeder.php`
- `database/seeders/DatabaseSeeder.php`
- `database/seeders/ContadorSeeder.php`

También se incluyen nuevamente:

- `app/Models/Proveedor.php`
- `app/Models/ProveedorProducto.php`

## Instalación

Desde la raíz del proyecto, cree primero un punto de restauración:

```powershell
git add .
git commit -m "Respaldo antes del CRUD de proveedores"
```

Descomprima el ZIP en la raíz y acepte reemplazar archivos.

Ejecute:

```powershell
php artisan optimize:clear
php artisan db:seed --class=PrivilegioSeeder
php artisan db:seed --class=ContadorSeeder
npm run build
```

Esta fase no incluye una migración nueva. No ejecute `migrate:fresh`.

## Validación de permisos

En Tinker:

```powershell
php artisan tinker
```

```php
App\Models\Privilegio::query()
    ->with('rol:id,nombre')
    ->where('funcionalidad', 'Proveedor')
    ->where('state', 'a')
    ->get([
        'id_rol',
        'funcionalidad',
        'leer',
        'agregar',
        'modificar',
        'borrar',
    ]);

App\Models\Contador::query()
    ->find(24, ['id', 'nombre', 'visitas', 'tipo']);
```

Administrador y Almacenero deben tener permisos sobre `Proveedor`.
El contador 24 debe llamarse `Proveedores`.

## Prueba funcional

1. Ingrese como Administrador.
2. Abra **Abastecimiento → Proveedores**.
3. Registre un proveedor con uno o varios productos.
4. Verifique que aparezca en el listado.
5. Modifique el proveedor y cambie sus productos.
6. Abra **Compras**.
7. Confirme que el proveedor aparezca y que solo muestre sus productos asociados.
8. Desactive un proveedor sin compras nuevas pendientes.
9. Confirme que desaparezca del listado y de Compras.
10. Compruebe que las compras históricas continúan mostrando su proveedor.

## Reversión

```powershell
git restore .
php artisan optimize:clear
npm run build
```

Si ya ejecutó `PrivilegioSeeder`, el código restaurado simplemente ignorará
la funcionalidad adicional. Los registros de privilegios y contador pueden
permanecer sin afectar el sistema anterior.
