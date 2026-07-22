<?php

namespace App\Services;

use App\Models\Cuota;
use App\Models\Pago;
use App\Models\PagoFacilTransaccion;
use App\Models\Pedido;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class PagoFacilService
{
    public function generarQrPedido(Pedido $pedido): array
    {
        $pedido->loadMissing('cliente');

        $estado = mb_strtolower(
            trim((string) $pedido->estado_pedido)
        );

        if (
            $pedido->state !== 'a'
            || in_array($estado, ['cancelado', 'anulado'], true)
        ) {
            throw ValidationException::withMessages([
                'tipo_pago' =>
                    'No se puede generar un QR para un pedido inactivo, cancelado o anulado.',
            ]);
        }

        if (
            $pedido->planPago()
                ->where('state', 'a')
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'tipo_pago' =>
                    'El pedido tiene un plan activo. Debe pagar una cuota específica.',
            ]);
        }

        $pagado = (float) Pago::query()
            ->where('id_pedido', $pedido->id)
            ->whereNull('id_cuota')
            ->where('state', 'a')
            ->where('estado_pago', 'pagado')
            ->sum('monto');

        $montoObjetivo = round(
            max(0, (float) $pedido->total - $pagado),
            2
        );

        if ($montoObjetivo <= 0) {
            throw ValidationException::withMessages([
                'monto' =>
                    'El pedido ya se encuentra completamente pagado.',
            ]);
        }

        $paymentNumber = $this->paymentNumberPedido(
            (int) $pedido->id
        );

        return $this->generarQr(
            pedido: $pedido,
            cuota: null,
            paymentNumber: $paymentNumber,
            montoObjetivo: $montoObjetivo,
            concepto:
                'Pedido #' . $pedido->id
        );
    }

    public function generarQrParaCuota(Cuota $cuota): array
    {
        $cuota->loadMissing('planPago.pedido.cliente');

        $plan = $cuota->planPago;
        $pedido = $plan?->pedido;

        if (
            ! $plan
            || $plan->state !== 'a'
            || ! $pedido
            || $pedido->state !== 'a'
        ) {
            throw ValidationException::withMessages([
                'cuota_id' =>
                    'La cuota no pertenece a un plan y pedido activos.',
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
                'cuota_id' =>
                    'La cuota seleccionada ya no está pendiente de pago.',
            ]);
        }

        $montoObjetivo = round((float) $cuota->monto, 2);

        if ($montoObjetivo <= 0) {
            throw ValidationException::withMessages([
                'cuota_id' =>
                    'La cuota debe tener un monto mayor a cero.',
            ]);
        }

        $paymentNumber = $this->paymentNumberCuota(
            (int) $pedido->id,
            (int) $cuota->id
        );

        return $this->generarQr(
            pedido: $pedido,
            cuota: $cuota,
            paymentNumber: $paymentNumber,
            montoObjetivo: $montoObjetivo,
            concepto:
                'Pedido #' . $pedido->id
                . ' - Cuota #' . $cuota->numero_cuota
        );
    }

    public function modo(): string
    {
        $modo = mb_strtolower(
            trim(
                (string) config(
                    'services.pagofacil.mode',
                    'academico'
                )
            )
        );

        if ($modo === 'prueba') {
            return 'academico';
        }

        return in_array(
            $modo,
            ['real', 'academico'],
            true
        )
            ? $modo
            : 'academico';
    }

    private function generarQr(
        Pedido $pedido,
        ?Cuota $cuota,
        string $paymentNumber,
        float $montoObjetivo,
        string $concepto
    ): array {
        $this->validarConfiguracion();

        $montoSolicitado = $this->montoSolicitado(
            $montoObjetivo
        );

        $transaccion = PagoFacilTransaccion::query()->create([
            'id_pedido' => $pedido->id,
            'id_cuota' => $cuota?->id,
            'payment_number' => $paymentNumber,
            'transaction_id' => null,
            'monto_objetivo' => $montoObjetivo,
            'monto_solicitado' => $montoSolicitado,
            'monto_reportado' => null,
            'moneda' => 'BOB',
            'modo' => $this->modo(),
            'estado' => 'solicitado',
            'state' => 'a',
        ]);

        $cliente = $pedido->cliente;
        $token = $this->getAccessToken();

        $data = [
            'paymentMethod' => (int) config('services.pagofacil.payment_method', 4),
            'clientName' => $this->nombreCliente($cliente),
            'documentType' => 1,
            'documentId' => (string) (
                $cliente->ci
                ?? $cliente->id
                ?? $pedido->id
            ),
            'phoneNumber' => (string) (
                $cliente->telefono
                ?? '70000000'
            ),
            'email' =>
                $cliente->email
                ?? 'sin_correo@admin.com',
            'paymentNumber' => $paymentNumber,
            'amount' => $montoSolicitado,
            'currency' => 2,
            'clientCode' =>
                'CARLA-CLI-'
                . ($cliente->id ?? $pedido->id),
            'callbackUrl' => $this->callbackUrl(),
            'orderDetail' => [
                [
                    'serial' => $cuota?->id ?? $pedido->id,
                    'product' => $concepto,
                    'quantity' => 1,
                    'price' => $montoSolicitado,
                    'discount' => 0,
                    'total' => $montoSolicitado,
                ],
            ],
        ];

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(
                    (int) config(
                        'services.pagofacil.timeout',
                        20
                    )
                )
                ->retry(2, 300, null, false)
                ->post(
                    $this->baseUrl() . '/generate-qr',
                    $data
                );

            $values = $this->validarRespuestaQr($response);

            $transactionId = $this->extraerCadena(
                $values,
                [
                    'transactionId',
                    'TransactionId',
                    'transaccion',
                    'id',
                ]
            );

            $qrBase64 = $this->extraerCadena(
                $values,
                [
                    'qrBase64',
                    'qr',
                    'qrImage',
                    'image',
                ]
            );

            if ($transactionId === null) {
                throw new RuntimeException(
                    'PagoFácil no devolvió el identificador de la transacción.'
                );
            }

            if ($qrBase64 === null) {
                throw new RuntimeException(
                    'PagoFácil no devolvió la imagen QR.'
                );
            }

            $transaccion->update([
                'transaction_id' => $transactionId,
                'estado' => 'qr_generado',
                'qr_generado_at' => now(),
            ]);

            if ($cuota) {
                $cuota->update([
                    'pagofacil_transaction_id' =>
                        $transactionId,
                ]);
            } else {
                $pedido->update([
                    'pagofacil_transaction_id' =>
                        $transactionId,
                ]);
            }

            return [
                ...$values,
                'qrBase64' => $qrBase64,
                'transactionId' => $transactionId,
                'paymentNumber' => $paymentNumber,
                'montoObjetivo' => $montoObjetivo,
                'montoSolicitado' => $montoSolicitado,
                'modo' => $this->modo(),
            ];
        } catch (Throwable $exception) {
            $transaccion->update([
                'estado' => 'error_generacion',
            ]);

            Log::error(
                'Error al generar QR de PagoFácil.',
                [
                    'transaccion_local_id' => $transaccion->id,
                    'pedido_id' => $pedido->id,
                    'cuota_id' => $cuota?->id,
                    'exception' => $exception->getMessage(),
                ]
            );

            throw $exception;
        }
    }

    private function getAccessToken(): string
    {
        $this->validarConfiguracion();

        $ttl = max(
            60,
            (int) config(
                'services.pagofacil.token_cache_seconds',
                600
            )
        );

        return Cache::remember(
            'pagofacil_access_token',
            $ttl,
            function (): string {
                $response = Http::withHeaders([
                    'tcTokenService' =>
                        config(
                            'services.pagofacil.service_token'
                        ),
                    'tcTokenSecret' =>
                        config(
                            'services.pagofacil.secret_token'
                        ),
                ])
                    ->acceptJson()
                    ->timeout(
                        (int) config(
                            'services.pagofacil.timeout',
                            20
                        )
                    )
                    ->retry(2, 300, null, false)
                    ->post(
                        $this->baseUrl() . '/login'
                    );

                if (! $response->successful()) {
                    throw new RuntimeException(
                        'PagoFácil rechazó la autenticación.'
                    );
                }

                if (
                    $response->json('error') !== null
                    && (int) $response->json('error') !== 0
                ) {
                    throw new RuntimeException(
                        'PagoFácil devolvió un error de autenticación.'
                    );
                }

                $token = $response->json(
                    'values.accessToken'
                );

                if (! is_string($token) || trim($token) === '') {
                    throw new RuntimeException(
                        'PagoFácil no devolvió un token de acceso válido.'
                    );
                }

                return trim($token);
            }
        );
    }

    private function validarRespuestaQr(

    Response $response

): array {

    $payload = $response->json();



    if (! $response->successful()) {

        Log::error(

            'PagoFácil rechazó la solicitud generate-qr.',

            [

                'http_status' => $response->status(),

                'content_type' =>

                    $response->header('Content-Type'),

                'respuesta' =>

                    is_array($payload)

                        ? $payload

                        : Str::limit(

                            $response->body(),

                            2000

                        ),

            ]

        );



        throw new RuntimeException(

            'PagoFácil no pudo generar el QR. HTTP '

            . $response->status()

        );

    }



    if (

        data_get($payload, 'error') !== null

        && (int) data_get($payload, 'error') !== 0

    ) {

        Log::error(

            'PagoFácil respondió con error al generar el QR.',

            [

                'http_status' => $response->status(),

                'respuesta' => $payload,

            ]

        );



        throw new RuntimeException(

            (string) (

                data_get($payload, 'message')

                ?? data_get($payload, 'mensaje')

                ?? 'PagoFácil devolvió un error al generar el QR.'

            )

        );

    }



    $values = data_get($payload, 'values');



    if (! is_array($values)) {

        Log::error(

            'Respuesta inválida de PagoFácil al generar QR.',

            [

                'http_status' => $response->status(),

                'respuesta' => $payload,

            ]

        );



        throw new RuntimeException(

            'La respuesta de PagoFácil no tiene un formato válido.'

        );

    }



    return $values;

}

    private function montoSolicitado(
        float $montoObjetivo
    ): float {
        if ($this->modo() === 'real') {
            return round($montoObjetivo, 2);
        }

        $montoPrueba = round(
            (float) config(
                'services.pagofacil.test_amount',
                0.01
            ),
            2
        );

        if ($montoPrueba <= 0) {
            throw new RuntimeException(
                'El monto académico de PagoFácil debe ser mayor a cero.'
            );
        }

        return min($montoPrueba, $montoObjetivo);
    }

    private function callbackUrl(): string
    {
        $url = trim(
            (string) config(
                'services.pagofacil.callback_url'
            )
        );

        $token = trim(
            (string) config(
                'services.pagofacil.callback_token'
            )
        );

        if ($url === '') {
            $url = route('pagofacil.callback');
        }

        if ($token === '') {
            throw new RuntimeException(
                'Debe configurar PAGOFACIL_CALLBACK_TOKEN.'
            );
        }

        $separator = str_contains($url, '?')
            ? '&'
            : '?';

        return $url
            . $separator
            . 'token='
            . rawurlencode($token);
    }

    private function validarConfiguracion(): void
    {
        foreach (
            [
                'service_token',
                'secret_token',
                'base_url',
                'callback_token',
            ]
            as $clave
        ) {
            if (
                trim(
                    (string) config(
                        "services.pagofacil.{$clave}"
                    )
                ) === ''
            ) {
                throw new RuntimeException(
                    "Falta configurar services.pagofacil.{$clave}."
                );
            }
        }
    }

    private function baseUrl(): string
    {
        return rtrim(
            (string) config(
                'services.pagofacil.base_url'
            ),
            '/'
        );
    }

    private function paymentNumberPedido(
        int $pedidoId
    ): string {
        return sprintf(
            'P%d-%s',
            $pedidoId,
            Str::upper(Str::random(12))
        );
    }

    private function paymentNumberCuota(
        int $pedidoId,
        int $cuotaId
    ): string {
        return sprintf(
            'P%d-C%d-%s',
            $pedidoId,
            $cuotaId,
            Str::upper(Str::random(8))
        );
    }

    private function nombreCliente(mixed $cliente): string
    {
        if (! $cliente) {
            return 'Cliente Distribuidora Carla';
        }

        $nombre = trim(
            ($cliente->nombre ?? '')
            . ' '
            . ($cliente->apellido ?? '')
        );

        return $nombre !== ''
            ? $nombre
            : (
                $cliente->email
                ?? 'Cliente Distribuidora Carla'
            );
    }

    private function extraerCadena(
        array $data,
        array $claves
    ): ?string {
        foreach ($claves as $clave) {
            $valor = data_get($data, $clave);

            if (
                is_scalar($valor)
                && trim((string) $valor) !== ''
            ) {
                return trim((string) $valor);
            }
        }

        return null;
    }
}
