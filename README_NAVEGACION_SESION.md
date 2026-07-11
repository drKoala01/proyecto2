# Corrección de navegación entre sitio público y sesión interna

## Comportamiento anterior

Dentro del sistema, el enlace `Distribuidora` llevaba a la página pública.
La sesión no se cerraba, por eso al pulsar `Acceder` se regresaba
automáticamente al panel.

Ese comportamiento era técnicamente correcto, pero resultaba confuso.

## Corrección aplicada

### Dentro del sistema

- `Principal` sigue llevando al dashboard.
- `Distribuidora` pasa a llamarse `Sitio público`.
- El sitio público se abre en una pestaña nueva.
- La sesión interna queda abierta en la pestaña actual.

### En la página pública

- Si no existe sesión:
  - muestra `Ingresar al sistema`;
  - muestra `Acceder`;
  - dirige al login.
- Si ya existe sesión:
  - muestra `Volver al panel`;
  - muestra `Ir al panel`;
  - dirige directamente al dashboard.

## Instalación

Copie el paquete sobre la raíz del proyecto y reemplace los archivos.

```powershell
php artisan optimize:clear
npm run dev
```

Después actualice el navegador con:

```text
Ctrl + Shift + R
```

No requiere migraciones.
