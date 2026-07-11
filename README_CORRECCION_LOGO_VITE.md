# Corrección del bucle de recarga causado por el logo

## Causa

Vue estaba transformando el atributo estático:

```html
<img src="/logo.png">
```

en una importación de Vite:

```js
import _imports_0 from '/logo.png'
```

Como `logo.png` está en `public/`, Vite no debe importarlo como módulo.

## Solución

Se usa una URL dinámica:

```js
const logoUrl = '/logo.png';
```

```html
<img :src="logoUrl">
```

Así el navegador solicita `/logo.png` directamente y Vite no intenta resolverlo.

## Instalación

Copie el paquete sobre la raíz del proyecto y reemplace los archivos.

Detenga todos los procesos Node/Vite y Laravel.

```powershell
Get-Process node -ErrorAction SilentlyContinue | Stop-Process -Force
php artisan optimize:clear
Remove-Item -Recurse -Force node_modules\.vite -ErrorAction SilentlyContinue
Remove-Item -Recurse -Force public\build -ErrorAction SilentlyContinue
Remove-Item public\hot -ErrorAction SilentlyContinue
npm run dev
```

En otra terminal:

```powershell
php artisan serve
```

Después actualice una sola vez con `Ctrl + Shift + R`.
