<?php

namespace App\Services;

use App\Models\Cuota;
use App\Models\Pago;
use App\Models\PlanPago;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlanPagoService
{
    public function registrarPagoCuota(
        int $cuotaId,
        int $pedidoId,
        string $tipoPago,
        ?string $observacion = null,
        ?string $transactionId = null
    ): Pago {
        return DB::transaction(function () use (
            $cuotaId,
            $pedidoId,
            $tipoPago,
            $observacion,
            $transactionId
        ): Pago {
            $cuota = Cuota::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($cuotaId);

            $cuota->load('planPago.pedido');

            $plan = $cuota->planPago;
            $pedido = $plan?->pedido;

            if (!$plan || $plan->state !== 'a' || !$pedido || $pedido->state !== 'a') {
                throw ValidationException::withMessages([
                    'cuota_id' => 'La cuota no pertenece a un plan de pago activo.',
                ]);
            }

            if ((int) $plan->id_pedido !== $pedidoId) {
                throw ValidationException::withMessages([
                    'cuota_id' => 'La cuota seleccionada no pertenece a este pedido.',
                ]);
            }

            $pagoExistente = Pago::query()
                ->where('id_cuota', $cuota->id)
                ->where('state', 'a')
                ->where('estado_pago', 'pagado')
                ->first();

            if ($pagoExistente) {
                return $pagoExistente;
            }

            if (strtolower((string) $cuota->estado_cuota) === 'pagado') {
                throw ValidationException::withMessages([
                    'cuota_id' => 'La cuota seleccionada ya se encuentra pagada.',
                ]);
            }

            $pago = Pago::create([
                'id_pedido' => $pedido->id,
                'id_cuota' => $cuota->id,
                'fecha_pago' => now()->toDateString(),
                'monto' => round((float) $cuota->monto, 2),
                'tipo_pago' => $tipoPago,
                'estado_pago' => 'pagado',
                'observacion' => $observacion,
                'state' => 'a',
            ]);

            $cuota->update([
                'estado_cuota' => 'pagado',
                'fecha_pago' => now()->toDateString(),
                'pagofacil_transaction_id' => $transactionId ?: $cuota->pagofacil_transaction_id,
            ]);

            $this->sincronizarPlanBloqueado($plan->id);

            return $pago;
        });
    }

    public function anularPagoCuota(int $pagoId): void
    {
        DB::transaction(function () use ($pagoId): void {
            $pago = Pago::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($pagoId);

            if (!$pago->id_cuota) {
                throw ValidationException::withMessages([
                    'pago' => 'El pago seleccionado no corresponde a una cuota.',
                ]);
            }

            $cuota = Cuota::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($pago->id_cuota);

            $planId = (int) $cuota->id_plan_pago;

            $pago->update(['state' => 'i']);

            $cuota->update([
                'estado_cuota' => 'pendiente',
                'fecha_pago' => null,
                'pagofacil_transaction_id' => null,
            ]);

            $this->sincronizarPlanBloqueado($planId);
        });
    }

    public function sincronizarPlan(int $planId): void
    {
        DB::transaction(function () use ($planId): void {
            $this->sincronizarPlanBloqueado($planId);
        });
    }

    private function sincronizarPlanBloqueado(int $planId): void
    {
        $plan = PlanPago::query()
            ->where('state', 'a')
            ->lockForUpdate()
            ->findOrFail($planId);

        $cuotas = Cuota::query()
            ->where('id_plan_pago', $plan->id)
            ->where('state', 'a')
            ->lockForUpdate()
            ->get();

        $saldoPendiente = round(
            (float) $cuotas
                ->filter(fn (Cuota $cuota) => strtolower((string) $cuota->estado_cuota) !== 'pagado')
                ->sum('monto'),
            2
        );

        $cuotasPagadas = $cuotas
            ->filter(fn (Cuota $cuota) => strtolower((string) $cuota->estado_cuota) === 'pagado')
            ->count();

        $cuotasPendientes = $cuotas->count() - $cuotasPagadas;

        $estadoPlan = match (true) {
            $cuotas->isNotEmpty() && $cuotasPendientes === 0 => 'finalizado',
            $cuotasPagadas > 0 => 'en curso',
            default => 'pendiente',
        };

        $plan->update([
            'saldo_pendiente' => max(0, $saldoPendiente),
            'estado_plan' => $estadoPlan,
        ]);

        $plan->pedido()->update([
            'estado_pedido' => $estadoPlan === 'finalizado'
                ? 'pagado'
                : 'plan de pago',
        ]);
    }
}
