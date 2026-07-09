<?php

namespace App\Services;

use App\Models\Inventario;
use App\Models\Producto;
use Illuminate\Validation\ValidationException;

class StockService
{
    /**
     * Registra un movimiento de inventario y recalcula el stock del producto.
     *
     * Nota importante:
     * - Los movimientos antiguos que quedaron con origen_tipo NULL no se contabilizan.
     * - Esto evita que registros históricos/semilla del módulo inventario se sumen al stock real.
     * - Todo movimiento nuevo manual se marca como MANUAL.
     * - Las compras se marcan como COMPRA y los pedidos como PEDIDO.
     */
    public function registrarMovimiento(
        int $idProducto,
        string $tipoMovimiento,
        int $cantidad,
        ?string $descripcion = null,
        ?string $fechaMovimiento = null,
        ?string $origenTipo = null,
        ?int $origenId = null
    ): Inventario {
        $tipoMovimiento = $this->normalizarTipo($tipoMovimiento);
        $origenTipo = $this->normalizarOrigen($origenTipo);

        if ($cantidad < 0) {
            throw ValidationException::withMessages([
                'cantidad' => 'La cantidad del movimiento no puede ser negativa.',
            ]);
        }

        $inventario = Inventario::create([
            'id_producto' => $idProducto,
            'tipo_movimiento' => $tipoMovimiento,
            'cantidad' => $cantidad,
            'fecha_movimiento' => $fechaMovimiento ?: now()->toDateString(),
            'stock_actual' => 0,
            'descripcion' => $descripcion,
            'origen_tipo' => $origenTipo,
            'origen_id' => $origenId,
            'state' => 'a',
        ]);

        $this->recalcularProducto($idProducto);

        return $inventario->fresh();
    }

    public function actualizarMovimiento(Inventario $inventario, array $data): void
    {
        $productoAnterior = (int) $inventario->id_producto;

        if (isset($data['tipo_movimiento'])) {
            $data['tipo_movimiento'] = $this->normalizarTipo($data['tipo_movimiento']);
        }

        // Si se edita un movimiento antiguo sin origen, desde ese momento se considera manual.
        if (empty($inventario->origen_tipo) && !isset($data['origen_tipo'])) {
            $data['origen_tipo'] = 'MANUAL';
        } elseif (isset($data['origen_tipo'])) {
            $data['origen_tipo'] = $this->normalizarOrigen($data['origen_tipo']);
        }

        unset($data['stock_actual']);

        $inventario->update($data);

        $this->recalcularProducto($productoAnterior);

        $inventarioActualizado = $inventario->fresh();
        if ($productoAnterior !== (int) $inventarioActualizado->id_producto) {
            $this->recalcularProducto((int) $inventarioActualizado->id_producto);
        }
    }

    public function desactivarMovimiento(Inventario $inventario): void
    {
        $idProducto = (int) $inventario->id_producto;
        $inventario->update(['state' => 'i']);
        $this->recalcularProducto($idProducto);
    }

    public function desactivarMovimientosOrigen(string $origenTipo, int $origenId): void
    {
        $origenTipo = $this->normalizarOrigen($origenTipo);

        $movimientos = Inventario::where('origen_tipo', $origenTipo)
            ->where('origen_id', $origenId)
            ->where('state', 'a')
            ->get();

        $productosAfectados = $movimientos->pluck('id_producto')->unique()->values();

        Inventario::where('origen_tipo', $origenTipo)
            ->where('origen_id', $origenId)
            ->where('state', 'a')
            ->update(['state' => 'i']);

        foreach ($productosAfectados as $idProducto) {
            $this->recalcularProducto((int) $idProducto);
        }
    }

    public function recalcularProducto(int $idProducto): int
    {
        $stock = 0;

        $movimientos = Inventario::where('id_producto', $idProducto)
            ->where('state', 'a')
            ->whereNotNull('origen_tipo')
            ->orderBy('fecha_movimiento')
            ->orderBy('id')
            ->get();

        foreach ($movimientos as $movimiento) {
            $tipo = $this->normalizarTipo($movimiento->tipo_movimiento);
            $cantidad = (int) $movimiento->cantidad;

            if (in_array($tipo, ['ENTRADA', 'DEVOLUCION'], true)) {
                $stock += $cantidad;
            } elseif ($tipo === 'SALIDA') {
                if ($stock < $cantidad) {
                    throw ValidationException::withMessages([
                        'stock' => "Stock insuficiente para el producto #{$idProducto}. Stock actual: {$stock}, salida solicitada: {$cantidad}.",
                    ]);
                }
                $stock -= $cantidad;
            } elseif ($tipo === 'AJUSTE') {
                $stock = $cantidad;
            }

            $movimiento->updateQuietly(['stock_actual' => $stock]);
        }

        Producto::where('id', $idProducto)->update(['stock_actual' => $stock]);

        return $stock;
    }

    private function normalizarTipo(string $tipoMovimiento): string
    {
        $tipo = strtoupper(trim($tipoMovimiento));

        $mapa = [
            'INGRESO' => 'ENTRADA',
            'ENTRADAS' => 'ENTRADA',
            'COMPRA' => 'ENTRADA',
            'EGRESO' => 'SALIDA',
            'SALIDAS' => 'SALIDA',
            'VENTA' => 'SALIDA',
            'PEDIDO' => 'SALIDA',
            'DEVOLUCIÓN' => 'DEVOLUCION',
            'DEVOLUCIONES' => 'DEVOLUCION',
            'AJUSTES' => 'AJUSTE',
        ];

        $tipo = $mapa[$tipo] ?? $tipo;

        if (!in_array($tipo, ['ENTRADA', 'SALIDA', 'AJUSTE', 'DEVOLUCION'], true)) {
            throw ValidationException::withMessages([
                'tipo_movimiento' => 'El tipo de movimiento debe ser ENTRADA, SALIDA, AJUSTE o DEVOLUCION.',
            ]);
        }

        return $tipo;
    }

    private function normalizarOrigen(?string $origenTipo): string
    {
        $origen = strtoupper(trim((string) $origenTipo));

        if ($origen === '') {
            return 'MANUAL';
        }

        return $origen;
    }
}
