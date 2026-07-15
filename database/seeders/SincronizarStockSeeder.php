<?php

namespace Database\Seeders;

use App\Models\Producto;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SincronizarStockSeeder extends Seeder
{
    public function run(): void
    {
        $stockService = app(StockService::class);

        DB::transaction(
            function () use ($stockService): void {
                Producto::query()
                    ->orderBy('id')
                    ->each(
                        function (
                            Producto $producto
                        ) use ($stockService): void {
                            $stockService->recalcularProducto(
                                (int) $producto->id
                            );
                        }
                    );
            }
        );
    }
}
