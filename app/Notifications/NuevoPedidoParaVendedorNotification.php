<?php

namespace App\Notifications;

use App\Models\Pedido;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NuevoPedidoParaVendedorNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Pedido $pedido,
        private readonly User $actor,
        private readonly string $origen
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $cliente = $this->pedido->cliente;
        $clienteNombre = $cliente?->name ?? 'Cliente sin nombre';
        $actorNombre = $this->actor->name;
        $total = number_format((float) $this->pedido->total, 2, '.', '');

        $mensaje = $this->origen === 'promotor'
            ? sprintf(
                '%s registró el pedido #%d para %s por Bs %s.',
                $actorNombre,
                $this->pedido->id,
                $clienteNombre,
                $total
            )
            : sprintf(
                '%s creó el pedido #%d por Bs %s.',
                $clienteNombre,
                $this->pedido->id,
                $total
            );

        return [
            'tipo' => 'pedido_pendiente_plan',
            'titulo' => 'Nuevo pedido pendiente de plan',
            'mensaje' => $mensaje,
            'icono' => 'fas fa-shopping-cart',
            'url' => route(
                'pedido.index',
                ['plan' => $this->pedido->id],
                false
            ),
            'pedido_id' => (int) $this->pedido->id,
            'cliente_id' => $cliente?->id !== null
                ? (int) $cliente->id
                : null,
            'cliente_nombre' => $clienteNombre,
            'actor_id' => (int) $this->actor->id,
            'actor_nombre' => $actorNombre,
            'origen' => $this->origen,
            'total' => round((float) $this->pedido->total, 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
