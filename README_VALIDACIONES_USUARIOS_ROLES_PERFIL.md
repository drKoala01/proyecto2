# Validaciones de Usuarios, Roles y Perfil

## Estructura utilizada

El proyecto usa una sola página de perfil:

- `resources/js/Pages/Profile.vue`

No se requieren las carpetas ni los componentes parciales de Laravel Breeze.

## Archivos incluidos

- `app/Http/Controllers/UsuarioController.php`
- `app/Http/Controllers/RoleController.php`
- `app/Http/Controllers/ProfileController.php`
- `resources/js/Pages/Usuario/Index.vue`
- `resources/js/Pages/Rol/Index.vue`
- `resources/js/Pages/Profile.vue`

## Instalación

Copie el contenido del paquete sobre la raíz del proyecto y acepte reemplazar
los archivos existentes.

Después ejecute:

```powershell
php artisan optimize:clear
npm run dev
```

No requiere migraciones.

## Consideraciones

La nueva página `Usuario/Index.vue` incluye internamente los formularios de
creación y edición. Ya no importa ni utiliza:

- `resources/js/Pages/Usuario/Create.vue`
- `resources/js/Pages/Usuario/Edit.vue`

Estos archivos antiguos pueden permanecer en el proyecto, pero dejarán de ser
utilizados.

## Pruebas recomendadas

### Usuarios

1. Guardar sin nombre, correo, rol o contraseña.
2. Usar correo, CI o nombre de usuario repetido.
3. Ingresar una contraseña de menos de 8 caracteres.
4. Confirmar una contraseña diferente.
5. Seleccionar mediante una solicitud manipulada un rol inactivo.
6. Intentar cambiar el rol de la cuenta autenticada.
7. Intentar desactivar la cuenta autenticada desde Usuarios.
8. Presionar Guardar varias veces rápidamente.

### Roles

1. Crear un rol sin nombre.
2. Crear dos roles con el mismo nombre cambiando mayúsculas y minúsculas.
3. Enviar una funcionalidad inexistente en la matriz.
4. Retirar al rol propio el permiso `Rol.modificar`.
5. Eliminar un rol con usuarios activos.
6. Eliminar el rol de la cuenta autenticada.
7. Presionar Guardar varias veces rápidamente.

### Perfil

1. Guardar un correo ya registrado por otra cuenta.
2. Guardar un CI ya registrado.
3. Cambiar contraseña sin ingresar la contraseña actual.
4. Ingresar una contraseña actual incorrecta.
5. Usar una contraseña nueva menor a 8 caracteres.
6. Confirmar con una contraseña diferente.
7. Desactivar la cuenta con contraseña incorrecta.

Todos los errores deben mostrarse en español y los formularios deben conservar
los datos ingresados cuando Laravel rechace la solicitud.
