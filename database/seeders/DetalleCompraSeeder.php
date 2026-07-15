<?php

namespace Database\Seeders;

use App\Models\Compra;
use App\Models\DetalleCompra;
use App\Models\Producto;
use Illuminate\Database\Seeder;

class DetalleCompraSeeder extends Seeder
{
    public function run(): void
    {
        $compra = Compra::query()
            ->where('state', 'a')
            ->orderBy('id')
            ->first();

        if ($compra === null) {
            $this->call(CompraSeeder::class);

            $compra = Compra::query()
                ->where('state', 'a')
                ->orderBy('id')
                ->firstOrFail();
        }

        Producto::query()
            ->where('state', 'a')
            ->each(function (Producto $producto) use ($compra): void {
                $cantidad = 50;
                $subtotal = round(
                    $cantidad
                    * (float) $producto->precio_compra,
                    2
                );

                DetalleCompra::query()->updateOrCreate(
                    [
                        'id_compra' => $compra->id,
                        'id_producto' => $producto->id,
                    ],
                    [
                        'cantidad' => $cantidad,
                        'precio_compra' =>
                            $producto->precio_compra,
                        'subtotal' => $subtotal,
                        'state' => 'a',
                    ]
                );
            });

        $compra->update([
            'total' => DetalleCompra::query()
                ->where('id_compra', $compra->id)
                ->where('state', 'a')
                ->sum('subtotal'),
        ]);
    }
}
