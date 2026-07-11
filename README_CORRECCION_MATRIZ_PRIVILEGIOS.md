# Corrección de la matriz de privilegios

## Problema

La ventana de la matriz podía abrirse con todas las casillas vacías cuando
el controlador no enviaba los privilegios del rol o cuando el frontend recibía
los valores en un formato distinto de booleano.

## Solución

- `RoleController` envía una matriz normalizada por cada rol.
- La matriz incluye todas las funcionalidades.
- Los valores se convierten explícitamente a `true` o `false`.
- Vue usa primero `matriz_permisos` y conserva compatibilidad con
  `role.privilegios`.
- Los checkboxes tienen mejor visibilidad.
- Al abrir un rol se muestran los permisos realmente guardados.

## Instalación

Copie el paquete sobre la raíz del proyecto y acepte reemplazar los archivos.

```powershell
php artisan optimize:clear
npm run dev
```

No requiere migraciones.

## Verificación en Tinker

```powershell
php artisan tinker
```

```php
App\Models\Privilegio::where('id_rol', 2)
    ->where('state', 'a')
    ->get(['funcionalidad', 'leer', 'agregar', 'modificar', 'borrar']);
```

Si todos los valores de la base de datos son `false`, las casillas
correctamente aparecerán vacías. En ese caso marque los permisos necesarios
y pulse `Guardar matriz`.
