<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Cuota;
use App\Models\Pedido;
use App\Models\PlanPago;
use App\Services\PagoFacilService;
use App\Services\PlanPagoService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PlanPagoController extends Controller
{
    public function __construct(
        protected PagoFacilService $pagoService,
        protected PlanPagoService $planPagoService
    ) {
    }

    public function index(): Response
    {
        $num = (new Contador())->contarModel(11);

        return Inertia::render('Planes/Index', [
            'planes' => PlanPago::with(['pedido', 'cuotas'])
                ->where('state', 'a')
                ->orderByDesc('id')
                ->get(),
            'pedidos' => Pedido::where('state', 'a')
                ->orderByDesc('id')
                ->get(),
            'num' => $num,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'id_pedido' => 'required|exists:pedidos,id',
            'cantidad_cuotas' => 'required|integer|min:1',
            'monto_cuota' => 'required|numeric|min:0.01',
            'total_deuda' => 'required|numeric|min:0.01',
            'saldo_pendiente' => 'nullable|numeric|min:0',
            'fecha_inicio' => 'required|date',
            'estado_plan' => 'required|string|max:100',
        ]);

        $pedido = Pedido::query()
            ->where('state', 'a')
            ->findOrFail($data['id_pedido']);

        if ($pedido->planPago()->where('state', 'a')->exists()) {
            return back()->withErrors([
                'id_pedido' => 'Este pedido ya tiene un plan de pago activo.',
            ])->withInput();
        }

        $data['saldo_pendiente'] = $data['saldo_pendiente'] ?? $data['total_deuda'];
        $data['state'] = 'a';

        DB::transaction(function () use ($data, $pedido): void {
            $plan = PlanPago::create($data);
            $this->generarCuotas($plan);
            $pedido->update(['estado_pedido' => 'plan de pago']);
        });

        return to_route('planes.index')->with(
            'success',
            'Plan de pago agregado exitosamente.'
        );
    }

    public function guardarPlan(Request $request, Pedido $pedido): RedirectResponse
    {
        $data = $request->validate([
            'cantidad_cuotas' => 'required|integer|min:1',
            'total_deuda' => 'required|numeric|min:0.01',
            'fecha_inicio' => 'required|date',
            'estado_plan' => 'required|string|max:100',
            'cuotas' => 'required|array|min:1',
            'cuotas.*.monto' => 'required|numeric|min:0.01',
            'cuotas.*.fecha_vencimiento' => 'required|date',
        ]);

        if ($pedido->planPago()->where('state', 'a')->exists()) {
            return back()->withErrors([
                'plan' => 'Este pedido ya tiene un plan de pago activo.',
            ]);
        }

        $totalCuotas = round(
            collect($data['cuotas'])->sum(fn (array $cuota) => (float) $cuota['monto']),
            2
        );
        $totalDeuda = round((float) $data['total_deuda'], 2);

        if ($totalCuotas !== $totalDeuda) {
            return back()->withErrors([
                'cuotas' => 'La suma de las cuotas debe coincidir exactamente con el total de la deuda.',
            ])->withInput();
        }

        DB::transaction(function () use ($pedido, $data): void {
            $montoCuota = round(
                (float) $data['total_deuda'] / (int) $data['cantidad_cuotas'],
                2
            );

            $plan = PlanPago::create([
                'id_pedido' => $pedido->id,
                'cantidad_cuotas' => $data['cantidad_cuotas'],
                'monto_cuota' => $montoCuota,
                'total_deuda' => $data['total_deuda'],
                'saldo_pendiente' => $data['total_deuda'],
                'fecha_inicio' => $data['fecha_inicio'],
                'estado_plan' => $data['estado_plan'],
                'state' => 'a',
            ]);

            foreach ($data['cuotas'] as $index => $cuota) {
                Cuota::create([
                    'id_plan_pago' => $plan->id,
                    'numero_cuota' => $index + 1,
                    'fecha_vencimiento' => $cuota['fecha_vencimiento'],
                    'monto' => $cuota['monto'],
                    'estado_cuota' => 'pendiente',
                    'fecha_pago' => null,
                    'state' => 'a',
                ]);
            }

            $pedido->update(['estado_pedido' => 'plan de pago']);
        });

        return to_route('pedido.index')->with(
            'success',
            'Plan de pago creado y cuotas generadas.'
        );
    }

    public function registrarPagoCuotaManual(
        Request $request,
        Pedido $pedido
    ): RedirectResponse {
        $data = $request->validate([
            'cuota_id' => [
                'required',
                'integer',
                'exists:cuotas,id',
            ],
            'tipo_pago' => [
                'required',
                'string',
                Rule::in(['efectivo', 'transferencia', 'tarjeta']),
            ],
            'observacion' => [
                'nullable',
                'string',
                'max:255',
            ],
        ], [
            'cuota_id.required' => 'Debe seleccionar una cuota pendiente.',
            'cuota_id.exists' => 'La cuota seleccionada no existe.',
            'tipo_pago.required' => 'Debe seleccionar el método de pago.',
            'tipo_pago.in' => 'El método de pago seleccionado no es válido.',
            'observacion.max' => 'La observación no debe superar los 255 caracteres.',
        ]);

        $this->planPagoService->registrarPagoCuota(
            (int) $data['cuota_id'],
            (int) $pedido->id,
            $data['tipo_pago'],
            $data['observacion'] ?? null
        );

        return to_route('pedido.index')->with(
            'success',
            'Pago de cuota registrado correctamente.'
        );
    }

    public function pagarCuota(Request $request, Pedido $pedido): RedirectResponse
    {
        $request->validate([
            'cuotas' => 'required|array|min:1|max:1',
            'cuotas.*' => 'exists:cuotas,id',
        ], [
            'cuotas.required' => 'Debe seleccionar una cuota pendiente.',
            'cuotas.max' => 'Solo puede pagar una cuota por operación.',
        ]);

        $cuota = Cuota::whereIn('id', $request->cuotas)
            ->where('state', 'a')
            ->where('estado_cuota', 'pendiente')
            ->whereHas(
                'planPago',
                fn ($query) => $query
                    ->where('id_pedido', $pedido->id)
                    ->where('state', 'a')
            )
            ->orderBy('numero_cuota')
            ->first();

        if (!$cuota) {
            return back()->withErrors([
                'cuotas' => 'No se encontró una cuota pendiente válida para este pedido.',
            ]);
        }

        return to_route('planes.cuota.pagarQR', [
            'cuota' => $cuota->id,
        ]);
    }

    public function pagarQR(Pedido $pedido): Response|RedirectResponse
    {
        if ($pedido->planPago()->where('state', 'a')->exists()) {
            return back()->withErrors([
                'tipo_pago' => 'Este pedido tiene un plan activo. Debe pagar una cuota específica.',
            ]);
        }

        $resultado = ['qrBase64' => null, 'transactionId' => null];
        $pedido->load('cliente', 'detalles.producto', 'pagos', 'planPago.cuotas');

        try {
            $resultado = $this->pagoService->generarQrPedido($pedido);
            $pedido->update([
                'pagofacil_transaction_id' => $resultado['transactionId'] ?? null,
            ]);
        } catch (\Exception $exception) {
            return back()->withErrors([
                'error' => 'Error al conectar con PagoFácil: ' . $exception->getMessage(),
            ]);
        }

        return Inertia::render('Pedido/ShowQrPedido', [
            'pedido' => $pedido->fresh([
                'cliente',
                'detalles.producto',
                'pagos',
                'planPago.cuotas',
            ]),
            'qrImage' => $resultado['qrBase64'] ?? null,
            'callbackUrl' => config('services.pagofacil.callback_url')
                ?: route('pagofacil.callback'),
            'montoPrueba' => $this->pagoService->montoPrueba(),
        ]);
    }

    public function pagarCuota2(Cuota $cuota): Response|RedirectResponse
    {
        $resultado = ['qrBase64' => null, 'transactionId' => null];
        $cuota->load('planPago.pedido.cliente');

        if (!$cuota->planPago || $cuota->planPago->state !== 'a') {
            return back()->withErrors([
                'cuota_id' => 'La cuota no pertenece a un plan activo.',
            ]);
        }

        if (strtolower((string) $cuota->estado_cuota) === 'pagado') {
            return back()->withErrors([
                'cuota_id' => 'La cuota seleccionada ya se encuentra pagada.',
            ]);
        }

        try {
            $resultado = $this->pagoService->generarQrParaCuota($cuota);
            $cuota->update([
                'pagofacil_transaction_id' => $resultado['transactionId'] ?? null,
            ]);
        } catch (\Exception $exception) {
            return back()->withErrors([
                'error' => 'Error al conectar con PagoFácil: ' . $exception->getMessage(),
            ]);
        }

        return Inertia::render('Pedido/ShowQrCuota', [
            'cuota' => $cuota->fresh('planPago.pedido.cliente'),
            'qrImage' => $resultado['qrBase64'] ?? null,
            'callbackUrl' => config('services.pagofacil.callback_url')
                ?: route('pagofacil.callback'),
            'montoPrueba' => $this->pagoService->montoPrueba(),
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $plan = PlanPago::query()
            ->where('state', 'a')
            ->findOrFail($id);

        if ($plan->cuotas()->where('estado_cuota', 'pagado')->exists()) {
            throw ValidationException::withMessages([
                'plan' => 'No se puede modificar un plan que ya tiene cuotas pagadas.',
            ]);
        }

        $data = $request->validate([
            'id_pedido' => 'required|exists:pedidos,id',
            'cantidad_cuotas' => 'required|integer|min:1',
            'monto_cuota' => 'required|numeric|min:0.01',
            'total_deuda' => 'required|numeric|min:0.01',
            'saldo_pendiente' => 'nullable|numeric|min:0',
            'fecha_inicio' => 'required|date',
            'estado_plan' => 'required|string|max:100',
        ]);

        $plan->update($data);

        return to_route('planes.index')->with(
            'success',
            'Plan de pago actualizado exitosamente.'
        );
    }

    public function destroy(int $id): RedirectResponse
    {
        $plan = PlanPago::query()
            ->where('state', 'a')
            ->findOrFail($id);

        if ($plan->cuotas()->where('estado_cuota', 'pagado')->exists()) {
            return back()->withErrors([
                'plan' => 'No se puede eliminar un plan que ya tiene cuotas pagadas.',
            ]);
        }

        DB::transaction(function () use ($plan): void {
            $plan->cuotas()->update(['state' => 'i']);
            $plan->update(['state' => 'i']);
            $plan->pedido()->update(['estado_pedido' => 'pendiente']);
        });

        return to_route('planes.index')->with(
            'success',
            'Plan de pago eliminado exitosamente.'
        );
    }

    private function generarCuotas(PlanPago $plan): void
    {
        for ($numero = 1; $numero <= $plan->cantidad_cuotas; $numero++) {
            Cuota::create([
                'id_plan_pago' => $plan->id,
                'numero_cuota' => $numero,
                'fecha_vencimiento' => Carbon::parse($plan->fecha_inicio)
                    ->addMonths($numero - 1)
                    ->toDateString(),
                'monto' => $plan->monto_cuota,
                'estado_cuota' => 'pendiente',
                'fecha_pago' => null,
                'state' => 'a',
            ]);
        }
    }
}
