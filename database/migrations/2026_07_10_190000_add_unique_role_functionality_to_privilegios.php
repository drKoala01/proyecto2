<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicados = DB::table('privilegios')
            ->select('id_rol', 'funcionalidad')
            ->groupBy('id_rol', 'funcionalidad')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicados as $duplicado) {
            $registros = DB::table('privilegios')
                ->where('id_rol', $duplicado->id_rol)
                ->where('funcionalidad', $duplicado->funcionalidad)
                ->orderBy('id')
                ->get();

            $conservar = $registros->last();

            DB::table('privilegios')
                ->where('id', $conservar->id)
                ->update([
                    'leer' => $registros->contains(
                        fn ($item) => (bool) $item->leer
                    ),
                    'agregar' => $registros->contains(
                        fn ($item) => (bool) $item->agregar
                    ),
                    'modificar' => $registros->contains(
                        fn ($item) => (bool) $item->modificar
                    ),
                    'borrar' => $registros->contains(
                        fn ($item) => (bool) $item->borrar
                    ),
                    'state' => $registros->contains(
                        fn ($item) => $item->state === 'a'
                    ) ? 'a' : 'i',
                    'updated_at' => now(),
                ]);

            DB::table('privilegios')
                ->where('id_rol', $duplicado->id_rol)
                ->where('funcionalidad', $duplicado->funcionalidad)
                ->where('id', '<>', $conservar->id)
                ->delete();
        }

        Schema::table('privilegios', function (Blueprint $table): void {
            $table->unique(
                ['id_rol', 'funcionalidad'],
                'privilegios_rol_funcionalidad_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('privilegios', function (Blueprint $table): void {
            $table->dropUnique('privilegios_rol_funcionalidad_unique');
        });
    }
};
