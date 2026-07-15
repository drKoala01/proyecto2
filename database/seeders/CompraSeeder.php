<?php

namespace Database\Seeders;

use App\Models\Compra;
use App\Models\Proveedor;
use Illuminate\Database\Seeder;

class CompraSeeder extends Seeder
{
    public function run(): void
    {
        $proveedor = Proveedor::query()
            ->where('state', 'a')
            ->orderBy('id')
            ->first();

        if ($proveedor === null) {
            $this->call(ProveedorSeeder::class);

            $proveedor = Proveedor::query()
                ->where('state', 'a')
                ->orderBy('id')
                ->firstOrFail();
        }

        Compra::query()->updateOrCreate(
            ['observacion' => 'Compra inicial de productos'],
            [
                'fecha_compra' =>
                    now()->subDays(5)->toDateString(),
                'id_proveedor' => $proveedor->id,
                'total' => 0,
                'estado_compra' => 'registrada',
                'observacion' =>
                    'Compra inicial de productos',
                'state' => 'a',
            ]
        );
    }
}
