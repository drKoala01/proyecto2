<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\DetallePedido;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\NotificacionSistemaService;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PedidoController extends Controller
{
    private const TOTAL_MAXIMO = 99999999.99;

    private const ESTADOS_PERMITIDOS = [
        'pendiente',
        'confirmado',
        'en preparacion',
        'enviado',
        'entregado',
        'cancelado',
        'anulado',
    ];

    public function index(Request $request): Response
    {
        $num = (new Contador())->contarModel(7);
        $usuario = $request->user();
        $usuario->loadMissing('rol');

        $esCliente = $this->esCliente($usuario);
        $clienteRoleId = $this->obtenerRolClienteId();

        /*
         * Un cliente solamente recibe su propio registro.
         * Los usuarios internos autorizados continúan recibiendo
         * el catálogo completo de clientes activos.
         */
        $clientes = $esCliente
            ? collect([$usuario])
            : (
                $clienteRoleId === null
                    ? collect()
                    : Usuario::query()
                        ->where('state', 'a')
                        ->where('id_rol', $clienteRoleId)
                        ->orderBy('nombre')
                        ->orderBy('apellido')
                        ->get()
            );

        $pedidos = Pedido::query()
            ->with([
                'cliente',
                'detalles' => fn ($query) => $query
                    ->where('state', 'a')
                    ->orderBy('id'),
                'detalles.producto',
                'pagos' => fn ($query) => $query
                    ->where('state', 'a')
                    ->orderBy('id'),
                'planPago.cuotas' => fn ($query) => $query
                    ->where('state', 'a')
                    ->orderBy('numero_cuota'),
                'entregas' => fn ($query) => $query
                    ->where('state', 'a')
                    ->orderByDesc('id'),
            ])
            ->where('state', 'a')
            ->when(
                $esCliente,
                fn ($query) => $query->where(
                    'id_cliente',
                    (int) $usuario->id
                )
            )
            ->orderByDesc('id')
            ->get();

        return Inertia::render('Pedido/Index', [
            'pedidos' => $pedidos,
            'clientes' => $clientes,
            'productos' => Producto::query()
                ->where('state', 'a')
                ->orderBy('nombre')
                ->get(),
            'esCliente' => $esCliente,
            'clienteActual' => $esCliente
                ? [
                    'id' => (int) $usuario->id,
                    'nombre' => $usuario->nombre,
                    'apellido' => $usuario->apellido,
                    'email' => $usuario->email,
                ]
                : null,
            'num' => $num,
        ]);
    }

    public function store(
        Request $request,
        StockService $stockService,
        NotificacionSistemaService $notificacionService
    ): RedirectResponse {
        /*
         * Esta normalización ocurre antes de validar para que un cliente
         * no pueda falsificar id_cliente, estado ni precio desde DevTools.
         */
        $this->forzarDatosPedidoCliente($request);

        $data = $this->validarPedido($request);
        $actor = $request->user();

        DB::transaction(function () use (
            $data,
            $stockService,
            $notificacionService,
            $actor
        ): void {
            $pedido = Pedido::query()->create([
                'fecha_pedido' => $data['fecha_pedido'],
                'id_cliente' => $data['id_cliente'],
                'total' => 0,
                'estado_pedido' => $data['estado_pedido'],
                'observacion' => $data['observacion'],
                'state' => 'a',
            ]);

            $total = $this->guardarDetalles(
                $pedido,
                $data['detalles'],
                $stockService
            );

            $pedido->update(['total' => $total]);
            $pedido->refresh();

            $notificacionService->notificarPedidoCreado(
                $pedido,
                $actor
            );
        }, 3);

        return to_route('pedido.index')->with(
            'success',
            'Pedido agregado exitosamente. El stock fue actualizado.'
        );
    }

    public function update(
        Request $request,
        int $id,
        StockService $stockService
    ): RedirectResponse {
        if ($this->esCliente($request->user())) {
            abort(
                403,
                'Los clientes no pueden modificar pedidos registrados.'
            );
        }

        $data = $this->validarPedido($request);

        DB::transaction(
            function () use ($data, $id, $stockService): void {
                $pedido = Pedido::query()
                    ->where('state', 'a')
                    ->lockForUpdate()
                    ->findOrFail($id);

                $this->asegurarPedidoEditable($pedido);

                $stockService->desactivarMovimientosOrigen(
                    'PEDIDO',
                    (int) $pedido->id
                );

                DetallePedido::query()
                    ->where('id_pedido', $pedido->id)
                    ->where('state', 'a')
                    ->update(['state' => 'i']);

                $pedido->update([
                    'fecha_pedido' => $data['fecha_pedido'],
                    'id_cliente' => $data['id_cliente'],
                    'estado_pedido' => $data['estado_pedido'],
                    'observacion' => $data['observacion'],
                ]);

                $total = $this->guardarDetalles(
                    $pedido,
                    $data['detalles'],
                    $stockService
                );

                $pedido->update(['total' => $total]);
            },
            3
        );

        return to_route('pedido.index')->with(
            'success',
            'Pedido actualizado exitosamente. El stock fue recalculado.'
        );
    }

    public function destroy(
        Request $request,
        int $id,
        StockService $stockService
    ): RedirectResponse {
        if ($this->esCliente($request->user())) {
            abort(
                403,
                'Los clientes no pueden eliminar pedidos registrados.'
            );
        }

        DB::transaction(function () use ($id, $stockService): void {
            $pedido = Pedido::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            $this->asegurarPedidoEliminable($pedido);

            $stockService->desactivarMovimientosOrigen(
                'PEDIDO',
                (int) $pedido->id
            );

            DetallePedido::query()
                ->where('id_pedido', $pedido->id)
                ->where('state', 'a')
                ->update(['state' => 'i']);

            $pedido->update(['state' => 'i']);
        }, 3);

        return to_route('pedido.index')->with(
            'success',
            'Pedido eliminado exitosamente. El stock fue recalculado.'
        );
    }

    private function validarPedido(Request $request): array
    {
        $this->normalizarEntrada($request);

        $clienteRoleId = $this->obtenerRolClienteId();

        $validator = Validator::make(
            $request->all(),
            [
                'fecha_pedido' => [
                    'bail',
                    'required',
                    'date_format:Y-m-d',
                    'before_or_equal:today',
                ],
                'id_cliente' => [
                    'nullable',
                    'integer',
                    Rule::exists('users', 'id')
                        ->where(
                            fn ($query) => $query->where('state', 'a')
                        ),
                ],
                'estado_pedido' => [
                    'bail',
                    'required',
                    'string',
                    Rule::in(self::ESTADOS_PERMITIDOS),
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
                        ->where(
                            fn ($query) => $query->where('state', 'a')
                        ),
                ],
                'detalles.*.cantidad' => [
                    'bail',
                    'required',
                    'integer',
                    'min:1',
                    'max:1000000',
                ],
                'detalles.*.precio_venta' => [
                    'bail',
                    'required',
                    'numeric',
                    'min:0',
                    'max:99999999.99',
                    'decimal:0,2',
                ],
            ],
            [
                'fecha_pedido.required' =>
                    'Debe ingresar la fecha del pedido.',
                'fecha_pedido.date_format' =>
                    'La fecha del pedido no tiene un formato válido.',
                'fecha_pedido.before_or_equal' =>
                    'La fecha del pedido no puede ser posterior a hoy.',

                'id_cliente.integer' =>
                    'El cliente seleccionado no es válido.',
                'id_cliente.exists' =>
                    'El cliente seleccionado no existe o está inactivo.',

                'estado_pedido.required' =>
                    'Debe seleccionar el estado del pedido.',
                'estado_pedido.in' =>
                    'El estado seleccionado no es válido.',

                'observacion.string' =>
                    'La observación debe ser texto.',
                'observacion.max' =>
                    'La observación no puede superar los 255 caracteres.',

                'detalles.required' =>
                    'Debe agregar al menos un producto al pedido.',
                'detalles.array' =>
                    'El detalle del pedido no tiene un formato válido.',
                'detalles.min' =>
                    'Debe agregar al menos un producto al pedido.',
                'detalles.max' =>
                    'Un pedido no puede contener más de 100 productos.',

                'detalles.*.id_producto.required' =>
                    'Debe seleccionar el producto del detalle.',
                'detalles.*.id_producto.integer' =>
                    'Uno de los productos seleccionados no es válido.',
                'detalles.*.id_producto.distinct' =>
                    'No puede repetir el mismo producto en el pedido.',
                'detalles.*.id_producto.exists' =>
                    'Uno de los productos no existe o está inactivo.',

                'detalles.*.cantidad.required' =>
                    'Debe ingresar la cantidad del producto.',
                'detalles.*.cantidad.integer' =>
                    'La cantidad debe ser un número entero.',
                'detalles.*.cantidad.min' =>
                    'La cantidad debe ser mayor o igual a 1.',
                'detalles.*.cantidad.max' =>
                    'La cantidad supera el máximo permitido.',

                'detalles.*.precio_venta.required' =>
                    'Debe ingresar el precio de venta.',
                'detalles.*.precio_venta.numeric' =>
                    'El precio de venta debe ser un número.',
                'detalles.*.precio_venta.min' =>
                    'El precio de venta no puede ser negativo.',
                'detalles.*.precio_venta.max' =>
                    'El precio de venta supera el máximo permitido.',
                'detalles.*.precio_venta.decimal' =>
                    'El precio de venta puede tener como máximo 2 decimales.',
            ]
        );

        $validator->after(
            function ($validator) use (
                $request,
                $clienteRoleId
            ): void {
                $clienteId = $request->input('id_cliente');

                if ($clienteId !== null) {
                    $esClienteValido = $clienteRoleId !== null
                        && Usuario::query()
                            ->whereKey($clienteId)
                            ->where('state', 'a')
                            ->where('id_rol', $clienteRoleId)
                            ->exists();

                    if (! $esClienteValido) {
                        $validator->errors()->add(
                            'id_cliente',
                            'El usuario seleccionado no tiene el rol de Cliente.'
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
                    $precio = $detalle['precio_venta'] ?? null;

                    if (! is_numeric($cantidad) || ! is_numeric($precio)) {
                        continue;
                    }

                    $total += (float) $cantidad * (float) $precio;
                }

                if ($total <= 0) {
                    $validator->errors()->add(
                        'detalles',
                        'El total del pedido debe ser mayor a cero.'
                    );
                }

                if ($total > self::TOTAL_MAXIMO) {
                    $validator->errors()->add(
                        'detalles',
                        'El total del pedido supera el máximo permitido de Bs 99.999.999,99.'
                    );
                }
            }
        );

        $data = $validator->validate();

        $data['id_cliente'] = isset($data['id_cliente'])
            ? (int) $data['id_cliente']
            : null;

        $data['observacion'] = $data['observacion'] ?? null;

        $data['detalles'] = array_map(
            static fn (array $detalle): array => [
                'id_producto' => (int) $detalle['id_producto'],
                'cantidad' => (int) $detalle['cantidad'],
                'precio_venta' => round(
                    (float) $detalle['precio_venta'],
                    2
                ),
            ],
            $data['detalles']
        );

        return $data;
    }

    private function guardarDetalles(
        Pedido $pedido,
        array $detalles,
        StockService $stockService
    ): float {
        $total = 0.0;
        $descuentaStock = $this->pedidoDescuentaStock(
            $pedido->estado_pedido
        );

        foreach ($detalles as $detalle) {
            $cantidad = (int) $detalle['cantidad'];
            $precioVenta = round(
                (float) $detalle['precio_venta'],
                2
            );
            $subtotal = round($cantidad * $precioVenta, 2);
            $total = round($total + $subtotal, 2);

            DetallePedido::query()->create([
                'id_pedido' => $pedido->id,
                'id_producto' => $detalle['id_producto'],
                'cantidad' => $cantidad,
                'precio_venta' => $precioVenta,
                'subtotal' => $subtotal,
                'state' => 'a',
            ]);

            if ($descuentaStock) {
                $stockService->registrarMovimiento(
                    (int) $detalle['id_producto'],
                    'SALIDA',
                    $cantidad,
                    "Salida automática por pedido #{$pedido->id}",
                    $pedido->fecha_pedido,
                    'PEDIDO',
                    (int) $pedido->id
                );
            }
        }

        return $total;
    }

    private function asegurarPedidoEditable(Pedido $pedido): void
    {
        if (
            $pedido->pagos()
                ->where('state', 'a')
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'pedido' =>
                    'No se puede modificar un pedido que tiene pagos registrados.',
            ]);
        }

        if (
            $pedido->planPago()
                ->where('state', 'a')
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'pedido' =>
                    'No se puede modificar un pedido que tiene un plan de pago activo.',
            ]);
        }

        if (
            $pedido->entregas()
                ->where('state', 'a')
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'pedido' =>
                    'No se puede modificar un pedido que tiene una entrega activa.',
            ]);
        }

        if (! empty($pedido->pagofacil_transaction_id)) {
            throw ValidationException::withMessages([
                'pedido' =>
                    'No se puede modificar un pedido con una transacción QR asociada.',
            ]);
        }
    }

    private function asegurarPedidoEliminable(Pedido $pedido): void
    {
        try {
            $this->asegurarPedidoEditable($pedido);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'pedido' =>
                    'No se puede eliminar el pedido porque tiene pagos, un plan, una entrega o una transacción asociada.',
            ]);
        }
    }

    private function pedidoDescuentaStock(?string $estado): bool
    {
        return ! in_array(
            mb_strtolower(trim((string) $estado)),
            ['cancelado', 'anulado'],
            true
        );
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
                        'precio_venta' =>
                            $detalle['precio_venta'] ?? null,
                    ];
                },
                $detalles
            );
        }

        $cliente = $request->input('id_cliente');
        $estado = $request->input('estado_pedido');
        $observacion = $request->input('observacion');

        $estadoNormalizado = is_string($estado)
            ? mb_strtolower(trim($estado))
            : $estado;

        if ($estadoNormalizado === 'en preparación') {
            $estadoNormalizado = 'en preparacion';
        }

        $request->merge([
            'id_cliente' => $cliente === '' ? null : $cliente,
            'estado_pedido' => $estadoNormalizado,
            'observacion' => is_string($observacion)
                ? (
                    trim($observacion) === ''
                        ? null
                        : trim($observacion)
                )
                : $observacion,
            'detalles' => $detalles,
        ]);
    }

    private function esCliente($usuario): bool
    {
        if ($usuario === null || $usuario->state !== 'a') {
            return false;
        }

        $usuario->loadMissing('rol');

        return mb_strtolower(
            trim((string) $usuario->rol?->nombre)
        ) === 'cliente';
    }

    /**
     * Fuerza las reglas de autoservicio del rol Cliente.
     *
     * - El pedido siempre pertenece al usuario autenticado.
     * - El estado inicial siempre es pendiente.
     * - El precio se obtiene del catálogo activo y no del navegador.
     */
    private function forzarDatosPedidoCliente(Request $request): void
    {
        $usuario = $request->user();

        if (! $this->esCliente($usuario)) {
            return;
        }

        $detalles = $request->input('detalles');

        if (is_array($detalles)) {
            $productoIds = collect($detalles)
                ->filter(fn ($detalle) => is_array($detalle))
                ->pluck('id_producto')
                ->filter(fn ($id) => is_numeric($id))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            $precios = Producto::query()
                ->where('state', 'a')
                ->whereIn('id', $productoIds)
                ->pluck('precio_venta', 'id');

            $detalles = array_map(
                static function (mixed $detalle) use ($precios): mixed {
                    if (! is_array($detalle)) {
                        return $detalle;
                    }

                    $productoId = isset($detalle['id_producto'])
                        && is_numeric($detalle['id_producto'])
                            ? (int) $detalle['id_producto']
                            : null;

                    return [
                        'id_producto' => $productoId,
                        'cantidad' => $detalle['cantidad'] ?? null,
                        'precio_venta' => $productoId !== null
                            && $precios->has($productoId)
                                ? round(
                                    (float) $precios->get($productoId),
                                    2
                                )
                                : null,
                    ];
                },
                $detalles
            );
        }

        $request->merge([
            'id_cliente' => (int) $usuario->id,
            'estado_pedido' => 'pendiente',
            'detalles' => $detalles,
        ]);
    }

    private function obtenerRolClienteId(): ?int
    {
        $id = Role::query()
            ->where('state', 'a')
            ->whereRaw('LOWER(nombre) = ?', ['cliente'])
            ->value('id');

        return $id === null ? null : (int) $id;
    }
}
