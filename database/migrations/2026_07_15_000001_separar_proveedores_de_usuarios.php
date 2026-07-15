<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proveedores', function (Blueprint $table): void {
            $table->id();
            $table->string('razon_social');
            $table->string('nombre_comercial')->nullable();
            $table->string('nit')->nullable()->unique();
            $table->string('nombre_contacto')->nullable();
            $table->string('telefono')->nullable();
            $table->string('email')->nullable()->unique();
            $table->string('direccion')->nullable();
            $table->string('observacion')->nullable();
            $table->char('state', 1)->default('a');
            $table->timestamps();

            $table->index(['state', 'razon_social']);
        });

        Schema::create(
            'proveedor_producto',
            function (Blueprint $table): void {
                $table->id();
                $table->foreignId('id_proveedor')
                    ->constrained('proveedores')
                    ->cascadeOnUpdate()
                    ->restrictOnDelete();
                $table->foreignId('id_producto')
                    ->constrained('productos')
                    ->cascadeOnUpdate()
                    ->restrictOnDelete();
                $table->string('codigo_proveedor')->nullable();
                $table->decimal(
                    'precio_referencia',
                    12,
                    2
                )->nullable();
                $table->unsignedSmallInteger(
                    'plazo_entrega_dias'
                )->nullable();
                $table->char('state', 1)->default('a');
                $table->timestamps();

                $table->index(['id_proveedor', 'state']);
                $table->index(['id_producto', 'state']);
            }
        );

        $this->crearIndiceProveedorProductoActivo();

        /*
         * Se usa una columna temporal para conservar todas las compras
         * existentes mientras cambia la FK users -> proveedores.
         */
        Schema::table('compras', function (Blueprint $table): void {
            $table->unsignedBigInteger(
                'id_proveedor_nuevo'
            )->nullable();
        });

        DB::transaction(function (): void {
            $rolProveedorId = DB::table('roles')
                ->whereRaw('LOWER(nombre) = ?', ['proveedor'])
                ->value('id');

            $usuariosProveedor = $rolProveedorId === null
                ? collect()
                : DB::table('users')
                    ->where('id_rol', $rolProveedorId)
                    ->orderBy('id')
                    ->get();

            foreach ($usuariosProveedor as $usuario) {
                $proveedorId = $this->crearProveedorDesdeUsuario(
                    $usuario
                );

                DB::table('compras')
                    ->where('id_proveedor', $usuario->id)
                    ->update([
                        'id_proveedor_nuevo' => $proveedorId,
                    ]);
            }

            /*
             * Las compras sin proveedor o con referencias antiguas
             * se conservan mediante un proveedor histórico.
             */
            if (
                DB::table('compras')
                    ->whereNull('id_proveedor_nuevo')
                    ->exists()
            ) {
                $historicoId = DB::table('proveedores')
                    ->where(
                        'razon_social',
                        'Proveedor histórico sin identificar'
                    )
                    ->value('id');

                if ($historicoId === null) {
                    $historicoId = DB::table('proveedores')
                        ->insertGetId([
                            'razon_social' =>
                                'Proveedor histórico sin identificar',
                            'nombre_comercial' =>
                                'Proveedor histórico',
                            'observacion' =>
                                'Registro creado durante la separación '
                                . 'del rol Proveedor.',
                            'state' => 'a',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                }

                DB::table('compras')
                    ->whereNull('id_proveedor_nuevo')
                    ->update([
                        'id_proveedor_nuevo' => $historicoId,
                    ]);
            }

            /*
             * Para no romper las compras actuales, cada proveedor
             * migrado queda inicialmente relacionado con los productos
             * activos. La relación podrá depurarse desde el futuro CRUD.
             */
            $proveedores = DB::table('proveedores')
                ->where('state', 'a')
                ->pluck('id');

            $productos = DB::table('productos')
                ->where('state', 'a')
                ->get(['id', 'precio_compra']);

            foreach ($proveedores as $proveedorId) {
                foreach ($productos as $producto) {
                    $existe = DB::table('proveedor_producto')
                        ->where('id_proveedor', $proveedorId)
                        ->where('id_producto', $producto->id)
                        ->where('state', 'a')
                        ->exists();

                    if (! $existe) {
                        DB::table('proveedor_producto')->insert([
                            'id_proveedor' => $proveedorId,
                            'id_producto' => $producto->id,
                            'precio_referencia' =>
                                $producto->precio_compra,
                            'state' => 'a',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }

            /*
             * El rol se conserva inactivo para no violar referencias
             * históricas en users y privilegios.
             */
            if ($rolProveedorId !== null) {
                DB::table('users')
                    ->where('id_rol', $rolProveedorId)
                    ->update([
                        'state' => 'i',
                        'updated_at' => now(),
                    ]);

                DB::table('roles')
                    ->where('id', $rolProveedorId)
                    ->update([
                        'state' => 'i',
                        'updated_at' => now(),
                    ]);
            }
        });

        Schema::table('compras', function (Blueprint $table): void {
            $table->dropForeign(['id_proveedor']);
            $table->dropColumn('id_proveedor');
        });

        Schema::table('compras', function (Blueprint $table): void {
            $table->renameColumn(
                'id_proveedor_nuevo',
                'id_proveedor'
            );
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE compras '
                . 'ALTER COLUMN id_proveedor SET NOT NULL'
            );
        }

        Schema::table('compras', function (Blueprint $table): void {
            $table->foreign('id_proveedor')
                ->references('id')
                ->on('proveedores')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        /*
         * El rollback se diseñó para una reversión inmediata.
         * Las compras se vuelven a asociar, cuando es posible,
         * con el usuario Proveedor histórico conservado.
         */
        Schema::table('compras', function (Blueprint $table): void {
            $table->unsignedBigInteger(
                'id_proveedor_usuario'
            )->nullable();
        });

        DB::transaction(function (): void {
            $rolProveedorId = DB::table('roles')
                ->whereRaw('LOWER(nombre) = ?', ['proveedor'])
                ->value('id');

            if ($rolProveedorId !== null) {
                DB::table('roles')
                    ->where('id', $rolProveedorId)
                    ->update([
                        'state' => 'a',
                        'updated_at' => now(),
                    ]);

                DB::table('users')
                    ->where('id_rol', $rolProveedorId)
                    ->update([
                        'state' => 'a',
                        'updated_at' => now(),
                    ]);
            }

            $compras = DB::table('compras')
                ->join(
                    'proveedores',
                    'proveedores.id',
                    '=',
                    'compras.id_proveedor'
                )
                ->get([
                    'compras.id as compra_id',
                    'proveedores.email',
                    'proveedores.nit',
                ]);

            foreach ($compras as $compra) {
                $usuarioId = DB::table('users')
                    ->when(
                        $compra->email !== null,
                        fn ($query) => $query->where(
                            'email',
                            $compra->email
                        )
                    )
                    ->when(
                        $compra->email === null
                            && $compra->nit !== null,
                        fn ($query) => $query->where(
                            'ci',
                            $compra->nit
                        )
                    )
                    ->value('id');

                DB::table('compras')
                    ->where('id', $compra->compra_id)
                    ->update([
                        'id_proveedor_usuario' => $usuarioId,
                    ]);
            }
        });

        Schema::table('compras', function (Blueprint $table): void {
            $table->dropForeign(['id_proveedor']);
            $table->dropColumn('id_proveedor');
        });

        Schema::table('compras', function (Blueprint $table): void {
            $table->renameColumn(
                'id_proveedor_usuario',
                'id_proveedor'
            );
        });

        Schema::table('compras', function (Blueprint $table): void {
            $table->foreign('id_proveedor')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->nullOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'DROP INDEX IF EXISTS '
                . 'proveedor_producto_unique_active'
            );
        }

        Schema::dropIfExists('proveedor_producto');
        Schema::dropIfExists('proveedores');
    }

    private function crearProveedorDesdeUsuario(object $usuario): int
    {
        $razonSocial = trim(
            ((string) ($usuario->nombre ?? ''))
            . ' '
            . ((string) ($usuario->apellido ?? ''))
        );

        if ($razonSocial === '') {
            $razonSocial = 'Proveedor migrado';
        }

        $consulta = DB::table('proveedores');

        if (! empty($usuario->email)) {
            $consulta->where('email', $usuario->email);
        } elseif (! empty($usuario->ci)) {
            $consulta->where('nit', $usuario->ci);
        } else {
            $consulta->where('razon_social', $razonSocial);
        }

        $existenteId = $consulta->value('id');

        if ($existenteId !== null) {
            return (int) $existenteId;
        }

        return (int) DB::table('proveedores')->insertGetId([
            'razon_social' => $razonSocial,
            'nombre_comercial' => $razonSocial,
            'nit' => $usuario->ci ?: null,
            'nombre_contacto' => $razonSocial,
            'telefono' => $usuario->telefono ?: null,
            'email' => $usuario->email ?: null,
            'direccion' => $usuario->direccion ?: null,
            'observacion' =>
                'Proveedor migrado desde la tabla users.',
            'state' => 'a',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function crearIndiceProveedorProductoActivo(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "CREATE UNIQUE INDEX "
                . "proveedor_producto_unique_active "
                . "ON proveedor_producto "
                . "(id_proveedor, id_producto) "
                . "WHERE state = 'a'"
            );

            return;
        }

        Schema::table(
            'proveedor_producto',
            function (Blueprint $table): void {
                $table->unique(
                    [
                        'id_proveedor',
                        'id_producto',
                        'state',
                    ],
                    'proveedor_producto_unique_state'
                );
            }
        );
    }
};
