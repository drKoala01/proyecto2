<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pagofacil_transacciones')) {
            Schema::create(
                'pagofacil_transacciones',
                function (Blueprint $table): void {
                    $table->id();

                    $table->foreignId('id_pedido')
                        ->constrained('pedidos')
                        ->restrictOnDelete();

                    $table->foreignId('id_cuota')
                        ->nullable()
                        ->constrained('cuotas')
                        ->restrictOnDelete();

                    $table->string('payment_number', 80)->unique();

                    $table->string('transaction_id', 150)
                        ->nullable()
                        ->unique();

                    $table->decimal('monto_objetivo', 12, 2);
                    $table->decimal('monto_solicitado', 12, 2);
                    $table->decimal('monto_reportado', 12, 2)
                        ->nullable();

                    $table->char('moneda', 3)->default('BOB');
                    $table->string('modo', 20)->default('real');
                    $table->string('estado', 50)->default('solicitado');

                    $table->timestamp('qr_generado_at')->nullable();
                    $table->timestamp('confirmado_at')->nullable();

                    $table->jsonb('callback_payload')->nullable();

                    $table->char('state', 1)->default('a');
                    $table->timestamps();

                    $table->index(['id_pedido', 'estado']);
                    $table->index(['id_cuota', 'estado']);
                }
            );
        }

        if (
            Schema::hasTable('pagos')
            && ! Schema::hasColumn(
                'pagos',
                'id_pagofacil_transaccion'
            )
        ) {
            Schema::table('pagos', function (Blueprint $table): void {
                $table->foreignId('id_pagofacil_transaccion')
                    ->nullable()
                    ->unique()
                    ->after('id_cuota')
                    ->constrained('pagofacil_transacciones')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (
            Schema::hasTable('pagos')
            && Schema::hasColumn(
                'pagos',
                'id_pagofacil_transaccion'
            )
        ) {
            Schema::table('pagos', function (Blueprint $table): void {
                $table->dropConstrainedForeignId(
                    'id_pagofacil_transaccion'
                );
            });
        }

        Schema::dropIfExists('pagofacil_transacciones');
    }
};
