<?php

namespace App\Http\Middleware;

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
            ],
            'visitas' => $request->session()->get('visitas', 0),
            'assetUrl' => asset('/'),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ]);
    }
}
