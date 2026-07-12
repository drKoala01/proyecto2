<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Pago;
use App\Models\Pedido;
use App\Services\PlanPagoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PagoController extends Controller
{
    public function __construct(
        protected PlanPagoService $planPagoService
    ) {
    }

    public function index(Request $request): Response
    {
        $num = (new Contador())->contarModel(10);
        $usuario = $request->user();
        $usuario->loadMissing('rol');

        $esCliente = mb_strtolower(
            trim((string) $usuario->rol?->nombre)
        ) === 'cliente';

        $pagos = Pago::query()
            ->with(['pedido', 'cuota'])
            ->where('state', 'a')
            ->when(
                $esCliente,
                fn ($query) => $query->whereHas(
                    'pedido',
                    fn ($pedidoQuery) => $pedidoQuery
                        ->where('id_cliente', (int) $usuario->id)
                        ->where('state', 'a')
                )
            )
            ->orderByDesc('id')
            ->get();

        $pedidos = Pedido::query()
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

        return Inertia::render('Pago/Index', [
            'pagos' => $pagos,
            'pedidos' => $pedidos,
            'num' => $num,
        ]);
    }

    public function store(
        Request $request,
        ?int $pedidoId = null
    ): RedirectResponse {
        $data = $request->validate([
            'id_pedido' => [
                'nullable',
                'integer',
                'exists:pedidos,id',
            ],
            'fecha_pago' => [
                'nullable',
                'date',
            ],
            'monto' => [
                'required',
                'numeric',
                'min:0.01',
            ],
            'tipo_pago' => [
                'required',
                'string',
                Rule::in(['efectivo', 'transferencia', 'tarjeta', 'qr']),
            ],
            'estado_pago' => [
                'nullable',
                'string',
                Rule::in(['pagado', 'pendiente']),
            ],
            'observacion' => [
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        $pedidoIdResuelto = $pedidoId ?: ($data['id_pedido'] ?? null);

        if (!$pedidoIdResuelto) {
            throw ValidationException::withMessages([
                'id_pedido' => 'Debe seleccionar un pedido.',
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

            if ($pedido->planPago()->where('state', 'a')->exists()) {
                throw ValidationException::withMessages([
                    'monto' => 'Este pedido tiene un plan activo. Registre el pago desde una cuota.',
                ]);
            }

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
                    'monto' => 'El pedido ya se encuentra completamente pagado.',
                ]);
            }

            if ($monto > $saldoPendiente) {
                throw ValidationException::withMessages([
                    'monto' => 'El monto no puede superar el saldo pendiente de Bs '
                        . number_format($saldoPendiente, 2, '.', '')
                        . '.',
                ]);
            }

            Pago::create([
                'id_pedido' => $pedido->id,
                'id_cuota' => null,
                'fecha_pago' => $data['fecha_pago'] ?? now()->toDateString(),
                'monto' => $monto,
                'tipo_pago' => $data['tipo_pago'],
                'estado_pago' => $data['estado_pago'] ?? 'pagado',
                'observacion' => $data['observacion'] ?? null,
                'state' => 'a',
            ]);

            $this->actualizarEstadoPedido($pedido->id);
        });

        return to_route('pedido.index')->with(
            'success',
            'Pago registrado correctamente.'
        );
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $pago = Pago::query()
            ->where('state', 'a')
            ->findOrFail($id);

        if ($pago->id_cuota) {
            throw ValidationException::withMessages([
                'pago' => 'Los pagos de cuotas no se editan desde este módulo. Anule el pago y vuelva a registrarlo.',
            ]);
        }

        $data = $request->validate([
            'id_pedido' => [
                'nullable',
                'integer',
                'exists:pedidos,id',
            ],
            'fecha_pago' => [
                'required',
                'date',
            ],
            'monto' => [
                'required',
                'numeric',
                'min:0.01',
            ],
            'tipo_pago' => [
                'required',
                'string',
                Rule::in(['efectivo', 'transferencia', 'tarjeta', 'qr']),
            ],
            'estado_pago' => [
                'required',
                'string',
                Rule::in(['pagado', 'pendiente']),
            ],
            'observacion' => [
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        DB::transaction(function () use ($data, $pago): void {
            $pedidoAnteriorId = (int) $pago->id_pedido;
            $pedidoNuevoId = (int) (
                $data['id_pedido'] ?? $pedidoAnteriorId
            );

            $pedidoNuevo = Pedido::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($pedidoNuevoId);

            if ($pedidoNuevo->planPago()->where('state', 'a')->exists()) {
                throw ValidationException::withMessages([
                    'id_pedido' => 'No se puede asociar un pago directo a un pedido con plan activo.',
                ]);
            }

            $pagadoSinActual = (float) Pago::query()
                ->where('id_pedido', $pedidoNuevo->id)
                ->whereNull('id_cuota')
                ->where('state', 'a')
                ->where('estado_pago', 'pagado')
                ->where('id', '!=', $pago->id)
                ->sum('monto');

            $saldoDisponible = round(
                max(0, (float) $pedidoNuevo->total - $pagadoSinActual),
                2
            );

            if (
                $data['estado_pago'] === 'pagado'
                && round((float) $data['monto'], 2) > $saldoDisponible
            ) {
                throw ValidationException::withMessages([
                    'monto' => 'El monto no puede superar el saldo disponible de Bs '
                        . number_format($saldoDisponible, 2, '.', '')
                        . '.',
                ]);
            }

            $pago->update([
                'id_pedido' => $pedidoNuevo->id,
                'fecha_pago' => $data['fecha_pago'],
                'monto' => round((float) $data['monto'], 2),
                'tipo_pago' => $data['tipo_pago'],
                'estado_pago' => $data['estado_pago'],
                'observacion' => $data['observacion'] ?? null,
            ]);

            $this->actualizarEstadoPedido($pedidoAnteriorId);

            if ($pedidoNuevoId !== $pedidoAnteriorId) {
                $this->actualizarEstadoPedido($pedidoNuevoId);
            }
        });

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
            $this->planPagoService->anularPagoCuota($pago->id);

            return to_route('pago.index')->with(
                'success',
                'Pago de cuota anulado y plan recalculado correctamente.'
            );
        }

        DB::transaction(function () use ($pago): void {
            $pedidoId = (int) $pago->id_pedido;
            $pago->update(['state' => 'i']);
            $this->actualizarEstadoPedido($pedidoId);
        });

        return to_route('pago.index')->with(
            'success',
            'Pago eliminado exitosamente.'
        );
    }

    public function actualizarEstadoPedido(?int $pedidoId): void
    {
        if (!$pedidoId) {
            return;
        }

        $pedido = Pedido::query()
            ->where('state', 'a')
            ->find($pedidoId);

        if (!$pedido) {
            return;
        }

        if ($pedido->planPago()->where('state', 'a')->exists()) {
            $this->planPagoService->sincronizarPlan(
                (int) $pedido->planPago()->value('id')
            );

            return;
        }

        $totalPagado = (float) Pago::query()
            ->where('id_pedido', $pedidoId)
            ->whereNull('id_cuota')
            ->where('state', 'a')
            ->where('estado_pago', 'pagado')
            ->sum('monto');

        $totalPedido = (float) $pedido->total;

        if (
            $totalPedido > 0
            && round($totalPagado, 2) >= round($totalPedido, 2)
        ) {
            $pedido->update(['estado_pedido' => 'pagado']);
            return;
        }

        if ($totalPagado > 0) {
            $pedido->update(['estado_pedido' => 'pago parcial']);
            return;
        }

        if (in_array($pedido->estado_pedido, ['pagado', 'pago parcial'], true)) {
            $pedido->update(['estado_pedido' => 'pendiente']);
        }
    }
}
