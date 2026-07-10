<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * PostgreSQL permite índices únicos parciales.
         *
         * Esto garantiza que cada pedido tenga solamente una entrega
         * activa, pero permite conservar múltiples entregas históricas
         * o desactivadas con state = 'i'.
         */
        DB::statement(
            "
            CREATE UNIQUE INDEX entregas_unique_active_pedido
            ON entregas (id_pedido)
            WHERE state = 'a'
            "
        );
    }

    public function down(): void
    {
        DB::statement(
            'DROP INDEX IF EXISTS entregas_unique_active_pedido'
        );
    }
};