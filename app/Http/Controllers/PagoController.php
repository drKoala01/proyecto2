<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Pago;
use App\Models\Pedido;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PagoController extends Controller
{
    public function index()
    {
        $num = (new Contador())->contarModel(10);

        return Inertia::render('Pago/Index', [
            'pagos' => Pago::with('pedido')
                ->where('state', 'a')
                ->orderByDesc('id')
                ->get(),

            'pedidos' => Pedido::where('state', 'a')
                ->orderByDesc('id')
                ->get(),

            'num' => $num,
        ]);
    }

    public function store(Request $request, $pedidoId = null)
    {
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
                'in:efectivo,transferencia,tarjeta,qr',
            ],

            'estado_pago' => [
                'nullable',
                'string',
                'in:pagado,pendiente',
            ],

            'observacion' => [
                'nullable',
                'string',
                'max:255',
            ],
        ], [
            'id_pedido.exists' =>
                'El pedido seleccionado no existe.',

            'fecha_pago.date' =>
                'La fecha del pago no tiene un formato válido.',

            'monto.required' =>
                'Debe ingresar el monto del pago.',

            'monto.numeric' =>
                'El monto debe ser un valor numérico.',

            'monto.min' =>
                'El monto debe ser mayor a cero.',

            'tipo_pago.required' =>
                'Debe seleccionar el tipo de pago.',

            'tipo_pago.in' =>
                'El tipo de pago seleccionado no es válido.',

            'estado_pago.in' =>
                'El estado del pago seleccionado no es válido.',

            'observacion.max' =>
                'La observación no debe superar los 255 caracteres.',
        ]);

        $pedidoIdResuelto = $pedidoId ?: ($data['id_pedido'] ?? null);

        if (!$pedidoIdResuelto) {
            throw ValidationException::withMessages([
                'id_pedido' => 'Debe seleccionar un pedido.',
            ]);
        }

        DB::transaction(function () use ($data, $pedidoIdResuelto) {
            /*
             * Se bloquea el pedido durante el registro del pago para
             * evitar que dos pagos simultáneos superen el saldo.
             */
            $pedido = Pedido::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($pedidoIdResuelto);

            $totalPagado = (float) Pago::query()
                ->where('id_pedido', $pedido->id)
                ->where('state', 'a')
                ->where('estado_pago', 'pagado')
                ->sum('monto');

            $saldoPendiente = round(
                max(
                    0,
                    (float) $pedido->total - $totalPagado
                ),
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
                        . number_format(
                            $saldoPendiente,
                            2,
                            '.',
                            ''
                        )
                        . '.',
                ]);
            }

            Pago::create([
                'id_pedido' => $pedido->id,
                'fecha_pago' =>
                    $data['fecha_pago'] ?? now()->toDateString(),

                'monto' => $monto,
                'tipo_pago' => $data['tipo_pago'],
                'estado_pago' =>
                    $data['estado_pago'] ?? 'pagado',

                'observacion' =>
                    $data['observacion'] ?? null,

                'state' => 'a',
            ]);

            $this->actualizarEstadoPedido($pedido->id);
        });

        return to_route('pedido.index')->with(
            'success',
            'Pago registrado correctamente.'
        );
    }

    public function update(Request $request, $id)
    {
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
                'in:efectivo,transferencia,tarjeta,qr',
            ],

            'estado_pago' => [
                'required',
                'string',
                'in:pagado,pendiente',
            ],

            'observacion' => [
                'nullable',
                'string',
                'max:255',
            ],
        ], [
            'id_pedido.exists' =>
                'El pedido seleccionado no existe.',

            'fecha_pago.required' =>
                'Debe ingresar la fecha del pago.',

            'fecha_pago.date' =>
                'La fecha del pago no tiene un formato válido.',

            'monto.required' =>
                'Debe ingresar el monto del pago.',

            'monto.numeric' =>
                'El monto debe ser un valor numérico.',

            'monto.min' =>
                'El monto debe ser mayor a cero.',

            'tipo_pago.required' =>
                'Debe seleccionar el tipo de pago.',

            'tipo_pago.in' =>
                'El tipo de pago seleccionado no es válido.',

            'estado_pago.required' =>
                'Debe seleccionar el estado del pago.',

            'estado_pago.in' =>
                'El estado del pago seleccionado no es válido.',

            'observacion.max' =>
                'La observación no debe superar los 255 caracteres.',
        ]);

        DB::transaction(function () use ($data, $id) {
            $pago = Pago::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            $pedidoAnteriorId = (int) $pago->id_pedido;

            $pedidoNuevoId = (int) (
                $data['id_pedido'] ?? $pedidoAnteriorId
            );

            $pedidoNuevo = Pedido::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($pedidoNuevoId);

            $montoNuevo = round(
                (float) $data['monto'],
                2
            );

            /*
             * Se calcula lo pagado excluyendo el pago que actualmente
             * está siendo editado.
             */
            $totalPagadoSinPagoActual = (float) Pago::query()
                ->where('id_pedido', $pedidoNuevo->id)
                ->where('state', 'a')
                ->where('estado_pago', 'pagado')
                ->where('id', '!=', $pago->id)
                ->sum('monto');

            $saldoDisponible = round(
                max(
                    0,
                    (float) $pedidoNuevo->total -
                    $totalPagadoSinPagoActual
                ),
                2
            );

            if (
                $data['estado_pago'] === 'pagado' &&
                $montoNuevo > $saldoDisponible
            ) {
                throw ValidationException::withMessages([
                    'monto' =>
                        'El monto no puede superar el saldo disponible de Bs '
                        . number_format(
                            $saldoDisponible,
                            2,
                            '.',
                            ''
                        )
                        . '.',
                ]);
            }

            $pago->update([
                'id_pedido' => $pedidoNuevo->id,
                'fecha_pago' => $data['fecha_pago'],
                'monto' => $montoNuevo,
                'tipo_pago' => $data['tipo_pago'],
                'estado_pago' => $data['estado_pago'],
                'observacion' =>
                    $data['observacion'] ?? null,
            ]);

            $this->actualizarEstadoPedido(
                $pedidoAnteriorId
            );

            if ($pedidoNuevoId !== $pedidoAnteriorId) {
                $this->actualizarEstadoPedido(
                    $pedidoNuevoId
                );
            }
        });

        return to_route('pago.index')->with(
            'success',
            'Pago actualizado exitosamente.'
        );
    }

    public function destroy($id)
    {
        DB::transaction(function () use ($id) {
            $pago = Pago::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            $pedidoId = (int) $pago->id_pedido;

            $pago->update([
                'state' => 'i',
            ]);

            $this->actualizarEstadoPedido(
                $pedidoId
            );
        });

        return to_route('pago.index')->with(
            'success',
            'Pago eliminado exitosamente.'
        );
    }

    public function actualizarEstadoPedido($pedidoId): void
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

        $totalPagado = (float) Pago::query()
            ->where('id_pedido', $pedidoId)
            ->where('state', 'a')
            ->where('estado_pago', 'pagado')
            ->sum('monto');

        $totalPedido = (float) $pedido->total;

        if (
            $totalPedido > 0 &&
            round($totalPagado, 2) >= round($totalPedido, 2)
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
                $pedido->estado_pedido,
                ['pagado', 'pago parcial'],
                true
            )
        ) {
            $pedido->update([
                'estado_pedido' => 'pendiente',
            ]);
        }
    }
}