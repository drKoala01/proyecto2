<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAcceso;
use App\Models\Compra;
use App\Models\Contador;
use App\Models\Cuota;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ReporteController extends Controller
{
    public function index(Request $request): Response
    {
        $filtros = $request->validate([
            'fecha_desde' => ['nullable', 'date'],
            'fecha_hasta' => ['nullable', 'date'],
            'producto_id' => ['nullable', 'integer', 'exists:productos,id'],
        ], [
            'fecha_desde.date' => 'La fecha inicial no tiene un formato válido.',
            'fecha_hasta.date' => 'La fecha final no tiene un formato válido.',
            'producto_id.exists' => 'El producto seleccionado no existe.',
        ]);

        $fechaDesde = $filtros['fecha_desde'] ?? null;
        $fechaHasta = $filtros['fecha_hasta'] ?? null;
        $productoId = isset($filtros['producto_id'])
            ? (int) $filtros['producto_id']
            : null;

        if (
            $fechaDesde !== null
            && $fechaHasta !== null
            && Carbon::parse($fechaHasta)->lt(Carbon::parse($fechaDesde))
        ) {
            throw ValidationException::withMessages([
                'fecha_hasta' => 'La fecha final no puede ser anterior a la fecha inicial.',
            ]);
        }

        $num = (new Contador())->contarModel(13);

        $pedidosQuery = Pedido::query()
            ->where('state', 'a')
            // Excluye pedidos cancelados o anulados de los indicadores comerciales.
            ->whereNotIn('estado_pedido', ['cancelado', 'anulado'])
            ->when($fechaDesde, fn ($query) => $query->whereDate('fecha_pedido', '>=', $fechaDesde))
            ->when($fechaHasta, fn ($query) => $query->whereDate('fecha_pedido', '<=', $fechaHasta))
            ->when($productoId, function ($query) use ($productoId) {
                $query->whereExists(function (QueryBuilder $subquery) use ($productoId) {
                    $subquery
                        ->selectRaw('1')
                        ->from('detalle_pedido as dp_filtro')
                        ->whereColumn('dp_filtro.id_pedido', 'pedidos.id')
                        ->where('dp_filtro.state', 'a')
                        ->where('dp_filtro.id_producto', $productoId);
                });
            });

        $comprasQuery = Compra::query()
            ->where('state', 'a')
            ->when($fechaDesde, fn ($query) => $query->whereDate('fecha_compra', '>=', $fechaDesde))
            ->when($fechaHasta, fn ($query) => $query->whereDate('fecha_compra', '<=', $fechaHasta))
            ->when($productoId, function ($query) use ($productoId) {
                $query->whereExists(function (QueryBuilder $subquery) use ($productoId) {
                    $subquery
                        ->selectRaw('1')
                        ->from('detalle_compra as dc_filtro')
                        ->whereColumn('dc_filtro.id_compra', 'compras.id')
                        ->where('dc_filtro.state', 'a')
                        ->where('dc_filtro.id_producto', $productoId);
                });
            });

        $pagosQuery = Pago::query()
            ->where('state', 'a')
            ->where('estado_pago', 'pagado')
            ->whereExists(function (QueryBuilder $subquery): void {
                $subquery
                    ->selectRaw('1')
                    ->from('pedidos as pe_pago_total')
                    ->whereColumn('pe_pago_total.id', 'pagos.id_pedido')
                    ->where('pe_pago_total.state', 'a')
                    ->whereNotIn(
                        'pe_pago_total.estado_pedido',
                        ['cancelado', 'anulado']
                    );
            })
            ->when($fechaDesde, fn ($query) => $query->whereDate('fecha_pago', '>=', $fechaDesde))
            ->when($fechaHasta, fn ($query) => $query->whereDate('fecha_pago', '<=', $fechaHasta))
            ->when($productoId, function ($query) use ($productoId) {
                $query->whereExists(function (QueryBuilder $subquery) use ($productoId) {
                    $subquery
                        ->selectRaw('1')
                        ->from('detalle_pedido as dp_pago')
                        ->whereColumn('dp_pago.id_pedido', 'pagos.id_pedido')
                        ->where('dp_pago.state', 'a')
                        ->where('dp_pago.id_producto', $productoId);
                });
            });

        $cantidadPedidos = (clone $pedidosQuery)->count();
        $cantidadCompras = (clone $comprasQuery)->count();
        $cantidadProductos = Producto::query()
            ->where('state', 'a')
            ->when($productoId, fn ($query) => $query->whereKey($productoId))
            ->count();
        $cantidadUsuarios = Usuario::query()->where('state', 'a')->count();

        $totalVendido = round((float) (clone $pedidosQuery)->sum('total'), 2);
        $totalComprado = round((float) (clone $comprasQuery)->sum('total'), 2);
        $totalPagado = round((float) (clone $pagosQuery)->sum('monto'), 2);
        $saldoPendiente = round(max(0, $totalVendido - $totalPagado), 2);

        $cuotasPendientesQuery = Cuota::query()
            ->join('plan_pago as pp_cp', 'cuotas.id_plan_pago', '=', 'pp_cp.id')
            ->join('pedidos as pe_cp', 'pp_cp.id_pedido', '=', 'pe_cp.id')
            ->where('cuotas.state', 'a')
            ->where('pp_cp.state', 'a')
            ->where('pe_cp.state', 'a')
            ->whereNotIn('pe_cp.estado_pedido', ['cancelado', 'anulado'])
            ->where('cuotas.estado_cuota', 'pendiente')
            ->when($fechaDesde, fn ($query) => $query->whereDate('cuotas.fecha_vencimiento', '>=', $fechaDesde))
            ->when($fechaHasta, fn ($query) => $query->whereDate('cuotas.fecha_vencimiento', '<=', $fechaHasta))
            ->when($productoId, function ($query) use ($productoId) {
                $query->whereExists(function (QueryBuilder $subquery) use ($productoId) {
                    $subquery
                        ->selectRaw('1')
                        ->from('detalle_pedido as dp_cuota')
                        ->whereColumn('dp_cuota.id_pedido', 'pp_cp.id_pedido')
                        ->where('dp_cuota.state', 'a')
                        ->where('dp_cuota.id_producto', $productoId);
                });
            });

        $cuotasPendientes = (clone $cuotasPendientesQuery)->count();
        $cuotasVencidasCantidad = (clone $cuotasPendientesQuery)
            ->whereDate('cuotas.fecha_vencimiento', '<', now()->toDateString())
            ->count();

        $cantidadVisitas = Contador::sum('visitas');

        $pedidosPorMes = (clone $pedidosQuery)
            ->selectRaw("TO_CHAR(fecha_pedido, 'YYYY-MM') as periodo, COUNT(*) as total")
            ->groupBy('periodo')
            ->orderBy('periodo')
            ->get();

        $mes = $pedidosPorMes->pluck('periodo')->values();
        $cantidad = $pedidosPorMes->pluck('total')->map(fn ($valor) => (int) $valor)->values();

        $productosTop = DB::table('productos as p')
            ->join('detalle_pedido as dp', 'p.id', '=', 'dp.id_producto')
            ->join('pedidos as pe', 'dp.id_pedido', '=', 'pe.id')
            ->where('p.state', 'a')
            ->where('dp.state', 'a')
            ->where('pe.state', 'a')
            ->whereNotIn('pe.estado_pedido', ['cancelado', 'anulado'])
            ->when($fechaDesde, fn ($query) => $query->whereDate('pe.fecha_pedido', '>=', $fechaDesde))
            ->when($fechaHasta, fn ($query) => $query->whereDate('pe.fecha_pedido', '<=', $fechaHasta))
            ->when($productoId, fn ($query) => $query->where('p.id', $productoId))
            ->select([
                'p.id',
                'p.nombre as producto',
                DB::raw('SUM(dp.cantidad) as total_vendido'),
                DB::raw('SUM(dp.subtotal) as importe_vendido'),
            ])
            ->groupBy('p.id', 'p.nombre')
            ->orderByDesc('total_vendido')
            ->limit(10)
            ->get();

        $stockBajo = Producto::query()
            ->where('state', 'a')
            ->when($productoId, fn ($query) => $query->whereKey($productoId))
            ->whereColumn('stock_actual', '<=', 'stock_minimo')
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'stock_actual', 'stock_minimo']);

        $inventarioResumen = DB::table('productos as p')
            ->leftJoin('inventario as i', function ($join) use ($fechaDesde, $fechaHasta) {
                $join
                    ->on('p.id', '=', 'i.id_producto')
                    ->where('i.state', '=', 'a');

                if ($fechaDesde !== null) {
                    $join->whereDate('i.fecha_movimiento', '>=', $fechaDesde);
                }

                if ($fechaHasta !== null) {
                    $join->whereDate('i.fecha_movimiento', '<=', $fechaHasta);
                }
            })
            ->where('p.state', 'a')
            ->when($productoId, fn ($query) => $query->where('p.id', $productoId))
            ->select([
                'p.id',
                'p.nombre as producto',
                'p.stock_actual',
                'p.stock_minimo',
                DB::raw("COALESCE(SUM(CASE WHEN UPPER(i.tipo_movimiento) IN ('ENTRADA', 'DEVOLUCION', 'DEVOLUCIÓN') THEN i.cantidad ELSE 0 END), 0) as entradas"),
                DB::raw("COALESCE(SUM(CASE WHEN UPPER(i.tipo_movimiento) = 'SALIDA' THEN i.cantidad ELSE 0 END), 0) as salidas"),
                DB::raw("COUNT(i.id) as movimientos"),
            ])
            ->groupBy('p.id', 'p.nombre', 'p.stock_actual', 'p.stock_minimo')
            ->orderBy('p.nombre')
            ->get();

        $comprasDetalle = DB::table('compras as c')
            ->join('detalle_compra as dc', 'c.id', '=', 'dc.id_compra')
            ->join('productos as p', 'dc.id_producto', '=', 'p.id')
            ->where('c.state', 'a')
            ->where('dc.state', 'a')
            ->where('p.state', 'a')
            ->when($fechaDesde, fn ($query) => $query->whereDate('c.fecha_compra', '>=', $fechaDesde))
            ->when($fechaHasta, fn ($query) => $query->whereDate('c.fecha_compra', '<=', $fechaHasta))
            ->when($productoId, fn ($query) => $query->where('p.id', $productoId))
            ->select([
                'c.id as compra_id',
                'c.fecha_compra',
                'c.estado_compra',
                'p.nombre as producto',
                'dc.cantidad',
                'dc.precio_compra',
                'dc.subtotal',
            ])
            ->orderByDesc('c.fecha_compra')
            ->orderByDesc('c.id')
            ->limit(200)
            ->get();

        $ventasDetalle = DB::table('pedidos as pe')
            ->join('detalle_pedido as dp', 'pe.id', '=', 'dp.id_pedido')
            ->join('productos as p', 'dp.id_producto', '=', 'p.id')
            ->where('pe.state', 'a')
            ->whereNotIn('pe.estado_pedido', ['cancelado', 'anulado'])
            ->where('dp.state', 'a')
            ->where('p.state', 'a')
            ->when($fechaDesde, fn ($query) => $query->whereDate('pe.fecha_pedido', '>=', $fechaDesde))
            ->when($fechaHasta, fn ($query) => $query->whereDate('pe.fecha_pedido', '<=', $fechaHasta))
            ->when($productoId, fn ($query) => $query->where('p.id', $productoId))
            ->select([
                'pe.id as pedido_id',
                'pe.fecha_pedido',
                'pe.estado_pedido',
                'p.nombre as producto',
                'dp.cantidad',
                'dp.precio_venta',
                'dp.subtotal',
            ])
            ->orderByDesc('pe.fecha_pedido')
            ->orderByDesc('pe.id')
            ->limit(200)
            ->get();

        $pagosDetalleQuery = DB::table('pagos as pa')
            ->leftJoin('pedidos as pe', 'pa.id_pedido', '=', 'pe.id')
            ->where('pa.state', 'a')
            ->where('pe.state', 'a')
            ->whereNotIn('pe.estado_pedido', ['cancelado', 'anulado'])
            ->when($fechaDesde, fn ($query) => $query->whereDate('pa.fecha_pago', '>=', $fechaDesde))
            ->when($fechaHasta, fn ($query) => $query->whereDate('pa.fecha_pago', '<=', $fechaHasta))
            ->when($productoId, function ($query) use ($productoId) {
                $query->whereExists(function (QueryBuilder $subquery) use ($productoId) {
                    $subquery
                        ->selectRaw('1')
                        ->from('detalle_pedido as dp_pd')
                        ->whereColumn('dp_pd.id_pedido', 'pa.id_pedido')
                        ->where('dp_pd.state', 'a')
                        ->where('dp_pd.id_producto', $productoId);
                });
            });

        $pagosSelect = [
            'pa.id as pago_id',
            'pa.id_pedido',
            'pa.fecha_pago',
            'pa.monto',
            'pa.tipo_pago',
            'pa.estado_pago',
            'pa.observacion',
        ];

        $pagosSelect[] = Schema::hasColumn('pagos', 'id_cuota')
            ? 'pa.id_cuota'
            : DB::raw('NULL as id_cuota');

        $pagosDetalle = $pagosDetalleQuery
            ->select($pagosSelect)
            ->orderByDesc('pa.fecha_pago')
            ->orderByDesc('pa.id')
            ->limit(200)
            ->get();

        $planesDetalle = DB::table('plan_pago as pp')
            ->join('pedidos as pe', 'pp.id_pedido', '=', 'pe.id')
            ->where('pp.state', 'a')
            ->where('pe.state', 'a')
            ->whereNotIn('pe.estado_pedido', ['cancelado', 'anulado'])
            ->when($fechaDesde, fn ($query) => $query->whereDate('pp.fecha_inicio', '>=', $fechaDesde))
            ->when($fechaHasta, fn ($query) => $query->whereDate('pp.fecha_inicio', '<=', $fechaHasta))
            ->when($productoId, function ($query) use ($productoId) {
                $query->whereExists(function (QueryBuilder $subquery) use ($productoId) {
                    $subquery
                        ->selectRaw('1')
                        ->from('detalle_pedido as dp_plan')
                        ->whereColumn('dp_plan.id_pedido', 'pp.id_pedido')
                        ->where('dp_plan.state', 'a')
                        ->where('dp_plan.id_producto', $productoId);
                });
            })
            ->select([
                'pp.id as plan_id',
                'pp.id_pedido',
                'pp.cantidad_cuotas',
                'pp.monto_cuota',
                'pp.total_deuda',
                'pp.saldo_pendiente',
                'pp.fecha_inicio',
                'pp.estado_plan',
            ])
            ->orderByDesc('pp.fecha_inicio')
            ->orderByDesc('pp.id')
            ->limit(100)
            ->get();

        $cuotasVencidas = DB::table('cuotas as c')
            ->join('plan_pago as pp', 'c.id_plan_pago', '=', 'pp.id')
            ->join('pedidos as pe', 'pp.id_pedido', '=', 'pe.id')
            ->where('c.state', 'a')
            ->where('pp.state', 'a')
            ->where('pe.state', 'a')
            ->whereNotIn('pe.estado_pedido', ['cancelado', 'anulado'])
            ->where('c.estado_cuota', 'pendiente')
            ->whereDate('c.fecha_vencimiento', '<', now()->toDateString())
            ->when($fechaDesde, fn ($query) => $query->whereDate('c.fecha_vencimiento', '>=', $fechaDesde))
            ->when($fechaHasta, fn ($query) => $query->whereDate('c.fecha_vencimiento', '<=', $fechaHasta))
            ->when($productoId, function ($query) use ($productoId) {
                $query->whereExists(function (QueryBuilder $subquery) use ($productoId) {
                    $subquery
                        ->selectRaw('1')
                        ->from('detalle_pedido as dp_vencida')
                        ->whereColumn('dp_vencida.id_pedido', 'pp.id_pedido')
                        ->where('dp_vencida.state', 'a')
                        ->where('dp_vencida.id_producto', $productoId);
                });
            })
            ->select([
                'c.id as cuota_id',
                'pp.id_pedido',
                'c.numero_cuota',
                'c.fecha_vencimiento',
                'c.monto',
                'c.estado_cuota',
            ])
            ->orderBy('c.fecha_vencimiento')
            ->limit(100)
            ->get();

        $loginAceptados = Schema::hasTable('bitacora_accesos')
            ? BitacoraAcceso::query()->where('evento', 'login_aceptado')->count()
            : 0;

        $loginFallados = Schema::hasTable('bitacora_accesos')
            ? BitacoraAcceso::query()->where('evento', 'login_fallado')->count()
            : 0;

        $ultimosAccesos = Schema::hasTable('bitacora_accesos')
            ? BitacoraAcceso::query()
                ->with('usuario')
                ->where('state', 'a')
                ->latest()
                ->limit(10)
                ->get()
                ->map(fn ($item) => [
                    'fecha' => optional($item->created_at)->format('d/m/Y H:i'),
                    'usuario' => optional($item->usuario)->name
                        ?: ($item->email ?: 'No identificado'),
                    'email' => $item->email,
                    'evento' => $item->evento,
                    'estado' => $item->estado,
                    'ip' => $item->ip,
                    'descripcion' => $item->descripcion,
                ])
            : collect();

        $recursosMasAccedidos = Contador::query()
            ->orderByDesc('visitas')
            ->limit(10)
            ->get(['nombre', 'visitas']);

        $productos = Producto::query()
            ->where('state', 'a')
            ->orderBy('nombre')
            ->get(['id', 'nombre']);

        return Inertia::render('Reportes/Index', [
            'filtros' => [
                'fecha_desde' => $fechaDesde,
                'fecha_hasta' => $fechaHasta,
                'producto_id' => $productoId,
            ],
            'productos' => $productos,
            'cantidadPedidos' => $cantidadPedidos,
            'cantidadCompras' => $cantidadCompras,
            'cantidadProductos' => $cantidadProductos,
            'cantidadUsuarios' => $cantidadUsuarios,
            'totalVendido' => $totalVendido,
            'totalComprado' => $totalComprado,
            'totalPagado' => $totalPagado,
            'saldoPendiente' => $saldoPendiente,
            'cuotasPendientes' => $cuotasPendientes,
            'cuotasVencidasCantidad' => $cuotasVencidasCantidad,
            'cantidadVisitas' => $cantidadVisitas,
            'mes' => $mes,
            'cantidad' => $cantidad,
            'productosTop' => $productosTop,
            'stockBajo' => $stockBajo,
            'inventarioResumen' => $inventarioResumen,
            'comprasDetalle' => $comprasDetalle,
            'ventasDetalle' => $ventasDetalle,
            'pagosDetalle' => $pagosDetalle,
            'planesDetalle' => $planesDetalle,
            'cuotasVencidas' => $cuotasVencidas,
            'loginAceptados' => $loginAceptados,
            'loginFallados' => $loginFallados,
            'ultimosAccesos' => $ultimosAccesos,
            'recursosMasAccedidos' => $recursosMasAccedidos,
            'num' => $num,
        ]);
    }

    public function buscador(Request $request): Response
    {
        $num = (new Contador())->contarModel(13);
        $search = trim((string) $request->input('buscar', ''));
        $searchLower = mb_strtolower($search);

        $configuracion = [
            [
                'tabla' => 'users',
                'modelo' => 'Usuarios',
                'ruta' => route('usuario.index', absolute: false),
                'titulo' => 'nombre',
                'campos' => ['nombre', 'apellido', 'ci', 'telefono', 'email', 'direccion', 'username'],
            ],
            [
                'tabla' => 'roles',
                'modelo' => 'Roles',
                'ruta' => route('rol.index', absolute: false),
                'titulo' => 'nombre',
                'campos' => ['nombre', 'descripcion'],
            ],
            [
                'tabla' => 'privilegios',
                'modelo' => 'Privilegios',
                'ruta' => route('rol.index', absolute: false),
                'titulo' => 'funcionalidad',
                'campos' => ['funcionalidad', 'agregar', 'borrar', 'modificar', 'leer'],
            ],
            [
                'tabla' => 'productos',
                'modelo' => 'Productos',
                'ruta' => route('producto.index', absolute: false),
                'titulo' => 'nombre',
                'campos' => ['nombre', 'descripcion', 'categoria', 'marca', 'unidad_medida', 'precio_compra', 'precio_venta', 'codigo_qr', 'stock_minimo', 'stock_actual'],
            ],
            [
                'tabla' => 'compras',
                'modelo' => 'Compras',
                'ruta' => route('compra.index', absolute: false),
                'titulo' => 'estado_compra',
                'campos' => ['fecha_compra', 'id_proveedor', 'total', 'estado_compra', 'observacion'],
            ],
            [
                'tabla' => 'detalle_compra',
                'modelo' => 'Detalle de compras',
                'ruta' => route('compra.index', absolute: false),
                'titulo' => 'id_compra',
                'campos' => ['id_compra', 'id_producto', 'cantidad', 'precio_compra', 'subtotal'],
            ],
            [
                'tabla' => 'inventario',
                'modelo' => 'Inventario',
                'ruta' => route('inventario.index', absolute: false),
                'titulo' => 'tipo_movimiento',
                'campos' => ['id_producto', 'tipo_movimiento', 'cantidad', 'fecha_movimiento', 'stock_actual', 'descripcion'],
            ],
            [
                'tabla' => 'pedidos',
                'modelo' => 'Pedidos',
                'ruta' => route('pedido.index', absolute: false),
                'titulo' => 'estado_pedido',
                'campos' => ['fecha_pedido', 'id_cliente', 'total', 'estado_pedido', 'observacion', 'pagofacil_transaction_id'],
            ],
            [
                'tabla' => 'detalle_pedido',
                'modelo' => 'Detalle de pedidos',
                'ruta' => route('pedido.index', absolute: false),
                'titulo' => 'id_pedido',
                'campos' => ['id_pedido', 'id_producto', 'cantidad', 'precio_venta', 'subtotal'],
            ],
            [
                'tabla' => 'entregas',
                'modelo' => 'Entregas',
                'ruta' => route('entrega.index', absolute: false),
                'titulo' => 'estado_entrega',
                'campos' => ['id_pedido', 'id_repartidor', 'fecha_salida', 'fecha_entrega', 'direccion_entrega', 'estado_entrega', 'observacion'],
            ],
            [
                'tabla' => 'pagos',
                'modelo' => 'Pagos',
                'ruta' => route('pago.index', absolute: false),
                'titulo' => 'tipo_pago',
                'campos' => ['id_pedido', 'id_cuota', 'fecha_pago', 'monto', 'tipo_pago', 'estado_pago', 'observacion'],
            ],
            [
                'tabla' => 'plan_pago',
                'modelo' => 'Plan de pago',
                'ruta' => route('planes.index', absolute: false),
                'titulo' => 'estado_plan',
                'campos' => ['id_pedido', 'cantidad_cuotas', 'monto_cuota', 'total_deuda', 'saldo_pendiente', 'fecha_inicio', 'estado_plan'],
            ],
            [
                'tabla' => 'cuotas',
                'modelo' => 'Cuotas',
                'ruta' => route('cuota.index', absolute: false),
                'titulo' => 'estado_cuota',
                'campos' => ['id_plan_pago', 'numero_cuota', 'fecha_vencimiento', 'monto', 'estado_cuota', 'fecha_pago', 'pagofacil_transaction_id'],
            ],
            [
                'tabla' => 'bitacora_accesos',
                'modelo' => 'Bitácora de accesos',
                'ruta' => route('reportes.index', absolute: false),
                'titulo' => 'evento',
                'campos' => ['email', 'evento', 'estado', 'ip', 'ruta', 'descripcion'],
            ],
        ];

        $data = [];

        foreach ($configuracion as $item) {
            if (! Schema::hasTable($item['tabla'])) {
                continue;
            }

            $columnas = Schema::getColumnListing($item['tabla']);
            $campos = array_values(array_intersect($item['campos'], $columnas));

            if ($campos === []) {
                continue;
            }

            $query = DB::table($item['tabla'])->select(array_merge(['id'], $campos));

            if (in_array('state', $columnas, true)) {
                $query->where('state', 'a');
            }

            foreach ($query->orderByDesc('id')->limit(300)->get() as $registro) {
                $valores = collect($campos)
                    ->map(fn ($campo) => $campo . ': ' . ($registro->{$campo} ?? ''))
                    ->implode(' | ');

                if (
                    $searchLower !== ''
                    && ! str_contains(mb_strtolower($valores), $searchLower)
                ) {
                    continue;
                }

                $titulo = $registro->{$item['titulo']}
                    ?? ('Registro #' . $registro->id);

                $data[] = [
                    'id' => $item['tabla'] . '-' . $registro->id,
                    'ruta' => $item['ruta'],
                    'nombre' => (string) $titulo,
                    'detalle' => $valores,
                    'modelo' => $item['modelo'],
                ];
            }
        }

        return Inertia::render('Estadisticas/Index', [
            'data' => array_slice($data, 0, 100),
            'buscar' => $search,
            'num' => $num,
        ]);
    }

    public function estadisticas(): Response
    {
        $num = (new Contador())->contarModel(13);
        $datos = Contador::query()
            ->select('nombre', 'visitas')
            ->orderByDesc('visitas')
            ->get();

        return Inertia::render('Estadisticas/Resultado', [
            'datos' => $datos,
            'num' => $num,
        ]);
    }

    public function cargarEstilo(int $id)
    {
        $usuario = auth()->user();
        $usuario->estilo = $id;
        $usuario->save();

        return redirect()->back();
    }
}
