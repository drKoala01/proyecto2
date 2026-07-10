# Contador automático por página

## Objetivo

Centraliza el conteo de visitas para todas las páginas GET del sistema y muestra
el número correspondiente en el pie de página.

## Archivos incluidos

- `app/Http/Middleware/ContarVisitaPagina.php`
- `app/Http/Middleware/HandleInertiaRequests.php`
- `app/Models/Contador.php`
- `bootstrap/app.php`
- `database/seeders/ContadorSeeder.php`
- `resources/js/Components/Footer.vue`
- `resources/js/Layouts/AppLayout.vue`
- `resources/js/Layouts/AuthLayout.vue`
- `resources/js/Pages/Landing.vue`
- `resources/js/Pages/Auth/Login.vue`

## Instalación

Copie el contenido del paquete sobre la raíz del proyecto y acepte reemplazar
los archivos.

Después ejecute:

```powershell
php artisan optimize:clear
php artisan db:seed --class=ContadorSeeder
```

No requiere migraciones.

Reinicie Vite:

```powershell
npm run dev
```

## Comportamiento

- Solo cuenta solicitudes `GET` que devuelven una página con HTTP 200.
- No cuenta acciones `POST`, `PUT`, `PATCH` o `DELETE`.
- No cuenta redirecciones del dashboard ni cambios de tema.
- No cuenta solicitudes de prefetch.
- Evita doble conteo aunque los controladores antiguos llamen a `contarModel()`.
- El seeder conserva las visitas existentes y no las reinicia.
- Las páginas nuevas con ruta nombrada se registran automáticamente.

## Prueba

1. Ingrese a Productos y anote el número del footer.
2. Actualice la página una vez.
3. El número debe aumentar exactamente en 1.
4. Cree o edite un producto: las solicitudes de escritura no deben incrementar el
   contador; el incremento ocurrirá únicamente al volver a mostrarse la página.
5. Entre a Compras y confirme que tiene un contador independiente.
6. Entre a Login y a la página principal para verificar el contador público.

Consulta de verificación:

```powershell
php artisan tinker
```

```php
DB::table('contadors')->orderBy('id')->get(['id', 'nombre', 'visitas', 'tipo']);
```
