<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $planesDuplicados = DB::table('plan_pago')
            ->select('id_pedido')
            ->where('state', 'a')
            ->groupBy('id_pedido')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($planesDuplicados) {
            throw new RuntimeException(
                'Existen pedidos con más de un plan activo. Corrija los duplicados antes de ejecutar la migración.'
            );
        }

        $cuotasDuplicadas = DB::table('cuotas')
            ->select('id_plan_pago', 'numero_cuota')
            ->where('state', 'a')
            ->groupBy('id_plan_pago', 'numero_cuota')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($cuotasDuplicadas) {
            throw new RuntimeException(
                'Existen números de cuota activos repetidos dentro de un plan. Corrija los duplicados antes de ejecutar la migración.'
            );
        }

        DB::statement(
            "CREATE UNIQUE INDEX IF NOT EXISTS plan_pago_unique_active_pedido
             ON plan_pago (id_pedido)
             WHERE state = 'a'"
        );

        DB::statement(
            "CREATE UNIQUE INDEX IF NOT EXISTS cuotas_unique_active_numero
             ON cuotas (id_plan_pago, numero_cuota)
             WHERE state = 'a'"
        );
    }

    public function down(): void
    {
        DB::statement(
            'DROP INDEX IF EXISTS cuotas_unique_active_numero'
        );

        DB::statement(
            'DROP INDEX IF EXISTS plan_pago_unique_active_pedido'
        );
    }
};
