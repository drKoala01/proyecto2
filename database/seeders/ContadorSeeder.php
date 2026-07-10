<?php

namespace Database\Seeders;

use App\Models\Contador;
use Illuminate\Database\Seeder;

class ContadorSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Contador::registrosIniciales() as $id => $nombre) {
            $contador = Contador::query()->firstOrCreate(
                ['id' => $id],
                [
                    'nombre' => $nombre,
                    'visitas' => 0,
                    'tipo' => $id,
                ]
            );

            /*
             * No reinicia las visitas cuando el seeder vuelve a ejecutarse.
             */
            $contador->forceFill([
                'nombre' => $nombre,
                'tipo' => $id,
            ])->save();
        }
    }
}
