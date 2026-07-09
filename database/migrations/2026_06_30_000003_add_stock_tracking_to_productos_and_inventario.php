<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            if (!Schema::hasColumn('productos', 'stock_actual')) {
                $table->integer('stock_actual')->default(0)->after('stock_minimo');
            }
        });

        Schema::table('inventario', function (Blueprint $table) {
            if (!Schema::hasColumn('inventario', 'origen_tipo')) {
                $table->string('origen_tipo')->nullable()->after('descripcion');
            }

            if (!Schema::hasColumn('inventario', 'origen_id')) {
                $table->unsignedBigInteger('origen_id')->nullable()->after('origen_tipo');
            }
        });
    }

    public function down(): void
    {
        Schema::table('inventario', function (Blueprint $table) {
            if (Schema::hasColumn('inventario', 'origen_id')) {
                $table->dropColumn('origen_id');
            }

            if (Schema::hasColumn('inventario', 'origen_tipo')) {
                $table->dropColumn('origen_tipo');
            }
        });

        Schema::table('productos', function (Blueprint $table) {
            if (Schema::hasColumn('productos', 'stock_actual')) {
                $table->dropColumn('stock_actual');
            }
        });
    }
};
