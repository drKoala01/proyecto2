# Validaciones de Pedidos y Pagos

## Archivos incluidos

- `app/Http/Controllers/PedidoController.php`
- `app/Http/Controllers/PagoController.php`
- `resources/js/Pages/Pedido/Index.vue`
- `resources/js/Pages/Pedido/RegistrarPago.vue`

## Instalación

Copie el contenido del paquete sobre la raíz del proyecto y acepte reemplazar
los archivos existentes.

Después ejecute:

```powershell
php artisan optimize:clear
npm run dev
```

No requiere migraciones.

## Pruebas recomendadas

### Pedidos

1. Guardar sin productos.
2. Usar una fecha futura.
3. Ingresar cantidad cero, negativa o decimal.
4. Ingresar precio negativo o con más de dos decimales.
5. Solicitar una cantidad superior al stock.
6. Intentar repetir un producto.
7. Seleccionar mediante una solicitud manipulada un usuario que no sea Cliente.
8. Editar o eliminar un pedido con pago, plan, entrega o transacción QR.
9. Presionar Guardar varias veces rápidamente.

### Pagos

1. Registrar monto cero o negativo.
2. Registrar monto con más de dos decimales.
3. Registrar un monto superior al saldo.
4. Usar una fecha futura.
5. Usar una fecha anterior al pedido.
6. Pagar un pedido cancelado o anulado.
7. Intentar registrar un QR mediante POST directo.
8. Registrar un pago directo en un pedido con plan activo.
9. Editar un pago de cuota o un pago QR.
10. Presionar Registrar pago varias veces rápidamente.

Todos los errores deben mostrarse en español y el formulario debe conservar los
datos ingresados.
