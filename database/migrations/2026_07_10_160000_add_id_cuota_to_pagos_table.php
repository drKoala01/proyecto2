<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagos', function (Blueprint $table): void {
            $table->foreignId('id_cuota')
                ->nullable()
                ->after('id_pedido')
                ->constrained('cuotas')
                ->nullOnDelete();
        });

        DB::statement(
            "
            CREATE UNIQUE INDEX pagos_unique_active_cuota
            ON pagos (id_cuota)
            WHERE id_cuota IS NOT NULL AND state = 'a'
            "
        );
    }

    public function down(): void
    {
        DB::statement(
            'DROP INDEX IF EXISTS pagos_unique_active_cuota'
        );

        Schema::table('pagos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('id_cuota');
        });
    }
};
