<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Inventario;
use App\Models\Producto;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InventarioController extends Controller
{
    private const TIPOS_MOVIMIENTO = [
        'ENTRADA',
        'SALIDA',
        'AJUSTE',
        'DEVOLUCION',
    ];

    public function index(): Response
    {
        $num = (new Contador())->contarModel(6);

        return Inertia::render('Inventario/Index', [
            'inventarios' => Inventario::query()
                ->with('producto')
                ->where('state', 'a')
                ->orderByDesc('id')
                ->get(),
            'productos' => Producto::query()
                ->where('state', 'a')
                ->orderBy('nombre')
                ->get(),
            'tiposMovimiento' => collect(self::TIPOS_MOVIMIENTO)
                ->map(fn (string $tipo): array => [
                    'id' => $tipo,
                    'nombre' => $tipo,
                ])
                ->values(),
            'num' => $num,
        ]);
    }

    public function store(
        Request $request,
        StockService $stockService
    ): RedirectResponse {
        $data = $this->validarInventario($request);

        DB::transaction(function () use ($data, $stockService): void {
            Producto::query()
                ->whereKey((int) $data['id_producto'])
                ->where('state', 'a')
                ->lockForUpdate()
                ->firstOrFail();

            $stockService->registrarMovimiento(
                (int) $data['id_producto'],
                $data['tipo_movimiento'],
                (int) $data['cantidad'],
                $data['descripcion']
                    ?? 'Movimiento manual de inventario',
                $data['fecha_movimiento'],
                'MANUAL',
                null
            );
        }, 3);

        return to_route('inventario.index')->with(
            'success',
            'Movimiento agregado y stock actualizado exitosamente.'
        );
    }

    public function update(
        Request $request,
        int $id,
        StockService $stockService
    ): RedirectResponse {
        $data = $this->validarInventario($request);

        DB::transaction(function () use (
            $id,
            $data,
            $stockService
        ): void {
            $inventario = Inventario::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            $this->asegurarMovimientoManual($inventario);

            Producto::query()
                ->whereIn(
                    'id',
                    collect([
                        (int) $inventario->id_producto,
                        (int) $data['id_producto'],
                    ])
                        ->unique()
                        ->sort()
                        ->values()
                        ->all()
                )
                ->where('state', 'a')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $stockService->actualizarMovimiento(
                $inventario,
                [
                    ...$data,
                    'origen_tipo' => 'MANUAL',
                    'origen_id' => null,
                ]
            );
        }, 3);

        return to_route('inventario.index')->with(
            'success',
            'Movimiento actualizado y stock recalculado exitosamente.'
        );
    }

    public function destroy(
        int $id,
        StockService $stockService
    ): RedirectResponse {
        DB::transaction(function () use ($id, $stockService): void {
            $inventario = Inventario::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            $this->asegurarMovimientoManual($inventario);

            Producto::query()
                ->whereKey((int) $inventario->id_producto)
                ->where('state', 'a')
                ->lockForUpdate()
                ->firstOrFail();

            $stockService->desactivarMovimiento($inventario);
        }, 3);

        return to_route('inventario.index')->with(
            'success',
            'Movimiento eliminado y stock recalculado exitosamente.'
        );
    }

    private function validarInventario(Request $request): array
    {
        $tipo = $request->input('tipo_movimiento');
        $descripcion = $request->input('descripcion');

        $request->merge([
            'id_producto' => $request->input('id_producto') === ''
                ? null
                : $request->input('id_producto'),
            'tipo_movimiento' => is_string($tipo)
                ? mb_strtoupper(trim($tipo))
                : $tipo,
            'descripcion' => is_string($descripcion)
                ? (
                    trim($descripcion) === ''
                        ? null
                        : preg_replace('/\s+/u', ' ', trim($descripcion))
                )
                : $descripcion,
        ]);

        $validator = Validator::make(
            $request->all(),
            [
                'id_producto' => [
                    'bail',
                    'required',
                    'integer',
                    Rule::exists('productos', 'id')->where(
                        fn ($query) => $query->where('state', 'a')
                    ),
                ],
                'tipo_movimiento' => [
                    'bail',
                    'required',
                    'string',
                    Rule::in(self::TIPOS_MOVIMIENTO),
                ],
                'cantidad' => [
                    'bail',
                    'required',
                    'integer',
                    'min:0',
                    'max:1000000000',
                ],
                'fecha_movimiento' => [
                    'bail',
                    'required',
                    'date_format:Y-m-d',
                    'before_or_equal:today',
                ],
                'descripcion' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
            ],
            [
                'id_producto.required' =>
                    'Debe seleccionar un producto.',
                'id_producto.integer' =>
                    'El producto seleccionado no es válido.',
                'id_producto.exists' =>
                    'El producto seleccionado no existe o está inactivo.',
                'tipo_movimiento.required' =>
                    'Debe seleccionar el tipo de movimiento.',
                'tipo_movimiento.in' =>
                    'El tipo debe ser ENTRADA, SALIDA, AJUSTE o DEVOLUCION.',
                'cantidad.required' =>
                    'Debe ingresar la cantidad.',
                'cantidad.integer' =>
                    'La cantidad debe ser un número entero.',
                'cantidad.min' =>
                    'La cantidad no puede ser negativa.',
                'cantidad.max' =>
                    'La cantidad supera el máximo permitido.',
                'fecha_movimiento.required' =>
                    'Debe ingresar la fecha del movimiento.',
                'fecha_movimiento.date_format' =>
                    'La fecha del movimiento no tiene un formato válido.',
                'fecha_movimiento.before_or_equal' =>
                    'La fecha del movimiento no puede ser posterior a hoy.',
                'descripcion.string' =>
                    'La descripción debe ser texto.',
                'descripcion.max' =>
                    'La descripción no puede superar los 255 caracteres.',
            ]
        );

        $validator->after(function ($validator) use ($request): void {
            $tipoMovimiento = $request->input('tipo_movimiento');
            $cantidad = $request->input('cantidad');

            if (
                $tipoMovimiento !== 'AJUSTE'
                && is_numeric($cantidad)
                && (int) $cantidad < 1
            ) {
                $validator->errors()->add(
                    'cantidad',
                    'Las entradas, salidas y devoluciones deben tener una cantidad mayor a cero.'
                );
            }

        });

        $data = $validator->validate();
        $data['id_producto'] = (int) $data['id_producto'];
        $data['cantidad'] = (int) $data['cantidad'];
        $data['descripcion'] = $data['descripcion'] ?? null;

        return $data;
    }

    private function asegurarMovimientoManual(
        Inventario $inventario
    ): void {
        if (
            mb_strtoupper(trim((string) $inventario->origen_tipo))
            !== 'MANUAL'
        ) {
            $origen = $inventario->origen_tipo ?: 'histórico';

            throw ValidationException::withMessages([
                'inventario' =>
                    "No se puede modificar ni eliminar un movimiento automático de origen {$origen}.",
            ]);
        }
    }
}
