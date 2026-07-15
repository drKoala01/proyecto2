<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Contador extends Model
{
    protected $table = 'contadors';

    protected $fillable = [
        'nombre',
        'visitas',
        'tipo',
    ];

    protected $casts = [
        'visitas' => 'integer',
        'tipo' => 'integer',
    ];

    /**
     * Registros históricos y páginas actuales.
     * Los IDs existentes se conservan para no perder estadísticas.
     *
     * @var array<int, string>
     */
    private const REGISTROS = [
        1 => 'Roles y permisos',
        2 => 'Usuarios',
        3 => 'Productos',
        4 => 'Compras',
        5 => 'Detalle de compras',
        6 => 'Inventario',
        7 => 'Pedidos',
        8 => 'Detalle de pedidos',
        9 => 'Entregas',
        10 => 'Pagos',
        11 => 'Planes de pago',
        12 => 'Cuotas',
        13 => 'Reportes',
        14 => 'Privilegios',
        15 => 'Perfil y configuración',
        16 => 'Página principal',
        17 => 'Inicio de sesión',
        18 => 'Perfil de usuario',
        19 => 'Pago QR de pedido',
        20 => 'Pago QR de cuota',
        21 => 'Búsqueda global',
        22 => 'Estadísticas de acceso',
        23 => 'Acceso denegado',
        24 => 'Proveedores',
        25 => 'Mis cuotas',
    ];

    /**
     * Relación entre nombres de rutas y registros del contador.
     * Solo se cuentan solicitudes GET que realmente muestran una página.
     *
     * @var array<string, int>
     */
    private const RUTAS = [
        'landing' => 16,
        'login' => 17,
        'profile.edit' => 18,
        'rol.index' => 1,
        'usuario.index' => 2,
        'proveedor.index' => 24,
        'mis-cuotas.index' => 25,
        'producto.index' => 3,
        'compra.index' => 4,
        'inventario.index' => 6,
        'pedido.index' => 7,
        'entrega.index' => 9,
        'pago.index' => 10,
        'planes.index' => 11,
        'cuota.index' => 12,
        'planes.pedido.pagarQR' => 19,
        'planes.cuota.pagarQR' => 20,
        'reportes.index' => 13,
        'reportes.buscar' => 21,
        'estadisticas.index' => 22,
        'intruso' => 23,
    ];

    /**
     * Prepara el contador de una página sin incrementar todavía.
     * El middleware incrementará únicamente si la respuesta es exitosa.
     */
    public static function prepararPagina(string $clave): self
    {
        $tipo = self::RUTAS[$clave] ?? null;

        if ($tipo !== null) {
            $contador = self::query()->firstOrCreate(
                ['id' => $tipo],
                [
                    'nombre' => self::REGISTROS[$tipo],
                    'visitas' => 0,
                    'tipo' => $tipo,
                ]
            );

            $cambios = [];

            if ($contador->nombre !== self::REGISTROS[$tipo]) {
                $cambios['nombre'] = self::REGISTROS[$tipo];
            }

            if ((int) $contador->tipo !== $tipo) {
                $cambios['tipo'] = $tipo;
            }

            if ($cambios !== []) {
                $contador->forceFill($cambios)->save();
            }

            return $contador->fresh();
        }

        $nombre = 'Página: '.Str::headline(str_replace('.', ' ', $clave));

        return self::query()->firstOrCreate(
            ['nombre' => $nombre],
            [
                'visitas' => 0,
                'tipo' => null,
            ]
        );
    }

    /**
     * Incrementa de forma atómica una visita confirmada.
     */
    public static function incrementarPagina(int $contadorId): void
    {
        self::query()
            ->whereKey($contadorId)
            ->increment('visitas');
    }

    /**
     * Mantiene compatibilidad con los controladores existentes.
     * Si el middleware ya preparó la visita, evita el doble conteo.
     */
    public function contarModel(int $id): int
    {
        if (app()->bound('request')) {
            $request = request();

            if ($request->attributes->has('contador.visitas')) {
                return (int) $request->attributes->get(
                    'contador.visitas',
                    0
                );
            }
        }

        $contador = self::query()->firstOrCreate(
            ['id' => $id],
            [
                'nombre' => self::REGISTROS[$id] ?? "Módulo {$id}",
                'visitas' => 0,
                'tipo' => $id,
            ]
        );

        if (
            isset(self::REGISTROS[$id])
            && $contador->nombre !== self::REGISTROS[$id]
        ) {
            $contador->forceFill([
                'nombre' => self::REGISTROS[$id],
                'tipo' => $id,
            ])->save();
        }

        $contador->increment('visitas');

        return (int) $contador->fresh()->visitas;
    }

    /**
     * Datos usados por el seeder sin duplicar la configuración.
     *
     * @return array<int, string>
     */
    public static function registrosIniciales(): array
    {
        return self::REGISTROS;
    }
}
