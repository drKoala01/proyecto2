<?php

namespace App\Services;

use App\Models\Pedido;
use App\Models\PlanPago;
use App\Models\User;
use App\Notifications\NuevoPedidoParaVendedorNotification;
use App\Notifications\PlanPagoHabilitadoNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;

class NotificacionSistemaService
{
    /**
     * Notifica a vendedores activos que pueden crear planes de pago.
     * Solo se ejecuta para pedidos originados por Cliente o Promotor.
     */
    public function notificarPedidoCreado(
        Pedido $pedido,
        User $actor
    ): void {
        $origen = $this->rolNormalizado($actor);

        if (! in_array($origen, ['cliente', 'promotor'], true)) {
            return;
        }

        $pedido->loadMissing('cliente');

        $vendedores = User::query()
            ->where('state', 'a')
            ->whereHas('rol', function ($query): void {
                $query
                    ->where('roles.state', 'a')
                    ->whereRaw("LOWER(TRIM(roles.nombre)) = 'vendedor'")
                    ->whereHas('privilegios', function ($privilegios): void {
                        $privilegios
                            ->where('funcionalidad', 'PlanPago')
                            ->where('state', 'a')
                            ->where('agregar', true);
                    })
                    ->whereHas('privilegios', function ($privilegios): void {
                        $privilegios
                            ->where('funcionalidad', 'Pedido')
                            ->where('state', 'a')
                            ->where('leer', true);
                    });
            })
            ->orderBy('id')
            ->get();

        foreach ($vendedores as $vendedor) {
            $this->guardarUnica(
                $vendedor,
                new NuevoPedidoParaVendedorNotification(
                    $pedido,
                    $actor,
                    $origen
                ),
                sprintf(
                    'pedido-creado:%d:vendedor:%d',
                    $pedido->id,
                    $vendedor->id
                )
            );
        }
    }

    /**
     * Notifica al cliente propietario cuando se crea su plan de pago.
     */
    public function notificarPlanHabilitado(
        PlanPago $plan,
        User $actor
    ): void {
        $plan->loadMissing('pedido.cliente');
        $cliente = $plan->pedido?->cliente;

        if (! $cliente || $cliente->state !== 'a') {
            return;
        }

        $this->guardarUnica(
            $cliente,
            new PlanPagoHabilitadoNotification($plan, $actor),
            sprintf(
                'plan-habilitado:%d:cliente:%d',
                $plan->id,
                $cliente->id
            )
        );
    }

    /**
     * @return array{
     *     no_leidas: int,
     *     items: array<int, array<string, mixed>>
     * }
     */
    public function resumen(User $usuario, int $limite = 10): array
    {
        $items = $usuario->notifications()
            ->latest('created_at')
            ->limit($limite)
            ->get()
            ->map(function ($notificacion): array {
                $data = is_array($notificacion->data)
                    ? $notificacion->data
                    : [];

                return [
                    'id' => (string) $notificacion->id,
                    'tipo' => (string) ($data['tipo'] ?? 'general'),
                    'titulo' => (string) (
                        $data['titulo'] ?? 'Notificación'
                    ),
                    'mensaje' => (string) ($data['mensaje'] ?? ''),
                    'icono' => (string) (
                        $data['icono'] ?? 'fas fa-bell'
                    ),
                    'url' => (string) ($data['url'] ?? '#'),
                    'leida' => $notificacion->read_at !== null,
                    'creada_hace' => $notificacion->created_at
                        ? $notificacion->created_at->diffForHumans()
                        : '',
                    'created_at' => $notificacion->created_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();

        return [
            'no_leidas' => $usuario->unreadNotifications()->count(),
            'items' => $items,
        ];
    }

    private function guardarUnica(
        User $destinatario,
        Notification $notificacion,
        string $claveEvento
    ): void {
        $data = method_exists($notificacion, 'toDatabase')
            ? $notificacion->toDatabase($destinatario)
            : $notificacion->toArray($destinatario);

        $ahora = now();

        DB::table('notifications')->insertOrIgnore([
            'id' => $this->uuidDeterministico($claveEvento),
            'type' => $notificacion::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $destinatario->id,
            'data' => json_encode(
                $data,
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_THROW_ON_ERROR
            ),
            'read_at' => null,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
    }

    private function rolNormalizado(User $usuario): string
    {
        $usuario->loadMissing('rol');

        return mb_strtolower(trim((string) $usuario->rol?->nombre));
    }

    /**
     * Genera un UUID v5 estable para que insertOrIgnore evite duplicados.
     */
    private function uuidDeterministico(string $valor): string
    {
        $hex = sha1('distribuidora-carla|' . $valor);
        $hex = substr($hex, 0, 32);
        $hex[12] = '5';
        $hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }
}
