<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'created_by')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->foreignId('created_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();

                $table->index(
                    ['created_by', 'id_rol', 'state'],
                    'users_created_by_role_state_index'
                );
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'created_by')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropIndex(
                    'users_created_by_role_state_index'
                );
                $table->dropConstrainedForeignId('created_by');
            });
        }
    }
};
