<?php

namespace App\Http\Controllers;

use App\Models\Pago;
use App\Models\Pedido;
use App\Services\PlanPagoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PagoFacilWebHookController extends Controller
{
    public function __construct(
        protected PlanPagoService $planPagoService
    ) {
    }

    public function callback(Request $request): JsonResponse
    {
        Log::info('Webhook PagoFácil recibido:', $request->all());

        $data = $request->all();
        $pedidoID = $data['PedidoID']
            ?? $data['pedidoID']
            ?? $data['pedidoId']
            ?? $data['paymentNumber']
            ?? null;

        $estado = (int) (
            $data['Estado']
            ?? $data['estado']
            ?? $data['status']
            ?? 2
        );

        $transaccion = $data['TransactionId']
            ?? $data['transactionId']
            ?? $data['Transaccion']
            ?? null;

        if (!$pedidoID) {
            return response()->json([
                'error' => 1,
                'status' => 0,
                'message' => 'No se recibió el identificador del pedido.',
            ], 422);
        }

        if ($estado !== 2) {
            return response()->json([
                'error' => 0,
                'status' => 1,
                'message' => "Callback recibido para {$pedidoID}, estado PagoFácil {$estado}; no se marca como pagado.",
            ]);
        }

        if (preg_match('/P(\d+)-C(\d+)/', (string) $pedidoID, $matches)) {
            return $this->registrarPagoCuota(
                (int) $matches[1],
                (int) $matches[2],
                $transaccion,
                (string) $pedidoID
            );
        }

        if (preg_match('/P(\d+)/', (string) $pedidoID, $matches)) {
            return $this->registrarPagoPedido(
                (int) $matches[1],
                $transaccion,
                (string) $pedidoID
            );
        }

        return response()->json([
            'error' => 1,
            'status' => 0,
            'message' => "Formato de PedidoID no reconocido: {$pedidoID}",
        ], 422);
    }

    private function registrarPagoPedido(
        int $pedidoId,
        ?string $transaccion,
        string $pedidoID
    ): JsonResponse {
        $pedido = Pedido::query()
            ->where('state', 'a')
            ->find($pedidoId);

        if (!$pedido) {
            return response()->json([
                'error' => 1,
                'status' => 0,
                'message' => "No se encontró el pedido {$pedidoId}.",
            ], 404);
        }

        if ($pedido->planPago()->where('state', 'a')->exists()) {
            return response()->json([
                'error' => 1,
                'status' => 0,
                'message' => 'El pedido tiene un plan activo; debe pagarse una cuota específica.',
            ], 422);
        }

        DB::transaction(function () use (
            $pedido,
            $transaccion,
            $pedidoID
        ): void {
            Pago::firstOrCreate(
                [
                    'id_pedido' => $pedido->id,
                    'id_cuota' => null,
                    'tipo_pago' => 'qr',
                    'observacion' => 'PagoFácil ' . $pedidoID,
                    'state' => 'a',
                ],
                [
                    'fecha_pago' => now()->toDateString(),
                    'monto' => $pedido->total,
                    'estado_pago' => 'pagado',
                ]
            );

            $pedido->update([
                'estado_pedido' => 'pagado',
                'pagofacil_transaction_id' => $transaccion
                    ?: $pedido->pagofacil_transaction_id,
            ]);
        });

        return response()->json([
            'error' => 0,
            'status' => 1,
            'message' => "Pago registrado para pedido {$pedidoId}.",
        ]);
    }

    private function registrarPagoCuota(
        int $pedidoId,
        int $cuotaId,
        ?string $transaccion,
        string $pedidoID
    ): JsonResponse {
        try {
            $this->planPagoService->registrarPagoCuota(
                $cuotaId,
                $pedidoId,
                'qr',
                'PagoFácil ' . $pedidoID,
                $transaccion
            );
        } catch (ValidationException $exception) {
            return response()->json([
                'error' => 1,
                'status' => 0,
                'message' => collect($exception->errors())
                    ->flatten()
                    ->first() ?? 'No fue posible registrar el pago de la cuota.',
            ], 422);
        }

        return response()->json([
            'error' => 0,
            'status' => 1,
            'message' => "Pago registrado para cuota {$cuotaId} del pedido {$pedidoId}.",
        ]);
    }
}
