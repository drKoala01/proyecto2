<?php

namespace Database\Seeders;

use App\Models\Compra;
use App\Models\Cuota;
use App\Models\DetalleCompra;
use App\Models\DetallePedido;
use App\Models\Entrega;
use App\Models\Inventario;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PlanPago;
use App\Models\Producto;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ReportesQaSeeder extends Seeder
{
    private const CODIGO_PRODUCTO = 'QA-REPORTES-001';

    private const OBS_COMPRA =
        '[QA_REPORTES_2026] Compra de 50 unidades';

    private const OBS_PEDIDOS = [
        '[QA_REPORTES_2026] Pedido 1 - 5 unidades',
        '[QA_REPORTES_2026] Pedido 2 - 3 unidades',
        '[QA_REPORTES_2026] Pedido 3 - 4 unidades',
    ];

    public function run(): void
    {
        /** @var StockService $stockService */
        $stockService = app(StockService::class);

        $resultado = DB::transaction(
            function () use ($stockService): array {
                $producto = Producto::query()->updateOrCreate(
                    [
                        'codigo_qr' => self::CODIGO_PRODUCTO,
                    ],
                    [
                        'nombre' => 'Producto QA Reportes',
                        'descripcion' =>
                            'Producto controlado para auditar reportes',
                        'categoria' => 'QA',
                        'marca' => 'Pruebas',
                        'unidad_medida' => 'Unidad',
                        'precio_compra' => 8,
                        'precio_venta' => 12,
                        'stock_minimo' => 10,
                        'stock_actual' => 0,
                        'state' => 'a',
                    ]
                );

                /*
                 * Permite ejecutar el seeder más de una vez sin
                 * duplicar compras, pedidos ni movimientos activos.
                 */
                $this->desactivarEscenarioAnterior($producto);

                $producto->forceFill([
                    'nombre' => 'Producto QA Reportes',
                    'descripcion' =>
                        'Producto controlado para auditar reportes',
                    'categoria' => 'QA',
                    'marca' => 'Pruebas',
                    'unidad_medida' => 'Unidad',
                    'precio_compra' => 8,
                    'precio_venta' => 12,
                    'stock_minimo' => 10,
                    'stock_actual' => 0,
                    'state' => 'a',
                ])->save();

                $fecha = now()->toDateString();

                /*
                 * Movimiento inicial para que el producto aparezca
                 * en Inventario con existencia cero.
                 */
                $stockService->registrarMovimiento(
                    (int) $producto->id,
                    'AJUSTE',
                    0,
                    '[QA_REPORTES_2026] Stock inicial',
                    $fecha,
                    'QA_REPORTES',
                    (int) $producto->id
                );

                $compra = $this->crearCompra(
                    $producto,
                    $stockService,
                    $fecha
                );

                $pedidos = [
                    $this->crearPedido(
                        $producto,
                        $stockService,
                        $fecha,
                        5,
                        self::OBS_PEDIDOS[0]
                    ),

                    $this->crearPedido(
                        $producto,
                        $stockService,
                        $fecha,
                        3,
                        self::OBS_PEDIDOS[1]
                    ),

                    $this->crearPedido(
                        $producto,
                        $stockService,
                        $fecha,
                        4,
                        self::OBS_PEDIDOS[2]
                    ),
                ];

                $stockFinal = $stockService->recalcularProducto(
                    (int) $producto->id
                );

                $unidadesVendidas = DetallePedido::query()
                    ->whereIn(
                        'id_pedido',
                        collect($pedidos)->pluck('id')
                    )
                    ->where('state', 'a')
                    ->sum('cantidad');

                $ventasTotales = Pedido::query()
                    ->whereIn(
                        'id',
                        collect($pedidos)->pluck('id')
                    )
                    ->where('state', 'a')
                    ->sum('total');

                if ($stockFinal !== 38) {
                    throw new RuntimeException(
                        "El escenario QA produjo un stock incorrecto: "
                        . "{$stockFinal}. Se esperaba 38."
                    );
                }

                if ((int) $unidadesVendidas !== 12) {
                    throw new RuntimeException(
                        "Las unidades vendidas son "
                        . "{$unidadesVendidas}. Se esperaban 12."
                    );
                }

                if (round((float) $ventasTotales, 2) !== 144.00) {
                    throw new RuntimeException(
                        "Las ventas suman Bs {$ventasTotales}. "
                        . "Se esperaban Bs 144.00."
                    );
                }

                return [
                    'producto_id' => $producto->id,
                    'compra_id' => $compra->id,
                    'pedido_ids' => collect($pedidos)
                        ->pluck('id')
                        ->implode(', '),

                    'stock_final' => $stockFinal,
                    'unidades_vendidas' => $unidadesVendidas,
                    'total_comprado' => $compra->total,
                    'total_vendido' => $ventasTotales,
                ];
            }
        );

        $this->command?->newLine();

        $this->command?->info(
            'Escenario QA de reportes creado correctamente.'
        );

        $this->command?->table(
            ['Dato', 'Resultado'],
            [
                [
                    'Producto',
                    "Producto QA Reportes (ID {$resultado['producto_id']})",
                ],
                [
                    'Compra',
                    "ID {$resultado['compra_id']}",
                ],
                [
                    'Pedidos',
                    $resultado['pedido_ids'],
                ],
                [
                    'Total comprado',
                    'Bs ' . number_format(
                        (float) $resultado['total_comprado'],
                        2,
                        '.',
                        ''
                    ),
                ],
                [
                    'Unidades vendidas',
                    $resultado['unidades_vendidas'],
                ],
                [
                    'Total vendido',
                    'Bs ' . number_format(
                        (float) $resultado['total_vendido'],
                        2,
                        '.',
                        ''
                    ),
                ],
                [
                    'Stock final',
                    $resultado['stock_final'],
                ],
            ]
        );
    }

    private function desactivarEscenarioAnterior(
        Producto $producto
    ): void {
        $compraIds = Compra::query()
            ->where('observacion', self::OBS_COMPRA)
            ->pluck('id');

        $pedidoIds = Pedido::query()
            ->whereIn('observacion', self::OBS_PEDIDOS)
            ->pluck('id');

        if ($pedidoIds->isNotEmpty()) {
            $planIds = PlanPago::query()
                ->whereIn('id_pedido', $pedidoIds)
                ->pluck('id');

            Pago::query()
                ->whereIn('id_pedido', $pedidoIds)
                ->update(['state' => 'i']);

            Entrega::query()
                ->whereIn('id_pedido', $pedidoIds)
                ->update(['state' => 'i']);

            if ($planIds->isNotEmpty()) {
                Cuota::query()
                    ->whereIn('id_plan_pago', $planIds)
                    ->update(['state' => 'i']);

                PlanPago::query()
                    ->whereIn('id', $planIds)
                    ->update(['state' => 'i']);
            }

            DetallePedido::query()
                ->whereIn('id_pedido', $pedidoIds)
                ->update(['state' => 'i']);

            Inventario::query()
                ->where('origen_tipo', 'PEDIDO')
                ->whereIn('origen_id', $pedidoIds)
                ->update(['state' => 'i']);

            Pedido::query()
                ->whereIn('id', $pedidoIds)
                ->update(['state' => 'i']);
        }

        if ($compraIds->isNotEmpty()) {
            DetalleCompra::query()
                ->whereIn('id_compra', $compraIds)
                ->update(['state' => 'i']);

            Inventario::query()
                ->where('origen_tipo', 'COMPRA')
                ->whereIn('origen_id', $compraIds)
                ->update(['state' => 'i']);

            Compra::query()
                ->whereIn('id', $compraIds)
                ->update(['state' => 'i']);
        }

        Inventario::query()
            ->where('id_producto', $producto->id)
            ->where('origen_tipo', 'QA_REPORTES')
            ->update(['state' => 'i']);

        Producto::query()
            ->whereKey($producto->id)
            ->update([
                'stock_actual' => 0,
                'state' => 'a',
            ]);
    }

    private function crearCompra(
        Producto $producto,
        StockService $stockService,
        string $fecha
    ): Compra {
        $cantidad = 50;
        $precio = 8.00;
        $subtotal = $cantidad * $precio;

        $compra = Compra::query()->create([
            'fecha_compra' => $fecha,
            'id_proveedor' => null,
            'total' => $subtotal,
            'estado_compra' => 'registrada',
            'observacion' => self::OBS_COMPRA,
            'state' => 'a',
        ]);

        DetalleCompra::query()->create([
            'id_compra' => $compra->id,
            'id_producto' => $producto->id,
            'cantidad' => $cantidad,
            'precio_compra' => $precio,
            'subtotal' => $subtotal,
            'state' => 'a',
        ]);

        $stockService->registrarMovimiento(
            (int) $producto->id,
            'ENTRADA',
            $cantidad,
            "Entrada QA por compra #{$compra->id}",
            $fecha,
            'COMPRA',
            (int) $compra->id
        );

        return $compra;
    }

    private function crearPedido(
        Producto $producto,
        StockService $stockService,
        string $fecha,
        int $cantidad,
        string $observacion
    ): Pedido {
        $precio = 12.00;
        $subtotal = $cantidad * $precio;

        $pedido = Pedido::query()->create([
            'fecha_pedido' => $fecha,
            'id_cliente' => null,
            'total' => $subtotal,
            'estado_pedido' => 'pendiente',
            'observacion' => $observacion,
            'state' => 'a',
        ]);

        DetallePedido::query()->create([
            'id_pedido' => $pedido->id,
            'id_producto' => $producto->id,
            'cantidad' => $cantidad,
            'precio_venta' => $precio,
            'subtotal' => $subtotal,
            'state' => 'a',
        ]);

        $stockService->registrarMovimiento(
            (int) $producto->id,
            'SALIDA',
            $cantidad,
            "Salida QA por pedido #{$pedido->id}",
            $fecha,
            'PEDIDO',
            (int) $pedido->id
        );

        return $pedido;
    }
}