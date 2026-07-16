<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table): void {
            $table->id();
            $table->string('clave', 80)->unique();
            $table->foreignId('parent_id')
                ->nullable()
                ->constrained('menu_items')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->string('nombre', 100);
            $table->string('funcionalidad', 100)->nullable();
            $table->string('route_name', 150)->nullable();
            $table->string('active_path', 150)->nullable();
            $table->string('icono', 150)->default('far fa-circle');
            $table->unsignedSmallInteger('orden')->default(0);
            $table->char('state', 1)->default('a');
            $table->timestamps();

            $table->index(['parent_id', 'state', 'orden']);
            $table->index(['funcionalidad', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
