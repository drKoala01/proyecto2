<?php

namespace Database\Seeders;

use App\Models\Inventario;
use App\Models\Producto;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InventarioSeeder extends Seeder
{
    private const STOCK_INICIAL = 50;

    private const CODIGOS_PRODUCTOS_DEMO = [
        'PROD-ARROZ-001',
        'PROD-ACEITE-002',
        'PROD-DETER-003',
        'PROD-GALLETA-004',
    ];

    public function run(): void
    {
        $stockService = app(StockService::class);

        DB::transaction(function () use ($stockService): void {
            Producto::query()
                ->whereIn('codigo_qr', self::CODIGOS_PRODUCTOS_DEMO)
                ->where('state', 'a')
                ->orderBy('id')
                ->each(function (
                    Producto $producto
                ) use ($stockService): void {
                    $movimiento = Inventario::query()->firstOrNew([
                        'id_producto' => (int) $producto->id,
                        'descripcion' => 'Stock inicial',
                    ]);

                    $movimiento->forceFill([
                        'tipo_movimiento' => 'AJUSTE',
                        'cantidad' => self::STOCK_INICIAL,
                        'fecha_movimiento' =>
                            $movimiento->fecha_movimiento
                            ?: now()->subDays(5)->toDateString(),
                        'stock_actual' => self::STOCK_INICIAL,
                        'origen_tipo' => 'PRODUCTO',
                        'origen_id' => (int) $producto->id,
                        'state' => 'a',
                    ])->save();

                    $stockService->recalcularProducto(
                        (int) $producto->id
                    );
                });
        }, 3);
    }
}