<?php

namespace App\Http\Middleware;

use App\Models\BitacoraAcceso;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerificarPermiso
{
    public function handle(
        Request $request,
        Closure $next,
        string $funcionalidad,
        string $accion = 'leer'
    ): Response {
        $usuario = $request->user();

        if ($usuario === null) {
            abort(401, 'Debes iniciar sesión para acceder a este recurso.');
        }

        if (! $usuario->tienePermiso($funcionalidad, $accion)) {
            BitacoraAcceso::registrar(
                request: $request,
                evento: 'acceso_denegado',
                estado: 'denegado',
                descripcion: "Permiso requerido: {$funcionalidad}.{$accion}",
                idUsuario: (int) $usuario->id,
                email: $usuario->email
            );

            abort(
                403,
                'No tienes autorización para realizar esta operación.'
            );
        }

        return $next($request);
    }
}
