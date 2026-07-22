<?php

namespace App\Http\Middleware;

use App\Services\MenuDinamicoService;
use App\Services\NotificacionSistemaService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $usuario = $request->user();

        if ($usuario !== null) {
            $usuario->loadMissing('rol');
        }

        $privilegios = collect();

        if ($usuario?->rol?->state === 'a') {
            $privilegios = $usuario->rol
                ->privilegios()
                ->where('state', 'a')
                ->get();
        }

        $menu = app(MenuDinamicoService::class)->paraUsuario(
            $usuario,
            $privilegios
        );

        $notificaciones = $usuario !== null
            ? app(NotificacionSistemaService::class)->resumen($usuario)
            : [
                'no_leidas' => 0,
                'items' => [],
            ];

        $contadorPagina = [
            'clave' => $request->attributes->get('contador.clave'),
            'nombre' => $request->attributes->get(
                'contador.nombre',
                'Página actual'
            ),
            'visitas' => (int) $request->attributes->get(
                'contador.visitas',
                0
            ),
        ];

        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $usuario,
                'privilegios' => $privilegios
                    ->mapWithKeys(fn ($privilegio) => [
                        $privilegio->funcionalidad => [
                            'leer' => (bool) $privilegio->leer,
                            'agregar' => (bool) $privilegio->agregar,
                            'modificar' => (bool) $privilegio->modificar,
                            'borrar' => (bool) $privilegio->borrar,
                        ],
                    ])
                    ->all(),
                'menu' => $menu,
                'notificaciones' => $notificaciones,
            ],
            'contadorPagina' => $contadorPagina,

            /* Compatibilidad con las vistas y controladores anteriores. */
            'num' => $contadorPagina['visitas'],
            'visitas' => $contadorPagina['visitas'],

            'assetUrl' => asset('/'),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ]);
    }
}
