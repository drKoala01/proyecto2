<?php

namespace App\Http\Controllers;

use App\Models\Compra;
use App\Models\Contador;
use App\Models\DetalleCompra;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CompraController extends Controller
{
    private const TOTAL_MAXIMO = 99999999.99;

    public function index(): Response
    {
        $num = (new Contador())->contarModel(4);

        $proveedorRoleId = $this->obtenerRolProveedorId();

        $proveedores = $proveedorRoleId === null
            ? collect()
            : Usuario::query()
                ->where('state', 'a')
                ->where('id_rol', $proveedorRoleId)
                ->orderBy('nombre')
                ->orderBy('apellido')
                ->get();

        $compras = Compra::query()
            ->with([
                'proveedor',
                'detalles' => fn ($query) => $query
                    ->where('state', 'a')
                    ->orderBy('id'),
                'detalles.producto',
            ])
            ->where('state', 'a')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('Compra/Index', [
            'compras' => $compras,
            'proveedores' => $proveedores,
            'productos' => Producto::query()
                ->where('state', 'a')
                ->orderBy('nombre')
                ->get(),
            'num' => $num,
        ]);
    }

    public function store(
        Request $request,
        StockService $stockService
    ): RedirectResponse {
        $data = $this->validarCompra($request);

        DB::transaction(function () use ($data, $stockService): void {
            $compra = Compra::query()->create([
                'fecha_compra' => $data['fecha_compra'],
                'id_proveedor' => $data['id_proveedor'],
                'total' => 0,
                'estado_compra' => $data['estado_compra'],
                'observacion' => $data['observacion'],
                'state' => 'a',
            ]);

            $total = $this->guardarDetalles(
                $compra,
                $data['detalles'],
                $stockService
            );

            $compra->update(['total' => $total]);
        });

        return to_route('compra.index')->with(
            'success',
            'Compra agregada exitosamente. El stock fue actualizado.'
        );
    }

    public function update(
        Request $request,
        int $id,
        StockService $stockService
    ): RedirectResponse {
        $data = $this->validarCompra($request);

        DB::transaction(
            function () use ($data, $id, $stockService): void {
                $compra = Compra::query()
                    ->where('state', 'a')
                    ->lockForUpdate()
                    ->findOrFail($id);

                $stockService->desactivarMovimientosOrigen(
                    'COMPRA',
                    (int) $compra->id
                );

                DetalleCompra::query()
                    ->where('id_compra', $compra->id)
                    ->where('state', 'a')
                    ->update(['state' => 'i']);

                $compra->update([
                    'fecha_compra' => $data['fecha_compra'],
                    'id_proveedor' => $data['id_proveedor'],
                    'estado_compra' => $data['estado_compra'],
                    'observacion' => $data['observacion'],
                ]);

                $total = $this->guardarDetalles(
                    $compra,
                    $data['detalles'],
                    $stockService
                );

                $compra->update(['total' => $total]);
            }
        );

        return to_route('compra.index')->with(
            'success',
            'Compra actualizada exitosamente. El stock fue recalculado.'
        );
    }

    public function destroy(
        int $id,
        StockService $stockService
    ): RedirectResponse {
        DB::transaction(function () use ($id, $stockService): void {
            $compra = Compra::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            $stockService->desactivarMovimientosOrigen(
                'COMPRA',
                (int) $compra->id
            );

            DetalleCompra::query()
                ->where('id_compra', $compra->id)
                ->where('state', 'a')
                ->update(['state' => 'i']);

            $compra->update(['state' => 'i']);
        });

        return to_route('compra.index')->with(
            'success',
            'Compra eliminada exitosamente. El stock fue recalculado.'
        );
    }

    private function validarCompra(Request $request): array
    {
        $this->normalizarEntrada($request);

        $proveedorRoleId = $this->obtenerRolProveedorId();

        $validator = Validator::make(
            $request->all(),
            [
                'fecha_compra' => [
                    'bail',
                    'required',
                    'date_format:Y-m-d',
                    'before_or_equal:today',
                ],
                'id_proveedor' => [
                    'nullable',
                    'integer',
                    Rule::exists('users', 'id')
                        ->where(fn ($query) => $query->where('state', 'a')),
                ],
                'estado_compra' => [
                    'bail',
                    'required',
                    'string',
                    Rule::in(['registrada', 'recibida']),
                ],
                'observacion' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
                'detalles' => [
                    'bail',
                    'required',
                    'array',
                    'min:1',
                    'max:100',
                ],
                'detalles.*.id_producto' => [
                    'bail',
                    'required',
                    'integer',
                    'distinct',
                    Rule::exists('productos', 'id')
                        ->where(fn ($query) => $query->where('state', 'a')),
                ],
                'detalles.*.cantidad' => [
                    'bail',
                    'required',
                    'integer',
                    'min:1',
                    'max:1000000',
                ],
                'detalles.*.precio_compra' => [
                    'bail',
                    'required',
                    'numeric',
                    'min:0',
                    'max:99999999.99',
                    'decimal:0,2',
                ],
            ],
            [
                'fecha_compra.required' =>
                    'Debe ingresar la fecha de compra.',
                'fecha_compra.date_format' =>
                    'La fecha de compra no tiene un formato válido.',
                'fecha_compra.before_or_equal' =>
                    'La fecha de compra no puede ser posterior a hoy.',

                'id_proveedor.integer' =>
                    'El proveedor seleccionado no es válido.',
                'id_proveedor.exists' =>
                    'El proveedor seleccionado no existe o está inactivo.',

                'estado_compra.required' =>
                    'Debe seleccionar el estado de la compra.',
                'estado_compra.in' =>
                    'El estado de la compra debe ser registrada o recibida.',

                'observacion.string' =>
                    'La observación debe ser texto.',
                'observacion.max' =>
                    'La observación no puede superar los 255 caracteres.',

                'detalles.required' =>
                    'Debe agregar al menos un producto a la compra.',
                'detalles.array' =>
                    'El detalle de la compra no tiene un formato válido.',
                'detalles.min' =>
                    'Debe agregar al menos un producto a la compra.',
                'detalles.max' =>
                    'Una compra no puede contener más de 100 productos.',

                'detalles.*.id_producto.required' =>
                    'Debe seleccionar el producto del detalle.',
                'detalles.*.id_producto.integer' =>
                    'Uno de los productos seleccionados no es válido.',
                'detalles.*.id_producto.distinct' =>
                    'No puede repetir el mismo producto en la compra.',
                'detalles.*.id_producto.exists' =>
                    'Uno de los productos no existe o está inactivo.',

                'detalles.*.cantidad.required' =>
                    'Debe ingresar la cantidad del producto.',
                'detalles.*.cantidad.integer' =>
                    'La cantidad debe ser un número entero.',
                'detalles.*.cantidad.min' =>
                    'La cantidad debe ser mayor o igual a 1.',
                'detalles.*.cantidad.max' =>
                    'La cantidad del producto supera el máximo permitido.',

                'detalles.*.precio_compra.required' =>
                    'Debe ingresar el precio de compra.',
                'detalles.*.precio_compra.numeric' =>
                    'El precio de compra debe ser un número.',
                'detalles.*.precio_compra.min' =>
                    'El precio de compra no puede ser negativo.',
                'detalles.*.precio_compra.max' =>
                    'El precio de compra supera el máximo permitido.',
                'detalles.*.precio_compra.decimal' =>
                    'El precio de compra puede tener como máximo 2 decimales.',
            ]
        );

        $validator->after(
            function ($validator) use (
                $request,
                $proveedorRoleId
            ): void {
                $proveedorId = $request->input('id_proveedor');

                if ($proveedorId !== null) {
                    $esProveedorValido = $proveedorRoleId !== null
                        && Usuario::query()
                            ->whereKey($proveedorId)
                            ->where('state', 'a')
                            ->where('id_rol', $proveedorRoleId)
                            ->exists();

                    if (! $esProveedorValido) {
                        $validator->errors()->add(
                            'id_proveedor',
                            'El usuario seleccionado no tiene el rol de Proveedor.'
                        );
                    }
                }

                $detalles = $request->input('detalles');

                if (! is_array($detalles)) {
                    return;
                }

                $total = 0.0;

                foreach ($detalles as $detalle) {
                    if (! is_array($detalle)) {
                        continue;
                    }

                    $cantidad = $detalle['cantidad'] ?? null;
                    $precio = $detalle['precio_compra'] ?? null;

                    if (! is_numeric($cantidad) || ! is_numeric($precio)) {
                        continue;
                    }

                    $total += (float) $cantidad * (float) $precio;
                }

                if ($total > self::TOTAL_MAXIMO) {
                    $validator->errors()->add(
                        'detalles',
                        'El total de la compra supera el máximo permitido de Bs 99.999.999,99.'
                    );
                }
            }
        );

        $data = $validator->validate();

        $data['id_proveedor'] = isset($data['id_proveedor'])
            ? (int) $data['id_proveedor']
            : null;

        $data['observacion'] = $data['observacion'] ?? null;

        $data['detalles'] = array_map(
            static fn (array $detalle): array => [
                'id_producto' => (int) $detalle['id_producto'],
                'cantidad' => (int) $detalle['cantidad'],
                'precio_compra' => round(
                    (float) $detalle['precio_compra'],
                    2
                ),
            ],
            $data['detalles']
        );

        return $data;
    }

    private function guardarDetalles(
        Compra $compra,
        array $detalles,
        StockService $stockService
    ): float {
        $total = 0.0;

        foreach ($detalles as $detalle) {
            $cantidad = (int) $detalle['cantidad'];
            $precioCompra = round(
                (float) $detalle['precio_compra'],
                2
            );
            $subtotal = round($cantidad * $precioCompra, 2);
            $total = round($total + $subtotal, 2);

            DetalleCompra::query()->create([
                'id_compra' => $compra->id,
                'id_producto' => $detalle['id_producto'],
                'cantidad' => $cantidad,
                'precio_compra' => $precioCompra,
                'subtotal' => $subtotal,
                'state' => 'a',
            ]);

            $stockService->registrarMovimiento(
                (int) $detalle['id_producto'],
                'ENTRADA',
                $cantidad,
                "Entrada automática por compra #{$compra->id}",
                $compra->fecha_compra,
                'COMPRA',
                (int) $compra->id
            );
        }

        return $total;
    }

    private function normalizarEntrada(Request $request): void
    {
        $detalles = $request->input('detalles');

        if (is_array($detalles)) {
            $detalles = array_map(
                static function (mixed $detalle): mixed {
                    if (! is_array($detalle)) {
                        return $detalle;
                    }

                    return [
                        'id_producto' =>
                            $detalle['id_producto'] ?? null,
                        'cantidad' =>
                            $detalle['cantidad'] ?? null,
                        'precio_compra' =>
                            $detalle['precio_compra'] ?? null,
                    ];
                },
                $detalles
            );
        }

        $estado = $request->input('estado_compra');
        $observacion = $request->input('observacion');
        $proveedor = $request->input('id_proveedor');

        $request->merge([
            'id_proveedor' =>
                $proveedor === '' ? null : $proveedor,
            'estado_compra' => is_string($estado)
                ? mb_strtolower(trim($estado))
                : $estado,
            'observacion' => is_string($observacion)
                ? (trim($observacion) === ''
                    ? null
                    : trim($observacion))
                : $observacion,
            'detalles' => $detalles,
        ]);
    }

    private function obtenerRolProveedorId(): ?int
    {
        $id = Role::query()
            ->where('state', 'a')
            ->whereRaw('LOWER(nombre) = ?', ['proveedor'])
            ->value('id');

        return $id === null ? null : (int) $id;
    }
}
