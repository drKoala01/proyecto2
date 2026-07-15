<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Cuota;
use App\Models\PagoFacilTransaccion;
use App\Models\PlanPago;
use App\Services\PagoFacilService;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ClienteCuotaController extends Controller
{
    public function __construct(
        protected PagoFacilService $pagoFacilService
    ) {
    }

    public function index(Request $request): Response
    {
        $cliente = $this->asegurarCliente($request);
        $num = (new Contador())->contarModel(25);

        $planes = PlanPago::query()
            ->with([
                'pedido.detalles.producto',
                'cuotas' => fn ($query) => $query
                    ->where('state', 'a')
                    ->with('pagoActivo')
                    ->orderBy('numero_cuota'),
            ])
            ->where('state', 'a')
            ->whereHas(
                'pedido',
                fn ($query) => $query
                    ->where('state', 'a')
                    ->where('id_cliente', (int) $cliente->id)
            )
            ->orderByDesc('id')
            ->get();

        $cuotaIds = $planes
            ->flatMap(fn (PlanPago $plan) => $plan->cuotas)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values();

        $transacciones = $cuotaIds->isEmpty()
            ? collect()
            : PagoFacilTransaccion::query()
                ->whereIn('id_cuota', $cuotaIds)
                ->where('state', 'a')
                ->orderByDesc('id')
                ->get()
                ->unique('id_cuota')
                ->keyBy('id_cuota');

        $hoy = Carbon::today();

        $planes->each(
            function (PlanPago $plan) use (
                $transacciones,
                $hoy
            ): void {
                $plan->cuotas->each(
                    function (Cuota $cuota) use (
                        $transacciones,
                        $hoy
                    ): void {
                        $estadoBase = mb_strtolower(
                            trim((string) $cuota->estado_cuota)
                        );

                        $pagada = $estadoBase === 'pagado'
                            || $cuota->fecha_pago !== null
                            || $cuota->pagoActivo !== null;

                        $vencida = ! $pagada
                            && $cuota->fecha_vencimiento !== null
                            && Carbon::parse(
                                $cuota->fecha_vencimiento
                            )->lt($hoy);

                        $cuota->setAttribute(
                            'estado_visual',
                            $pagada
                                ? 'pagada'
                                : ($vencida ? 'vencida' : 'pendiente')
                        );

                        $cuota->setAttribute(
                            'puede_pagar',
                            ! $pagada
                            && in_array(
                                $estadoBase,
                                ['pendiente', 'vencido'],
                                true
                            )
                        );

                        $cuota->setAttribute(
                            'dias_atraso',
                            $vencida
                                ? Carbon::parse(
                                    $cuota->fecha_vencimiento
                                )->diffInDays($hoy)
                                : 0
                        );

                        $cuota->setAttribute(
                            'transaccion_qr',
                            $transacciones->get($cuota->id)
                        );
                    }
                );
            }
        );

        $cuotas = $planes
            ->flatMap(fn (PlanPago $plan) => $plan->cuotas);

        $resumen = [
            'planes_activos' => $planes->count(),
            'cuotas_pendientes' => $cuotas
                ->where('estado_visual', 'pendiente')
                ->count(),
            'cuotas_vencidas' => $cuotas
                ->where('estado_visual', 'vencida')
                ->count(),
            'cuotas_pagadas' => $cuotas
                ->where('estado_visual', 'pagada')
                ->count(),
            'saldo_pendiente' => round(
                (float) $planes->sum('saldo_pendiente'),
                2
            ),
        ];

        return Inertia::render('Cliente/MisCuotas', [
            'planes' => $planes,
            'resumen' => $resumen,
            'cliente' => [
                'id' => (int) $cliente->id,
                'nombre' => $cliente->nombre,
                'apellido' => $cliente->apellido,
                'email' => $cliente->email,
            ],
            'num' => $num,
        ]);
    }

    public function pagarQr(
        Request $request,
        Cuota $cuota
    ): Response|RedirectResponse {
        $cliente = $this->asegurarCliente($request);

        try {
            return Cache::lock(
                "cliente-cuota-qr:{$cuota->id}",
                30
            )->block(
                5,
                function () use ($cliente, $cuota): Response {
                    $cuotaPropia = DB::transaction(
                        function () use ($cliente, $cuota): Cuota {
                            $cuotaBloqueada = Cuota::query()
                                ->with([
                                    'pagoActivo',
                                    'planPago.pedido.cliente',
                                ])
                                ->whereKey($cuota->id)
                                ->where('state', 'a')
                                ->whereHas(
                                    'planPago',
                                    fn ($query) => $query
                                        ->where('state', 'a')
                                        ->whereHas(
                                            'pedido',
                                            fn ($pedidoQuery) =>
                                                $pedidoQuery
                                                    ->where('state', 'a')
                                                    ->where(
                                                        'id_cliente',
                                                        (int) $cliente->id
                                                    )
                                        )
                                )
                                ->lockForUpdate()
                                ->firstOrFail();

                            $this->asegurarCuotaPagable(
                                $cuotaBloqueada
                            );

                            PagoFacilTransaccion::query()
                                ->where(
                                    'id_cuota',
                                    $cuotaBloqueada->id
                                )
                                ->where('state', 'a')
                                ->whereNotIn(
                                    'estado',
                                    [
                                        'pagado',
                                        'pagado_academico',
                                    ]
                                )
                                ->update([
                                    'estado' =>
                                        'reemplazado_por_nuevo_qr',
                                    'state' => 'i',
                                    'updated_at' => now(),
                                ]);

                            $cuotaBloqueada->update([
                                'pagofacil_transaction_id' => null,
                            ]);

                            return $cuotaBloqueada->fresh(
                                'planPago.pedido.cliente'
                            );
                        },
                        3
                    );

                    $resultado = $this->pagoFacilService
                        ->generarQrParaCuota($cuotaPropia);

                    return Inertia::render(
                        'Cliente/ShowQrCuota',
                        [
                            'cuota' => $cuotaPropia->fresh(
                                'planPago.pedido.cliente'
                            ),
                            'qrImage' =>
                                $resultado['qrBase64'] ?? null,
                            'montoQr' => (float) (
                                $resultado['montoSolicitado']
                                ?? 0
                            ),
                            'montoObjetivo' => (float) (
                                $resultado['montoObjetivo']
                                ?? 0
                            ),
                            'modoPago' =>
                                $resultado['modo'] ?? 'real',
                            'paymentNumber' =>
                                $resultado['paymentNumber'] ?? '',
                        ]
                    );
                }
            );
        } catch (ValidationException $exception) {
            return back()
                ->withErrors($exception->errors())
                ->withInput();
        } catch (LockTimeoutException) {
            return back()->withErrors([
                'cuota' =>
                    'La cuota ya está siendo procesada. '
                    . 'Espere unos segundos e intente nuevamente.',
            ]);
        } catch (Throwable $exception) {
            Log::error(
                'No se pudo generar el QR desde Mis cuotas.',
                [
                    'cliente_id' => $cliente->id,
                    'cuota_id' => $cuota->id,
                    'exception' => $exception->getMessage(),
                ]
            );

            return back()->withErrors([
                'error' =>
                    'No fue posible generar el QR de PagoFácil. '
                    . 'Revise la conexión e intente nuevamente.',
            ]);
        }
    }

    private function asegurarCliente(Request $request): mixed
    {
        $usuario = $request->user();

        abort_if(
            $usuario === null || $usuario->state !== 'a',
            403,
            'La cuenta no está habilitada.'
        );

        $usuario->loadMissing('rol');

        abort_unless(
            mb_strtolower(
                trim((string) $usuario->rol?->nombre)
            ) === 'cliente',
            403,
            'Este espacio está disponible únicamente para clientes.'
        );

        return $usuario;
    }

    private function asegurarCuotaPagable(
        Cuota $cuota
    ): void {
        $estado = mb_strtolower(
            trim((string) $cuota->estado_cuota)
        );

        if (
            ! in_array(
                $estado,
                ['pendiente', 'vencido'],
                true
            )
            || $cuota->fecha_pago !== null
            || $cuota->pagoActivo !== null
        ) {
            throw ValidationException::withMessages([
                'cuota' =>
                    'La cuota ya no está disponible para pago.',
            ]);
        }

        if (
            $cuota->planPago === null
            || $cuota->planPago->state !== 'a'
            || $cuota->planPago->pedido === null
            || $cuota->planPago->pedido->state !== 'a'
        ) {
            throw ValidationException::withMessages([
                'cuota' =>
                    'La cuota no pertenece a un plan y pedido activos.',
            ]);
        }

        if ((float) $cuota->monto <= 0) {
            throw ValidationException::withMessages([
                'cuota' =>
                    'La cuota debe tener un monto mayor a cero.',
            ]);
        }
    }
}
