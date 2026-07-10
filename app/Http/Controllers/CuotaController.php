<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Cuota;
use App\Models\Pago;
use App\Models\PlanPago;
use App\Services\PlanPagoService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CuotaController extends Controller
{
    private const MONTO_MAXIMO = 99999999.99;

    public function __construct(
        protected PlanPagoService $planPagoService
    ) {
    }

    public function index(): Response
    {
        $num = (new Contador())->contarModel(12);

        $planes = PlanPago::query()
            ->with('pedido')
            ->where('state', 'a')
            ->orderByDesc('id')
            ->get()
            ->map(function (PlanPago $plan): PlanPago {
                $plan->setAttribute(
                    'etiqueta_cuota',
                    sprintf(
                        'Plan #%d — Pedido #%d — Saldo Bs %s',
                        $plan->id,
                        $plan->id_pedido,
                        number_format(
                            (float) $plan->saldo_pendiente,
                            2,
                            '.',
                            ''
                        )
                    )
                );

                return $plan;
            });

        return Inertia::render('Cuota/Index', [
            'cuotas' => Cuota::query()
                ->with('planPago.pedido')
                ->where('state', 'a')
                ->orderByDesc('id')
                ->get(),
            'planes' => $planes,
            'num' => $num,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validarCuota($request);

        try {
            DB::transaction(function () use ($data): void {
                $plan = PlanPago::query()
                    ->where('state', 'a')
                    ->lockForUpdate()
                    ->findOrFail((int) $data['id_plan_pago']);

                $this->asegurarPlanEditable($plan);
                $this->validarFechaContraPlan(
                    $data['fecha_vencimiento'],
                    $plan
                );

                Cuota::query()->create([
                    'id_plan_pago' => $plan->id,
                    'numero_cuota' => (int) $data['numero_cuota'],
                    'fecha_vencimiento' => $data['fecha_vencimiento'],
                    'monto' => round((float) $data['monto'], 2),
                    'estado_cuota' => 'pendiente',
                    'fecha_pago' => null,
                    'pagofacil_transaction_id' => null,
                    'state' => 'a',
                ]);

                $this->recalcularPlan($plan);
            }, 3);
        } catch (QueryException $exception) {
            if ($this->esViolacionUnica($exception)) {
                return back()
                    ->withErrors([
                        'numero_cuota' =>
                            'Ya existe una cuota activa con ese número dentro del plan.',
                    ])
                    ->withInput();
            }

            throw $exception;
        }

        return to_route('cuota.index')->with(
            'success',
            'Cuota agregada y plan recalculado exitosamente.'
        );
    }

    public function update(
        Request $request,
        int $id
    ): RedirectResponse {
        $data = $this->validarCuota($request, $id);

        try {
            DB::transaction(function () use ($data, $id): void {
                $cuota = Cuota::query()
                    ->where('state', 'a')
                    ->lockForUpdate()
                    ->findOrFail($id);

                $plan = PlanPago::query()
                    ->where('state', 'a')
                    ->lockForUpdate()
                    ->findOrFail((int) $cuota->id_plan_pago);

                $this->asegurarPlanEditable($plan);
                $this->asegurarCuotaEditable($cuota);

                if (
                    (int) $data['id_plan_pago']
                    !== (int) $cuota->id_plan_pago
                ) {
                    throw ValidationException::withMessages([
                        'id_plan_pago' =>
                            'No se puede mover una cuota a otro plan.',
                    ]);
                }

                $this->validarFechaContraPlan(
                    $data['fecha_vencimiento'],
                    $plan
                );

                $cuota->update([
                    'numero_cuota' => (int) $data['numero_cuota'],
                    'fecha_vencimiento' => $data['fecha_vencimiento'],
                    'monto' => round((float) $data['monto'], 2),
                ]);

                $this->recalcularPlan($plan);
            }, 3);
        } catch (QueryException $exception) {
            if ($this->esViolacionUnica($exception)) {
                return back()
                    ->withErrors([
                        'numero_cuota' =>
                            'Ya existe una cuota activa con ese número dentro del plan.',
                    ])
                    ->withInput();
            }

            throw $exception;
        }

        return to_route('cuota.index')->with(
            'success',
            'Cuota actualizada y plan recalculado exitosamente.'
        );
    }

    public function destroy(int $id): RedirectResponse
    {
        DB::transaction(function () use ($id): void {
            $cuota = Cuota::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            $plan = PlanPago::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail((int) $cuota->id_plan_pago);

            $this->asegurarPlanEditable($plan);
            $this->asegurarCuotaEditable($cuota);

            $cantidadActiva = $plan->cuotas()
                ->where('state', 'a')
                ->count();

            if ($cantidadActiva <= 1) {
                throw ValidationException::withMessages([
                    'cuota' =>
                        'El plan debe conservar al menos una cuota activa.',
                ]);
            }

            $cuota->update(['state' => 'i']);
            $this->recalcularPlan($plan);
        }, 3);

        return to_route('cuota.index')->with(
            'success',
            'Cuota eliminada y plan recalculado exitosamente.'
        );
    }

    private function validarCuota(
        Request $request,
        ?int $cuotaId = null
    ): array {
        $request->merge([
            'id_plan_pago' => $request->input('id_plan_pago') === ''
                ? null
                : $request->input('id_plan_pago'),
        ]);

        $numeroUnico = Rule::unique(
            'cuotas',
            'numero_cuota'
        )->where(
            fn ($query) => $query
                ->where(
                    'id_plan_pago',
                    $request->input('id_plan_pago')
                )
                ->where('state', 'a')
        );

        if ($cuotaId !== null) {
            $numeroUnico->ignore($cuotaId);
        }

        return $request->validate(
            [
                'id_plan_pago' => [
                    'bail',
                    'required',
                    'integer',
                    Rule::exists('plan_pago', 'id')->where(
                        fn ($query) => $query->where('state', 'a')
                    ),
                ],
                'numero_cuota' => [
                    'bail',
                    'required',
                    'integer',
                    'min:1',
                    'max:1000',
                    $numeroUnico,
                ],
                'fecha_vencimiento' => [
                    'bail',
                    'required',
                    'date_format:Y-m-d',
                ],
                'monto' => [
                    'bail',
                    'required',
                    'numeric',
                    'min:0.01',
                    'max:' . self::MONTO_MAXIMO,
                    'decimal:0,2',
                ],
            ],
            [
                'id_plan_pago.required' =>
                    'Debe seleccionar un plan de pago.',
                'id_plan_pago.integer' =>
                    'El plan seleccionado no es válido.',
                'id_plan_pago.exists' =>
                    'El plan seleccionado no existe o está inactivo.',
                'numero_cuota.required' =>
                    'Debe ingresar el número de cuota.',
                'numero_cuota.integer' =>
                    'El número de cuota debe ser un número entero.',
                'numero_cuota.min' =>
                    'El número de cuota debe ser mayor o igual a 1.',
                'numero_cuota.max' =>
                    'El número de cuota supera el máximo permitido.',
                'numero_cuota.unique' =>
                    'Ya existe una cuota activa con ese número dentro del plan.',
                'fecha_vencimiento.required' =>
                    'Debe ingresar la fecha de vencimiento.',
                'fecha_vencimiento.date_format' =>
                    'La fecha de vencimiento no tiene un formato válido.',
                'monto.required' =>
                    'Debe ingresar el monto de la cuota.',
                'monto.numeric' =>
                    'El monto de la cuota debe ser un número.',
                'monto.min' =>
                    'El monto de la cuota debe ser mayor a cero.',
                'monto.max' =>
                    'El monto de la cuota supera el máximo permitido.',
                'monto.decimal' =>
                    'El monto de la cuota puede tener como máximo 2 decimales.',
            ]
        );
    }

    private function asegurarPlanEditable(PlanPago $plan): void
    {
        $cuotas = $plan->cuotas()
            ->where('state', 'a')
            ->get();

        $tieneCuotaPagada = $cuotas->contains(
            fn (Cuota $cuota): bool =>
                mb_strtolower((string) $cuota->estado_cuota) === 'pagado'
                || $cuota->fecha_pago !== null
                || $cuota->pagofacil_transaction_id !== null
        );

        $tienePagos = Pago::query()
            ->whereIn('id_cuota', $cuotas->pluck('id'))
            ->where('state', 'a')
            ->exists();

        if ($tieneCuotaPagada || $tienePagos) {
            throw ValidationException::withMessages([
                'plan' =>
                    'No se puede modificar la estructura de un plan que ya tiene pagos o transacciones QR.',
            ]);
        }
    }

    private function asegurarCuotaEditable(Cuota $cuota): void
    {
        if (
            mb_strtolower((string) $cuota->estado_cuota) === 'pagado'
            || $cuota->fecha_pago !== null
            || $cuota->pagofacil_transaction_id !== null
        ) {
            throw ValidationException::withMessages([
                'cuota' =>
                    'No se puede modificar ni eliminar una cuota pagada o vinculada a una transacción QR.',
            ]);
        }
    }

    private function validarFechaContraPlan(
        string $fecha,
        PlanPago $plan
    ): void {
        if (
            Carbon::parse($fecha)->lt(
                Carbon::parse($plan->fecha_inicio)
            )
        ) {
            throw ValidationException::withMessages([
                'fecha_vencimiento' =>
                    'La fecha de vencimiento no puede ser anterior al inicio del plan.',
            ]);
        }
    }

    private function recalcularPlan(PlanPago $plan): void
    {
        $cuotas = $plan->cuotas()
            ->where('state', 'a')
            ->orderBy('numero_cuota')
            ->get();

        $cantidad = $cuotas->count();
        $total = round((float) $cuotas->sum('monto'), 2);

        $plan->update([
            'cantidad_cuotas' => $cantidad,
            'monto_cuota' => $cantidad > 0
                ? round($total / $cantidad, 2)
                : 0,
            'total_deuda' => $total,
            'saldo_pendiente' => $total,
        ]);

        $this->planPagoService->sincronizarPlan((int) $plan->id);
    }

    private function esViolacionUnica(
        QueryException $exception
    ): bool {
        return (string) $exception->getCode() === '23505'
            || str_contains(
                $exception->getMessage(),
                'cuotas_unique_active_numero'
            );
    }
}
