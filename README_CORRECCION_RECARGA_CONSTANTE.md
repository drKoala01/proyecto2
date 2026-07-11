# Corrección de recarga constante

## Diagnóstico

El servidor registraba cada segundo nuevas solicitudes a:

```text
/
logo.png
//logo.png
```

Esto indica una recarga completa del navegador, no una operación normal del
formulario de roles.

Se corrigieron tres fuentes de inestabilidad:

1. Vite tenía una base personalizada de otro proyecto.
2. Blade cargaba `app.js` y además el componente Vue actual como entradas
   separadas.
3. El logo se construía con `assetUrl`, produciendo ocasionalmente
   `//logo.png`.

## Cambios

- Una sola entrada Vite: `resources/js/app.js`.
- `app.js` importa `resources/css/app.css`.
- Eliminada la propiedad `base` personalizada.
- Desactivado el refresco completo de Laravel (`refresh: false`).
- Se conserva HMR para componentes Vue.
- El logo usa siempre `/logo.png`.

## Instalación

Copie el paquete sobre la raíz del proyecto y acepte reemplazar los archivos.

Detenga Vite y Laravel con `Ctrl + C`. Después ejecute:

```powershell
php artisan optimize:clear

Remove-Item -Recurse -Force node_modules\.vite -ErrorAction SilentlyContinue
Remove-Item -Recurse -Force public\build -ErrorAction SilentlyContinue
Remove-Item public\hot -ErrorAction SilentlyContinue

npm run dev
```

Mantenga esa terminal abierta.

En otra terminal:

```powershell
php artisan serve
```

Después abra el navegador y presione:

```text
Ctrl + Shift + R
```

## Comprobación

La terminal de `php artisan serve` solo debe mostrar solicitudes cuando:

- cambia de página;
- guarda un formulario;
- actualiza manualmente el navegador;
- se solicita un recurso.

No debe aparecer una nueva solicitud a `/` cada segundo.

## Nota

Con `refresh: false`, los cambios en archivos Vue y CSS siguen actualizándose
mediante HMR. Los cambios en Blade o rutas pueden requerir actualizar el
navegador manualmente.
