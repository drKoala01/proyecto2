# Corrección del modal «Detalle del pedido»

## Problema

El proyecto utiliza Bootstrap 4.6, pero el modal tenía la clase `btn-close`,
que pertenece a Bootstrap 5. Por eso no aparecía el botón visual para cerrar.

## Corrección

- Botón `×` compatible con Bootstrap 4.
- Botón inferior `Cerrar`.
- Cierre al hacer clic fuera de la ventana.
- Cierre con la tecla `Escape`.
- Etiquetas accesibles para lectores de pantalla.
- La misma corrección se aplicó al formulario de agregar/editar pedido.

## Instalación

Copie el contenido del paquete sobre la raíz del proyecto y ejecute:

```powershell
php artisan optimize:clear
npm run dev
```

No requiere migraciones.
