<?php

namespace App\Notifications;

use App\Models\PlanPago;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PlanPagoHabilitadoNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly PlanPago $plan,
        private readonly User $actor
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
        $pedido = $this->plan->pedido;
        $montoCuota = number_format(
            (float) $this->plan->monto_cuota,
            2,
            '.',
            ''
        );

        return [
            'tipo' => 'plan_pago_habilitado',
            'titulo' => 'Tu plan de pago fue habilitado',
            'mensaje' => sprintf(
                'El pedido #%d ya tiene un plan de %d cuota(s) de Bs %s.',
                $pedido->id,
                $this->plan->cantidad_cuotas,
                $montoCuota
            ),
            'icono' => 'fas fa-file-invoice-dollar',
            'url' => route(
                'mis-cuotas.index',
                ['pedido' => $pedido->id],
                false
            ),
            'pedido_id' => (int) $pedido->id,
            'plan_pago_id' => (int) $this->plan->id,
            'cantidad_cuotas' => (int) $this->plan->cantidad_cuotas,
            'monto_cuota' => round((float) $this->plan->monto_cuota, 2),
            'actor_id' => (int) $this->actor->id,
            'actor_nombre' => $this->actor->name,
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
