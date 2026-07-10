<?php

namespace App\Http\Middleware;

use App\Models\Contador;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ContarVisitaPagina
{
    public function handle(Request $request, Closure $next): Response
    {
        $clave = $this->obtenerClavePagina($request);

        if ($clave === null || ! $this->debeContar($request)) {
            return $next($request);
        }

        $contador = Contador::prepararPagina($clave);
        $visitaMostrada = (int) $contador->visitas + 1;

        $request->attributes->set('contador.id', (int) $contador->id);
        $request->attributes->set('contador.clave', $clave);
        $request->attributes->set('contador.nombre', $contador->nombre);
        $request->attributes->set('contador.visitas', $visitaMostrada);

        $response = $next($request);

        if ($this->respuestaRepresentaPagina($response)) {
            try {
                Contador::incrementarPagina((int) $contador->id);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $response;
    }

    private function debeContar(Request $request): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }

        if (
            $request->headers->get('Purpose') === 'prefetch'
            || $request->headers->get('Sec-Purpose') === 'prefetch'
        ) {
            return false;
        }

        return ! $request->routeIs(
            'dashboard',
            'cargarEstilo'
        );
    }

    private function obtenerClavePagina(Request $request): ?string
    {
        $nombreRuta = $request->route()?->getName();

        if (is_string($nombreRuta) && $nombreRuta !== '') {
            return $nombreRuta;
        }

        return $request->path() === '/'
            ? 'landing'
            : null;
    }

    private function respuestaRepresentaPagina(Response $response): bool
    {
        return $response->getStatusCode() === Response::HTTP_OK;
    }
}
