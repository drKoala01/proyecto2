<?php

namespace App\Http\Controllers;

use App\Models\Cuota;
use App\Models\Pago;
use App\Models\PagoFacilTransaccion;
use App\Models\Pedido;
use App\Models\PlanPago;
use App\Services\PlanPagoService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class PagoFacilWebHookController extends Controller
{
    private const TOLERANCIA_MONTO = 0.01;

    public function __construct(
        protected PlanPagoService $planPagoService
    ) {
    }

    public function callback(Request $request): JsonResponse
    {
        if (! $this->tokenValido($request)) {
            Log::warning(
                'Webhook PagoFácil rechazado por token inválido.',
                ['ip' => $request->ip()]
            );

            return response()->json([
                'error' => 1,
                'status' => 0,
                'message' => 'Webhook no autorizado.',
            ], 401);
        }

        $data = $request->all();

        $paymentNumber = $this->extraerCadena(
            $data,
            [
                'PedidoID',
                'pedidoID',
                'pedidoId',
                'paymentNumber',
                'PaymentNumber',
                'values.paymentNumber',
                'data.paymentNumber',
            ]
        );

        $estado = $this->extraerEntero(
            $data,
            [
                'Estado',
                'estado',
                'status',
                'Status',
                'values.status',
                'data.status',
            ]
        );

        $transactionId = $this->extraerCadena(
            $data,
            [
                'TransactionId',
                'transactionId',
                'Transaccion',
                'values.transactionId',
                'data.transactionId',
            ]
        );

        $montoReportado = $this->extraerMonto(
            $data,
            [
                'Monto',
                'monto',
                'amount',
                'Amount',
                'paymentAmount',
                'total',
                'Total',
                'values.amount',
                'data.amount',
            ]
        );

        Log::info(
            'Webhook PagoFácil recibido.',
            [
                'payment_number' => $paymentNumber,
                'estado' => $estado,
                'transaction_id' => $transactionId,
                'monto_reportado' => $montoReportado,
                'ip' => $request->ip(),
            ]
        );

        if ($paymentNumber === null) {
            return response()->json([
                'error' => 1,
                'status' => 0,
                'message' =>
                    'No se recibió el identificador de pago.',
            ], 422);
        }

        if ($estado === null) {
            return response()->json([
                'error' => 1,
                'status' => 0,
                'message' =>
                    'No se recibió el estado de la transacción.',
            ], 422);
        }

        try {
            $resultado = DB::transaction(
                function () use (
                    $paymentNumber,
                    $estado,
                    $transactionId,
                    $montoReportado,
                    $data
                ): array {
                    $transaccion = PagoFacilTransaccion::query()
                        ->where('payment_number', $paymentNumber)
                        ->where('state', 'a')
                        ->lockForUpdate()
                        ->first();

                    if (! $transaccion) {
                        throw ValidationException::withMessages([
                            'payment_number' =>
                                'La transacción local no existe.',
                        ]);
                    }

                    if (
                        in_array(
                            $transaccion->estado,
                            ['pagado', 'pagado_academico'],
                            true
                        )
                    ) {
                        return [
                            'message' =>
                                'La notificación ya fue procesada anteriormente.',
                            'idempotente' => true,
        'values' => true,
                        ];
                    }

                    $this->validarTransactionId(
                        $transaccion,
                        $transactionId
                    );

                    $this->validarMonto(
                        $transaccion,
                        $montoReportado
                    );

                    $payloadAuditable = [
                        'payment_number' => $paymentNumber,
                        'estado' => $estado,
                        'transaction_id' => $transactionId,
                        'monto_reportado' => $montoReportado,
                    ];

                    $estadoPagado = (int) config(
                        'services.pagofacil.paid_status',
                        2
                    );

                    if ($estado !== $estadoPagado) {
                        $transaccion->update([
                            'transaction_id' =>
                                $transactionId
                                ?? $transaccion->transaction_id,
                            'monto_reportado' =>
                                $montoReportado,
                            'estado' => 'notificado',
                            'callback_payload' =>
                                $payloadAuditable,
                        ]);

                        return [
                            'message' =>
                                "Notificación recibida con estado {$estado}; no se registró el pago.",
                            'idempotente' => false,
        'values' => true,
                        ];
                    }

                    if ($transaccion->id_cuota !== null) {
                        $this->registrarPagoCuota(
                            $transaccion,
                            $transactionId
                        );
                    } else {
                        $this->registrarPagoPedido(
                            $transaccion,
                            $transactionId
                        );
                    }

                    $transaccion->update([
                        'transaction_id' =>
                            $transactionId
                            ?? $transaccion->transaction_id,
                        'monto_reportado' =>
                            $montoReportado,
                        'estado' =>
                            $transaccion->modo === 'academico'
                                ? 'pagado_academico'
                                : 'pagado',
                        'confirmado_at' => now(),
                        'callback_payload' =>
                            $payloadAuditable,
                    ]);

                    return [
                        'message' =>
                            $transaccion->modo === 'academico'
                                ? 'Transacción académica confirmada por Bs 0,01. El monto comercial fue aplicado al pedido o cuota.'
                                : 'Pago confirmado y registrado correctamente.',
                        'idempotente' => false,
        'values' => true,
                    ];
                },
                3
            );
        } catch (ValidationException $exception) {
            $mensaje = collect($exception->errors())
                ->flatten()
                ->first()
                ?? 'La notificación no pudo validarse.';

            Log::warning(
                'Webhook PagoFácil rechazado.',
                [
                    'payment_number' => $paymentNumber,
                    'message' => $mensaje,
                ]
            );

            return response()->json([
                'error' => 1,
                'status' => 0,
                'message' => $mensaje,
            ], 422);
        } catch (QueryException $exception) {
            Log::error(
                'Error de base de datos al procesar PagoFácil.',
                [
                    'payment_number' => $paymentNumber,
                    'code' => $exception->getCode(),
                ]
            );

            return response()->json([
                'error' => 1,
                'status' => 0,
                'message' =>
                    'No fue posible registrar la transacción.',
            ], 409);
        } catch (Throwable $exception) {
            Log::error(
                'Error inesperado en webhook PagoFácil.',
                [
                    'payment_number' => $paymentNumber,
                    'exception' => $exception->getMessage(),
                ]
            );

            return response()->json([
                'error' => 1,
                'status' => 0,
                'message' =>
                    'Error interno al procesar la notificación.',
            ], 500);
        }

        return response()->json([
            'error' => 0,
            'status' => 1,
            'message' => $resultado['message'],
            'idempotente' => $resultado['idempotente'],
        'values' => true,
        ]);
    }

    private function registrarPagoPedido(
        PagoFacilTransaccion $transaccion,
        ?string $transactionId
    ): void {
        $pagoExistente = Pago::query()
            ->where(
                'id_pagofacil_transaccion',
                $transaccion->id
            )
            ->where('state', 'a')
            ->first();

        if ($pagoExistente) {
            return;
        }

        $pedido = Pedido::query()
            ->whereKey($transaccion->id_pedido)
            ->where('state', 'a')
            ->lockForUpdate()
            ->first();

        if (! $pedido) {
            throw ValidationException::withMessages([
                'pedido' =>
                    'El pedido asociado ya no está activo.',
            ]);
        }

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
                'pedido' =>
                    'El pedido está cancelado o anulado.',
            ]);
        }

        if (
            $pedido->planPago()
                ->where('state', 'a')
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'pedido' =>
                    'El pedido tiene un plan activo; debe pagarse una cuota.',
            ]);
        }

        $totalPagado = (float) Pago::query()
            ->where('id_pedido', $pedido->id)
            ->whereNull('id_cuota')
            ->where('state', 'a')
            ->where('estado_pago', 'pagado')
            ->sum('monto');

        $saldoActual = round(
            max(0, (float) $pedido->total - $totalPagado),
            2
        );

        $monto = round(
            (float) $transaccion->monto_objetivo,
            2
        );

        if (
            abs($saldoActual - $monto)
            > self::TOLERANCIA_MONTO
        ) {
            throw ValidationException::withMessages([
                'monto' =>
                    'El saldo del pedido cambió después de generar el QR. Genere un nuevo QR.',
            ]);
        }

        Pago::query()->create([
            'id_pedido' => $pedido->id,
            'id_cuota' => null,
            'id_pagofacil_transaccion' =>
                $transaccion->id,
            'fecha_pago' => now()->toDateString(),
            'monto' => $monto,
            'tipo_pago' => 'qr',
            'estado_pago' => 'pagado',
            'observacion' =>
                (
                    $transaccion->modo === 'academico'
                        ? 'PagoFácil académico: cobro real Bs '
                            . number_format(
                                (float) $transaccion->monto_solicitado,
                                2,
                                '.',
                                ''
                            )
                            . ' | monto comercial aplicado Bs '
                            . number_format($monto, 2, '.', '')
                        : 'PagoFácil'
                )
                . ' | '
                . $transaccion->payment_number
                . (
                    $transactionId
                        ? " | Transacción {$transactionId}"
                        : ''
                ),
            'state' => 'a',
        ]);

        $nuevoTotalPagado = round(
            $totalPagado + $monto,
            2
        );

        $pedido->update([
            'estado_pedido' =>
                $nuevoTotalPagado
                    >= round((float) $pedido->total, 2)
                    ? 'pagado'
                    : 'pago parcial',
            'pagofacil_transaction_id' =>
                $transactionId
                ?? $pedido->pagofacil_transaction_id,
        ]);
    }

    private function registrarPagoCuota(
        PagoFacilTransaccion $transaccion,
        ?string $transactionId
    ): void {
        $pagoExistente = Pago::query()
            ->where(
                'id_pagofacil_transaccion',
                $transaccion->id
            )
            ->where('state', 'a')
            ->first();

        if ($pagoExistente) {
            return;
        }

        $cuota = Cuota::query()
            ->whereKey($transaccion->id_cuota)
            ->where('state', 'a')
            ->lockForUpdate()
            ->first();

        if (! $cuota) {
            throw ValidationException::withMessages([
                'cuota' =>
                    'La cuota asociada ya no está activa.',
            ]);
        }

        $plan = PlanPago::query()
            ->whereKey($cuota->id_plan_pago)
            ->where('state', 'a')
            ->lockForUpdate()
            ->first();

        if (
            ! $plan
            || (int) $plan->id_pedido
                !== (int) $transaccion->id_pedido
        ) {
            throw ValidationException::withMessages([
                'cuota' =>
                    'La cuota no pertenece al pedido esperado.',
            ]);
        }

        $pedido = Pedido::query()
            ->whereKey($plan->id_pedido)
            ->where('state', 'a')
            ->lockForUpdate()
            ->first();

        if (! $pedido) {
            throw ValidationException::withMessages([
                'pedido' =>
                    'El pedido asociado ya no está activo.',
            ]);
        }

        if (
            ! in_array(
                mb_strtolower(
                    trim((string) $cuota->estado_cuota)
                ),
                ['pendiente', 'vencido'],
                true
            )
        ) {
            throw ValidationException::withMessages([
                'cuota' =>
                    'La cuota ya no está pendiente de pago.',
            ]);
        }

        if (
            abs(
                round((float) $cuota->monto, 2)
                - round(
                    (float) $transaccion->monto_objetivo,
                    2
                )
            ) > self::TOLERANCIA_MONTO
        ) {
            throw ValidationException::withMessages([
                'monto' =>
                    'El monto de la cuota cambió después de generar el QR. Genere un nuevo QR.',
            ]);
        }

        $this->planPagoService->registrarPagoCuota(
            (int) $cuota->id,
            (int) $pedido->id,
            'qr',
            (
                $transaccion->modo === 'academico'
                    ? 'PagoFácil académico: cobro real Bs '
                        . number_format(
                            (float) $transaccion->monto_solicitado,
                            2,
                            '.',
                            ''
                        )
                        . ' | monto comercial aplicado Bs '
                        . number_format(
                            (float) $transaccion->monto_objetivo,
                            2,
                            '.',
                            ''
                        )
                    : 'PagoFácil'
            )
                . ' | '
                . $transaccion->payment_number,
            $transactionId
        );

        $pago = Pago::query()
            ->where('id_cuota', $cuota->id)
            ->where('state', 'a')
            ->where('tipo_pago', 'qr')
            ->orderByDesc('id')
            ->first();

        if (! $pago) {
            throw ValidationException::withMessages([
                'pago' =>
                    'La cuota se actualizó, pero no se encontró el registro del pago.',
            ]);
        }

        $pago->update([
            'id_pagofacil_transaccion' =>
                $transaccion->id,
        ]);
    }

    private function validarTransactionId(
        PagoFacilTransaccion $transaccion,
        ?string $transactionId
    ): void {
        $requerido = (bool) config(
            'services.pagofacil.require_transaction_id',
            true
        );

        if ($requerido && $transactionId === null) {
            throw ValidationException::withMessages([
                'transaction_id' =>
                    'PagoFácil no envió el identificador de transacción.',
            ]);
        }

        if (
            $transactionId !== null
            && $transaccion->transaction_id !== null
            && ! hash_equals(
                (string) $transaccion->transaction_id,
                $transactionId
            )
        ) {
            throw ValidationException::withMessages([
                'transaction_id' =>
                    'El identificador de transacción no coincide con el QR generado.',
            ]);
        }

        if ($transactionId !== null) {
            $usado = PagoFacilTransaccion::query()
                ->where('transaction_id', $transactionId)
                ->where('id', '!=', $transaccion->id)
                ->exists();

            if ($usado) {
                throw ValidationException::withMessages([
                    'transaction_id' =>
                        'El identificador de transacción ya fue utilizado.',
                ]);
            }
        }
    }

    private function validarMonto(
        PagoFacilTransaccion $transaccion,
        ?float $montoReportado
    ): void {
        $requerido = (bool) config(
            'services.pagofacil.require_callback_amount',
            true
        );

        if ($requerido && $montoReportado === null) {
            throw ValidationException::withMessages([
                'monto' =>
                    'PagoFácil no envió el monto cobrado.',
            ]);
        }

        if (
            $montoReportado !== null
            && abs(
                round($montoReportado, 2)
                - round(
                    (float) $transaccion->monto_solicitado,
                    2
                )
            ) > self::TOLERANCIA_MONTO
        ) {
            throw ValidationException::withMessages([
                'monto' =>
                    'El monto reportado no coincide con el monto del QR.',
            ]);
        }
    }

    private function tokenValido(Request $request): bool
    {
        $esperado = trim(
            (string) config(
                'services.pagofacil.callback_token'
            )
        );

        if ($esperado === '') {
            return false;
        }

        $recibido = (string) (
            $request->query('token')
            ?: $request->header(
                'X-PagoFacil-Webhook-Token',
                ''
            )
        );

        return $recibido !== ''
            && hash_equals($esperado, $recibido);
    }

    private function extraerCadena(
        array $data,
        array $rutas
    ): ?string {
        foreach ($rutas as $ruta) {
            $valor = data_get($data, $ruta);

            if (
                is_scalar($valor)
                && trim((string) $valor) !== ''
            ) {
                return trim((string) $valor);
            }
        }

        return null;
    }

    private function extraerEntero(
        array $data,
        array $rutas
    ): ?int {
        $valor = $this->extraerCadena(
            $data,
            $rutas
        );

        return $valor !== null
            && is_numeric($valor)
            ? (int) $valor
            : null;
    }

    private function extraerMonto(
        array $data,
        array $rutas
    ): ?float {
        $valor = $this->extraerCadena(
            $data,
            $rutas
        );

        if ($valor === null) {
            return null;
        }

        $normalizado = trim($valor);

        if (
            str_contains($normalizado, ',')
            && ! str_contains($normalizado, '.')
        ) {
            $normalizado = str_replace(
                ',',
                '.',
                $normalizado
            );
        } else {
            $normalizado = str_replace(
                ',',
                '',
                $normalizado
            );
        }

        return is_numeric($normalizado)
            ? round((float) $normalizado, 2)
            : null;
    }
}
