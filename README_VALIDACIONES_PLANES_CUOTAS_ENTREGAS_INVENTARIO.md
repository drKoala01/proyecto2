# Validaciones de planes, cuotas, entregas e inventario

## Archivos incluidos

- `app/Http/Controllers/PlanPagoController.php`
- `app/Http/Controllers/CuotaController.php`
- `app/Http/Controllers/EntregaController.php`
- `app/Http/Controllers/InventarioController.php`
- `resources/js/Components/CrudIndex.vue`
- `resources/js/Pages/Pedido/PlanPago.vue`
- `resources/js/Pages/Planes/Index.vue`
- `resources/js/Pages/Cuota/Index.vue`
- `resources/js/Pages/Entrega/Index.vue`
- `resources/js/Pages/Inventario/Index.vue`
- `database/migrations/2026_07_10_220000_add_unique_active_plan_and_quota_indexes.php`

## Instalación

Copie el contenido del paquete sobre la raíz del proyecto y acepte reemplazar
los archivos existentes.

Después ejecute:

```powershell
php artisan optimize:clear
php artisan migrate
npm run dev
```

La migración agrega dos protecciones de PostgreSQL:

- un solo plan activo por pedido;
- un solo número de cuota activo dentro de cada plan.

Si existen duplicados históricos, la migración se detendrá sin borrar datos y
mostrará qué tipo de inconsistencia debe corregirse.

## Pruebas recomendadas

### Planes de pago

1. Crear un plan para un pedido cancelado, pagado o con pagos previos.
2. Crear dos planes activos para el mismo pedido.
3. Usar 0 cuotas, una cantidad decimal o más de 60 cuotas.
4. Alterar el total de la deuda desde el navegador.
5. Usar cuotas cuya suma no coincida con el pedido.
6. Usar vencimientos repetidos o desordenados.
7. Editar o eliminar un plan con pagos o QR asociados.
8. Presionar Guardar varias veces rápidamente.

### Cuotas

1. Repetir el número de cuota dentro del mismo plan.
2. Ingresar monto 0, negativo o con más de 2 decimales.
3. Usar un vencimiento anterior al inicio del plan.
4. Mover una cuota a otro plan mediante una solicitud manipulada.
5. Editar o eliminar una cuota pagada o con QR.
6. Eliminar la única cuota activa de un plan.

### Entregas

1. Crear dos entregas activas para el mismo pedido.
2. Seleccionar un usuario que no tenga rol Repartidor.
3. Marcar En ruta sin repartidor, fecha de salida o dirección.
4. Marcar Entregado sin fecha de entrega.
5. Usar fecha de salida anterior al pedido.
6. Usar fecha de entrega anterior a la salida o posterior a hoy.
7. Registrar una entrega para un pedido cancelado o anulado.
8. Eliminar una entrega completada.

### Inventario

1. Registrar ENTRADA, SALIDA o DEVOLUCION con cantidad 0.
2. Registrar AJUSTE con cantidad negativa.
3. Usar una fecha futura.
4. Intentar una SALIDA superior al stock.
5. Editar o eliminar movimientos automáticos de COMPRA, PEDIDO o PRODUCTO.
6. Editar y eliminar únicamente movimientos de origen MANUAL.

Todos los errores deben mostrarse en español y los formularios deben conservar
los datos ingresados cuando Laravel rechaza la operación.
