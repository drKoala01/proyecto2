# Cuotas de planes de pago: solo QR

Este ajuste aplica únicamente a las cuotas de planes de pago.

- Las cuotas solo pueden pagarse mediante QR PagoFácil.
- El frontend ya no muestra efectivo, transferencia ni tarjeta para cuotas.
- El backend rechaza cualquier intento de pago manual de una cuota.
- Los pedidos sin plan conservan efectivo, transferencia, tarjeta y QR.

## Archivos

- `app/Http/Controllers/PlanPagoController.php`
- `resources/js/Pages/Pedido/RegistrarPago.vue`

## Instalación

Copie el contenido del paquete sobre la raíz del proyecto.

```powershell
php artisan optimize:clear
npm run dev
```

No requiere migraciones.

## Pruebas

1. Abra un pedido con plan de pago.
2. Pulse `Registrar pago`.
3. Seleccione una cuota pendiente.
4. Verifique que el método mostrado sea `QR PagoFácil`.
5. Pulse `Generar QR de cuota`.
6. Confirme que se abre la pantalla QR.
7. Verifique que un pedido sin plan todavía acepte pagos manuales.
