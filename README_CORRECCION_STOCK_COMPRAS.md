# Corrección del stock después de registrar compras

## Causa identificada

Al crear un producto, el sistema registra un movimiento:

```text
AJUSTE 0
origen_tipo = PRODUCTO
```

Ese movimiento usa la fecha de creación del producto.

El formulario de Compras permite registrar una compra con una fecha anterior.
El cálculo anterior ordenaba todos los movimientos únicamente por fecha e ID.

Ejemplo del error:

```text
10/07/2026  COMPRA   ENTRADA 20
14/07/2026  PRODUCTO AJUSTE   0
```

El sistema sumaba 20 y después aplicaba el ajuste 0, dejando el producto
con stock 0 aunque la compra estuviera registrada correctamente.

## Corrección aplicada

El AJUSTE inicial de origen PRODUCTO se procesa siempre como la línea base.
Después se procesan las compras, pedidos, devoluciones y ajustes manuales
según su fecha e identificador.

También se incorporaron bloqueos de fila para evitar inconsistencias cuando
dos operaciones modifican simultáneamente el mismo producto.

## Archivos

- `app/Services/StockService.php`
- `database/seeders/SincronizarStockSeeder.php`

## Instalación

Desde la raíz del proyecto:

```powershell
git add .
git commit -m "Respaldo antes de corregir recalculo de stock"
```

Descomprima el ZIP y reemplace los archivos.

Después ejecute:

```powershell
php artisan optimize:clear
php artisan db:seed --class=SincronizarStockSeeder
npm run build
```

La ejecución del seeder no crea compras ni productos. Solo vuelve a calcular
el stock de todos los productos a partir de los movimientos activos.

## Verificación

```powershell
php artisan tinker
```

Revise los productos:

```php
App\Models\Producto::query()
    ->orderBy('id')
    ->get(['id', 'nombre', 'stock_actual']);
```

Revise los movimientos de un producto:

```php
App\Models\Inventario::query()
    ->where('id_producto', 3)
    ->where('state', 'a')
    ->orderBy('fecha_movimiento')
    ->orderBy('id')
    ->get([
        'id',
        'tipo_movimiento',
        'cantidad',
        'fecha_movimiento',
        'stock_actual',
        'origen_tipo',
        'origen_id',
    ]);
```

Luego registre una nueva compra y confirme que:

1. Se crea una ENTRADA con origen COMPRA.
2. El último stock_actual del inventario aumenta.
3. productos.stock_actual muestra el mismo valor.
4. La pantalla Productos refleja el nuevo stock al recargar.

## Reversión

```powershell
git restore app/Services/StockService.php
git restore database/seeders/SincronizarStockSeeder.php
php artisan optimize:clear
npm run build
```
