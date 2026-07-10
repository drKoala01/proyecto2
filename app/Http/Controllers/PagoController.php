<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Pago;
use App\Models\Pedido;
use App\Services\PlanPagoService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PagoController extends Controller
{
    private const MONTO_MAXIMO = 99999999.99;

    private const METODOS_MANUALES = [
        'efectivo',
        'transferencia',
        'tarjeta',
    ];

    public function __construct(
        protected PlanPagoService $planPagoService
    ) {
    }

    public function index(): Response
    {
        $num = (new Contador())->contarModel(10);

        return Inertia::render('Pago/Index', [
            'pagos' => Pago::query()
                ->with(['pedido', 'cuota'])
                ->where('state', 'a')
                ->orderByDesc('id')
                ->get(),
            'pedidos' => Pedido::query()
                ->where('state', 'a')
                ->orderByDesc('id')
                ->get(),
            'num' => $num,
        ]);
    }

    public function store(
        Request $request,
        ?int $pedidoId = null
    ): RedirectResponse {
        $data = $this->validarPago($request, false);

        $pedidoIdResuelto = $pedidoId
            ?: ($data['id_pedido'] ?? null);

        if (! $pedidoIdResuelto) {
            throw ValidationException::withMessages([
                'id_pedido' => 'Debe seleccionar un pedido.',
            ]);
        }

        if (! in_array(
            $data['tipo_pago'],
            self::METODOS_MANUALES,
            true
        )) {
            throw ValidationException::withMessages([
                'tipo_pago' =>
                    'Los pagos QR deben generarse desde la opción QR PagoFácil.',
            ]);
        }

        DB::transaction(function () use (
            $data,
            $pedidoIdResuelto
        ): void {
            $pedido = Pedido::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($pedidoIdResuelto);

            $fechaPago = $data['fecha_pago']
                ?? now()->toDateString();

            $this->validarPedidoParaPago(
                $pedido,
                $fechaPago
            );

            $totalPagado = (float) Pago::query()
                ->where('id_pedido', $pedido->id)
                ->whereNull('id_cuota')
                ->where('state', 'a')
                ->where('estado_pago', 'pagado')
                ->sum('monto');

            $saldoPendiente = round(
                max(0, (float) $pedido->total - $totalPagado),
                2
            );

            $monto = round((float) $data['monto'], 2);

            if ($saldoPendiente <= 0) {
                throw ValidationException::withMessages([
                    'monto' =>
                        'El pedido ya se encuentra completamente pagado.',
                ]);
            }

            if ($monto > $saldoPendiente) {
                throw ValidationException::withMessages([
                    'monto' =>
                        'El monto no puede superar el saldo pendiente de Bs '
                        . number_format($saldoPendiente, 2, '.', '')
                        . '.',
                ]);
            }

            Pago::query()->create([
                'id_pedido' => $pedido->id,
                'id_cuota' => null,
                'fecha_pago' => $fechaPago,
                'monto' => $monto,
                'tipo_pago' => $data['tipo_pago'],
                'estado_pago' => 'pagado',
                'observacion' => $data['observacion'],
                'state' => 'a',
            ]);

            $this->actualizarEstadoPedido(
                (int) $pedido->id
            );
        }, 3);

        return to_route('pedido.index')->with(
            'success',
            'Pago registrado correctamente.'
        );
    }

    public function update(
        Request $request,
        int $id
    ): RedirectResponse {
        $data = $this->validarPago($request, true);

        DB::transaction(function () use ($data, $id): void {
            $pago = Pago::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            if ($pago->id_cuota) {
                throw ValidationException::withMessages([
                    'pago' =>
                        'Los pagos de cuotas no se editan desde este módulo. Anule el pago y vuelva a registrarlo.',
                ]);
            }

            if (
                mb_strtolower((string) $pago->tipo_pago) === 'qr'
            ) {
                throw ValidationException::withMessages([
                    'pago' =>
                        'Los pagos QR confirmados por la pasarela no pueden editarse manualmente.',
                ]);
            }

            $pedidoAnteriorId = (int) $pago->id_pedido;
            $pedidoNuevoId = (int) (
                $data['id_pedido']
                ?? $pedidoAnteriorId
            );

            $pedidos = $this->bloquearPedidos([
                $pedidoAnteriorId,
                $pedidoNuevoId,
            ]);

            /** @var Pedido|null $pedidoNuevo */
            $pedidoNuevo = $pedidos->get($pedidoNuevoId);

            if (! $pedidoNuevo) {
                throw ValidationException::withMessages([
                    'id_pedido' =>
                        'El pedido seleccionado no existe o está inactivo.',
                ]);
            }

            $this->validarPedidoParaPago(
                $pedidoNuevo,
                $data['fecha_pago']
            );

            $pagadoSinActual = (float) Pago::query()
                ->where('id_pedido', $pedidoNuevo->id)
                ->whereNull('id_cuota')
                ->where('state', 'a')
                ->where('estado_pago', 'pagado')
                ->where('id', '!=', $pago->id)
                ->sum('monto');

            $saldoDisponible = round(
                max(
                    0,
                    (float) $pedidoNuevo->total
                    - $pagadoSinActual
                ),
                2
            );

            $monto = round((float) $data['monto'], 2);

            if (
                $data['estado_pago'] === 'pagado'
                && $monto > $saldoDisponible
            ) {
                throw ValidationException::withMessages([
                    'monto' =>
                        'El monto no puede superar el saldo disponible de Bs '
                        . number_format($saldoDisponible, 2, '.', '')
                        . '.',
                ]);
            }

            $pago->update([
                'id_pedido' => $pedidoNuevo->id,
                'fecha_pago' => $data['fecha_pago'],
                'monto' => $monto,
                'tipo_pago' => $data['tipo_pago'],
                'estado_pago' => $data['estado_pago'],
                'observacion' => $data['observacion'],
            ]);

            $this->actualizarEstadoPedido($pedidoAnteriorId);

            if ($pedidoNuevoId !== $pedidoAnteriorId) {
                $this->actualizarEstadoPedido($pedidoNuevoId);
            }
        }, 3);

        return to_route('pago.index')->with(
            'success',
            'Pago actualizado exitosamente.'
        );
    }

    public function destroy(int $id): RedirectResponse
    {
        $pago = Pago::query()
            ->where('state', 'a')
            ->findOrFail($id);

        if ($pago->id_cuota) {
            $this->planPagoService->anularPagoCuota(
                (int) $pago->id
            );

            return to_route('pago.index')->with(
                'success',
                'Pago de cuota anulado y plan recalculado correctamente.'
            );
        }

        DB::transaction(function () use ($id): void {
            $pago = Pago::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            $pedidoId = (int) $pago->id_pedido;

            Pedido::query()
                ->whereKey($pedidoId)
                ->where('state', 'a')
                ->lockForUpdate()
                ->first();

            $pago->update(['state' => 'i']);

            $this->actualizarEstadoPedido($pedidoId);
        }, 3);

        return to_route('pago.index')->with(
            'success',
            'Pago anulado exitosamente.'
        );
    }

    public function actualizarEstadoPedido(
        ?int $pedidoId
    ): void {
        if (! $pedidoId) {
            return;
        }

        $pedido = Pedido::query()
            ->where('state', 'a')
            ->find($pedidoId);

        if (! $pedido) {
            return;
        }

        if (
            $pedido->planPago()
                ->where('state', 'a')
                ->exists()
        ) {
            $planId = $pedido->planPago()
                ->where('state', 'a')
                ->value('id');

            if ($planId !== null) {
                $this->planPagoService->sincronizarPlan(
                    (int) $planId
                );
            }

            return;
        }

        $totalPagado = (float) Pago::query()
            ->where('id_pedido', $pedidoId)
            ->whereNull('id_cuota')
            ->where('state', 'a')
            ->where('estado_pago', 'pagado')
            ->sum('monto');

        $totalPedido = round(
            (float) $pedido->total,
            2
        );
        $totalPagado = round($totalPagado, 2);

        if (
            $totalPedido > 0
            && $totalPagado >= $totalPedido
        ) {
            $pedido->update([
                'estado_pedido' => 'pagado',
            ]);

            return;
        }

        if ($totalPagado > 0) {
            $pedido->update([
                'estado_pedido' => 'pago parcial',
            ]);

            return;
        }

        if (
            in_array(
                mb_strtolower(
                    (string) $pedido->estado_pedido
                ),
                ['pagado', 'pago parcial'],
                true
            )
        ) {
            $pedido->update([
                'estado_pedido' => 'pendiente',
            ]);
        }
    }

    private function validarPago(
        Request $request,
        bool $esActualizacion
    ): array {
        $this->normalizarEntrada($request);

        $reglasEstado = $esActualizacion
            ? [
                'bail',
                'required',
                'string',
                Rule::in(['pagado', 'pendiente']),
            ]
            : [
                'nullable',
                'string',
                Rule::in(['pagado']),
            ];

        $validator = Validator::make(
            $request->all(),
            [
                'id_pedido' => [
                    'nullable',
                    'integer',
                    Rule::exists('pedidos', 'id')
                        ->where(
                            fn ($query) => $query->where('state', 'a')
                        ),
                ],
                'fecha_pago' => [
                    $esActualizacion ? 'required' : 'nullable',
                    'date_format:Y-m-d',
                    'before_or_equal:today',
                ],
                'monto' => [
                    'bail',
                    'required',
                    'numeric',
                    'min:0.01',
                    'max:' . self::MONTO_MAXIMO,
                    'decimal:0,2',
                ],
                'tipo_pago' => [
                    'bail',
                    'required',
                    'string',
                    Rule::in([
                        'efectivo',
                        'transferencia',
                        'tarjeta',
                        'qr',
                    ]),
                ],
                'estado_pago' => $reglasEstado,
                'observacion' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
            ],
            [
                'id_pedido.integer' =>
                    'El pedido seleccionado no es válido.',
                'id_pedido.exists' =>
                    'El pedido seleccionado no existe o está inactivo.',

                'fecha_pago.required' =>
                    'Debe ingresar la fecha del pago.',
                'fecha_pago.date_format' =>
                    'La fecha del pago no tiene un formato válido.',
                'fecha_pago.before_or_equal' =>
                    'La fecha del pago no puede ser posterior a hoy.',

                'monto.required' =>
                    'Debe ingresar el monto del pago.',
                'monto.numeric' =>
                    'El monto del pago debe ser un número.',
                'monto.min' =>
                    'El monto del pago debe ser mayor a cero.',
                'monto.max' =>
                    'El monto del pago supera el máximo permitido.',
                'monto.decimal' =>
                    'El monto del pago puede tener como máximo 2 decimales.',

                'tipo_pago.required' =>
                    'Debe seleccionar el método de pago.',
                'tipo_pago.in' =>
                    'El método de pago seleccionado no es válido.',

                'estado_pago.required' =>
                    'Debe seleccionar el estado del pago.',
                'estado_pago.in' =>
                    'El estado del pago seleccionado no es válido.',

                'observacion.string' =>
                    'La observación debe ser texto.',
                'observacion.max' =>
                    'La observación no puede superar los 255 caracteres.',
            ]
        );

        $data = $validator->validate();

        $data['id_pedido'] = isset($data['id_pedido'])
            ? (int) $data['id_pedido']
            : null;

        $data['fecha_pago'] = $data['fecha_pago'] ?? null;
        $data['monto'] = round((float) $data['monto'], 2);
        $data['estado_pago'] = $esActualizacion
            ? $data['estado_pago']
            : 'pagado';
        $data['observacion'] = $data['observacion'] ?? null;

        return $data;
    }

    private function validarPedidoParaPago(
        Pedido $pedido,
        string $fechaPago
    ): void {
        $estadoPedido = mb_strtolower(
            trim((string) $pedido->estado_pedido)
        );

        if (
            in_array(
                $estadoPedido,
                ['cancelado', 'anulado'],
                true
            )
        ) {
            throw ValidationException::withMessages([
                'id_pedido' =>
                    'No se puede registrar un pago para un pedido cancelado o anulado.',
            ]);
        }

        if ((float) $pedido->total <= 0) {
            throw ValidationException::withMessages([
                'monto' =>
                    'El pedido debe tener un total mayor a cero para registrar pagos.',
            ]);
        }

        if (
            $pedido->planPago()
                ->where('state', 'a')
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'monto' =>
                    'Este pedido tiene un plan activo. Registre el pago desde una cuota.',
            ]);
        }

        if (
            Carbon::parse($fechaPago)->lt(
                Carbon::parse($pedido->fecha_pedido)
            )
        ) {
            throw ValidationException::withMessages([
                'fecha_pago' =>
                    'La fecha del pago no puede ser anterior a la fecha del pedido.',
            ]);
        }
    }

    private function bloquearPedidos(array $ids): Collection
    {
        return Pedido::query()
            ->whereIn(
                'id',
                collect($ids)
                    ->filter()
                    ->unique()
                    ->sort()
                    ->values()
                    ->all()
            )
            ->where('state', 'a')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    private function normalizarEntrada(Request $request): void
    {
        $pedido = $request->input('id_pedido');
        $tipoPago = $request->input('tipo_pago');
        $estadoPago = $request->input('estado_pago');
        $observacion = $request->input('observacion');

        $request->merge([
            'id_pedido' => $pedido === '' ? null : $pedido,
            'tipo_pago' => is_string($tipoPago)
                ? mb_strtolower(trim($tipoPago))
                : $tipoPago,
            'estado_pago' => is_string($estadoPago)
                ? mb_strtolower(trim($estadoPago))
                : $estadoPago,
            'observacion' => is_string($observacion)
                ? (
                    trim($observacion) === ''
                        ? null
                        : trim($observacion)
                )
                : $observacion,
        ]);
    }
}
