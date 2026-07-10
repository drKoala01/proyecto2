<?php

namespace Database\Seeders;

use App\Models\Inventario;
use App\Models\Producto;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SincronizarStockSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            Producto::query()
                ->orderBy('id')
                ->each(function (Producto $producto): void {
                    $stock = 0;

                    $movimientos = Inventario::query()
                        ->where('id_producto', $producto->id)
                        ->whereRaw('LOWER(state) = ?', ['a'])
                        ->orderBy('fecha_movimiento')
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    foreach ($movimientos as $movimiento) {
                        $cantidad = (int) $movimiento->cantidad;
                        $tipo = strtoupper(
                            trim((string) $movimiento->tipo_movimiento)
                        );

                        switch ($tipo) {
                            case 'ENTRADA':
                            case 'DEVOLUCION':
                            case 'DEVOLUCIÓN':
                                $stock += $cantidad;
                                break;

                            case 'SALIDA':
                                $stock -= $cantidad;
                                break;

                            case 'AJUSTE':
                                $stock = $cantidad;
                                break;

                            default:
                                throw new RuntimeException(
                                    "Tipo de movimiento inválido: {$tipo} "
                                    . "en inventario #{$movimiento->id}."
                                );
                        }

                        if ($stock < 0) {
                            throw new RuntimeException(
                                "Stock negativo para el producto "
                                . "#{$producto->id} después del movimiento "
                                . "#{$movimiento->id}."
                            );
                        }

                        $movimiento->forceFill([
                            'stock_actual' => $stock,
                        ])->saveQuietly();
                    }

                    $producto->forceFill([
                        'stock_actual' => $stock,
                    ])->saveQuietly();
                });
        });
    }
}