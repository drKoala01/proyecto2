<?php

namespace Database\Seeders;

use App\Models\Producto;
use App\Models\Proveedor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProveedorProductoSeeder extends Seeder
{
    public function run(): void
    {
        $proveedor = Proveedor::query()
            ->where('state', 'a')
            ->where('nit', 'NIT-002')
            ->first();

        if ($proveedor === null) {
            $this->call(ProveedorSeeder::class);

            $proveedor = Proveedor::query()
                ->where('state', 'a')
                ->where('nit', 'NIT-002')
                ->firstOrFail();
        }

        Producto::query()
            ->where('state', 'a')
            ->orderBy('id')
            ->each(function (Producto $producto) use ($proveedor): void {
                DB::table('proveedor_producto')->updateOrInsert(
                    [
                        'id_proveedor' => $proveedor->id,
                        'id_producto' => $producto->id,
                    ],
                    [
                        'precio_referencia' =>
                            $producto->precio_compra,
                        'state' => 'a',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            });
    }
}
