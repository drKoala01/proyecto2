<?php

namespace App\Services;

use App\Models\Inventario;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class StockService
{
    /**
     * Registra un movimiento y recalcula el stock del producto.
     *
     * Los movimientos antiguos con origen_tipo NULL no se contabilizan.
     * Los movimientos nuevos deben indicar MANUAL, COMPRA, PEDIDO
     * o PRODUCTO como origen.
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
        $tipoMovimiento = $this->normalizarTipo(
            $tipoMovimiento
        );
        $origenTipo = $this->normalizarOrigen(
            $origenTipo
        );

        if ($cantidad < 0) {
            throw ValidationException::withMessages([
                'cantidad' =>
                    'La cantidad del movimiento no puede ser negativa.',
            ]);
        }

        $inventario = Inventario::query()->create([
            'id_producto' => $idProducto,
            'tipo_movimiento' => $tipoMovimiento,
            'cantidad' => $cantidad,
            'fecha_movimiento' =>
                $fechaMovimiento ?: now()->toDateString(),
            'stock_actual' => 0,
            'descripcion' => $descripcion,
            'origen_tipo' => $origenTipo,
            'origen_id' => $origenId,
            'state' => 'a',
        ]);

        $this->recalcularProducto($idProducto);

        return $inventario->fresh();
    }

    public function actualizarMovimiento(
        Inventario $inventario,
        array $data
    ): void {
        $productoAnterior = (int) $inventario->id_producto;

        if (isset($data['tipo_movimiento'])) {
            $data['tipo_movimiento'] = $this->normalizarTipo(
                $data['tipo_movimiento']
            );
        }

        if (
            empty($inventario->origen_tipo)
            && ! isset($data['origen_tipo'])
        ) {
            $data['origen_tipo'] = 'MANUAL';
        } elseif (isset($data['origen_tipo'])) {
            $data['origen_tipo'] = $this->normalizarOrigen(
                $data['origen_tipo']
            );
        }

        unset($data['stock_actual']);

        $inventario->update($data);

        $this->recalcularProducto($productoAnterior);

        $inventarioActualizado = $inventario->fresh();

        if (
            $productoAnterior
            !== (int) $inventarioActualizado->id_producto
        ) {
            $this->recalcularProducto(
                (int) $inventarioActualizado->id_producto
            );
        }
    }

    public function desactivarMovimiento(
        Inventario $inventario
    ): void {
        $idProducto = (int) $inventario->id_producto;

        $inventario->update(['state' => 'i']);

        $this->recalcularProducto($idProducto);
    }

    public function desactivarMovimientosOrigen(
        string $origenTipo,
        int $origenId
    ): void {
        $origenTipo = $this->normalizarOrigen(
            $origenTipo
        );

        $movimientos = Inventario::query()
            ->where('origen_tipo', $origenTipo)
            ->where('origen_id', $origenId)
            ->where('state', 'a')
            ->get();

        $productosAfectados = $movimientos
            ->pluck('id_producto')
            ->unique()
            ->values();

        Inventario::query()
            ->where('origen_tipo', $origenTipo)
            ->where('origen_id', $origenId)
            ->where('state', 'a')
            ->update([
                'state' => 'i',
                'updated_at' => now(),
            ]);

        foreach ($productosAfectados as $idProducto) {
            $this->recalcularProducto(
                (int) $idProducto
            );
        }
    }

    /**
     * Recalcula el stock desde todos los movimientos activos.
     *
     * Regla de orden:
     * 1. El AJUSTE inicial originado al crear el PRODUCTO se procesa
     *    siempre como línea base.
     * 2. Después se procesan los movimientos comerciales por fecha e ID.
     *
     * Esto evita que una compra con fecha anterior a la fecha en que se
     * registró el producto quede anulada por el AJUSTE inicial de stock 0.
     */
    public function recalcularProducto(int $idProducto): int
    {
        $producto = Producto::query()
            ->whereKey($idProducto)
            ->lockForUpdate()
            ->firstOrFail();

        $stock = 0;

        $movimientos = $this->movimientosActivos(
            $idProducto
        )
            ->lockForUpdate()
            ->get();

        foreach ($movimientos as $movimiento) {
            $tipo = $this->normalizarTipo(
                $movimiento->tipo_movimiento
            );
            $cantidad = (int) $movimiento->cantidad;

            if (
                in_array(
                    $tipo,
                    ['ENTRADA', 'DEVOLUCION'],
                    true
                )
            ) {
                $stock += $cantidad;
            } elseif ($tipo === 'SALIDA') {
                if ($stock < $cantidad) {
                    throw ValidationException::withMessages([
                        'stock' =>
                            "Stock insuficiente para el producto "
                            . "#{$idProducto}. Stock actual: {$stock}, "
                            . "salida solicitada: {$cantidad}.",
                    ]);
                }

                $stock -= $cantidad;
            } elseif ($tipo === 'AJUSTE') {
                $stock = $cantidad;
            }

            $movimiento->forceFill([
                'stock_actual' => $stock,
            ])->saveQuietly();
        }

        $producto->forceFill([
            'stock_actual' => $stock,
        ])->saveQuietly();

        return $stock;
    }

    private function movimientosActivos(
        int $idProducto
    ): Builder {
        return Inventario::query()
            ->where('id_producto', $idProducto)
            ->where('state', 'a')
            ->whereNotNull('origen_tipo')
            ->orderByRaw(
                "CASE "
                . "WHEN UPPER(origen_tipo) = 'PRODUCTO' "
                . "AND UPPER(tipo_movimiento) = 'AJUSTE' "
                . "THEN 0 ELSE 1 END"
            )
            ->orderBy('fecha_movimiento')
            ->orderBy('id');
    }

    private function normalizarTipo(
        string $tipoMovimiento
    ): string {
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

        if (
            ! in_array(
                $tipo,
                [
                    'ENTRADA',
                    'SALIDA',
                    'AJUSTE',
                    'DEVOLUCION',
                ],
                true
            )
        ) {
            throw ValidationException::withMessages([
                'tipo_movimiento' =>
                    'El tipo de movimiento debe ser '
                    . 'ENTRADA, SALIDA, AJUSTE o DEVOLUCION.',
            ]);
        }

        return $tipo;
    }

    private function normalizarOrigen(
        ?string $origenTipo
    ): string {
        $origen = strtoupper(
            trim((string) $origenTipo)
        );

        return $origen === ''
            ? 'MANUAL'
            : $origen;
    }
}
