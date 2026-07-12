# Parche: Registro de clientes por Promotor — Opción B

## Objetivo

Permitir que el rol **Promotor** registre usuarios únicamente con rol **Cliente** y que solo pueda consultar, editar o desactivar los clientes creados por su propia cuenta.

El Administrador puede consultar y administrar todos los clientes.

## Instalación segura sobre la base actual

1. Cree un punto de recuperación en Git y una copia de seguridad de PostgreSQL.
2. Copie el contenido del parche sobre la raíz del proyecto conservando las carpetas.
3. Ejecute:

```powershell
php artisan optimize:clear
php artisan migrate
php artisan db:seed --class=RegistroClienteSeeder
npm run build
```

El seeder `RegistroClienteSeeder` es específico: crea el rol Promotor y la nueva funcionalidad sin modificar los permisos existentes de los demás módulos.

## Usuario Promotor de prueba opcional

Solo para el entorno académico/local:

```powershell
php artisan db:seed --class=PromotorDemoSeeder
```

```text
Correo: promotor@carla.com
Usuario: promotor
Contraseña: promotor123
```

No ejecute el seeder de demostración en un entorno publicado sin cambiar inmediatamente la contraseña.

## Archivos nuevos

- `app/Http/Controllers/ClienteController.php`
- `resources/js/Pages/Cliente/Index.vue`
- `database/migrations/2026_07_11_230000_add_created_by_to_users_table.php`
- `database/seeders/RegistroClienteSeeder.php`
- `database/seeders/PromotorDemoSeeder.php`
- `tests/Feature/RegistroClienteTest.php`

## Archivos modificados

- `app/Models/User.php`
- `app/Models/Privilegio.php`
- `app/Models/Contador.php`
- `routes/web.php`
- `resources/js/Layouts/AppLayout.vue`
- `database/seeders/RoleSeeder.php`
- `database/seeders/PrivilegioSeeder.php`

## Verificación funcional

1. Ingrese como Administrador y confirme que la matriz muestre `RegistroCliente`.
2. Ingrese como Promotor.
3. Abra **Operaciones > Clientes**.
4. Registre un cliente y confirme que no exista selector de rol.
5. Verifique en PostgreSQL:

```sql
SELECT
    u.id,
    u.nombre,
    u.email,
    r.nombre AS rol,
    u.created_by
FROM users u
JOIN roles r ON r.id = u.id_rol
WHERE LOWER(r.nombre) = 'cliente'
ORDER BY u.id DESC;
```

6. Cree un segundo Promotor y confirme que no pueda ver ni modificar clientes del primero.
7. Confirme que el cliente nuevo aparezca en el selector del módulo Pedidos.
8. Revise `bitacora_accesos` para los eventos:

- `cliente_creado`
- `cliente_modificado`
- `cliente_desactivado`
- `acceso_denegado_cliente`

## Pruebas automatizadas

```powershell
php artisan test --filter=RegistroClienteTest
```

## Reglas de seguridad implementadas

- El backend asigna obligatoriamente el rol Cliente.
- `id_rol` y `created_by` enviados desde el navegador se ignoran.
- El Promotor solo opera sobre clientes con `created_by = auth()->id()`.
- El Administrador queda exceptuado del filtro de propiedad.
- La eliminación es lógica mediante `state = 'i'`.
- Los pedidos históricos se conservan.
- Los accesos no autorizados quedan registrados en bitácora.
