<?php

namespace App\Http\Controllers;

use App\Services\NotificacionSistemaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificacionController extends Controller
{
    public function resumen(
        Request $request,
        NotificacionSistemaService $service
    ): JsonResponse {
        return response()->json(
            $service->resumen($request->user())
        );
    }

    public function marcarLeida(
        Request $request,
        string $notificacion
    ): RedirectResponse {
        $registro = $request->user()
            ->notifications()
            ->whereKey($notificacion)
            ->firstOrFail();

        if ($registro->read_at === null) {
            $registro->markAsRead();
        }

        return back();
    }

    public function marcarTodasLeidas(Request $request): RedirectResponse
    {
        $ahora = now();

        $request->user()
            ->unreadNotifications()
            ->update([
                'read_at' => $ahora,
                'updated_at' => $ahora,
            ]);

        return back();
    }
}
