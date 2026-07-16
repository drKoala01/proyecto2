<?php

namespace App\Services;

use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class MenuDinamicoService
{
    /**
     * Construye el menú autorizado del usuario a partir de la base de datos.
     *
     * @param Collection<int, mixed>|null $privilegios
     * @return array<int, array<string, mixed>>
     */
    public function paraUsuario(
        ?User $usuario,
        ?Collection $privilegios = null
    ): array {
        if (
            $usuario === null
            || $usuario->state !== 'a'
            || ! Schema::hasTable('menu_items')
        ) {
            return [];
        }

        $usuario->loadMissing('rol');

        if ($usuario->rol?->state !== 'a') {
            return [];
        }

        $privilegios ??= $usuario->rol
            ->privilegios()
            ->where('state', 'a')
            ->get();

        $funcionalidadesPermitidas = $privilegios
            ->filter(fn ($privilegio) => (bool) $privilegio->leer)
            ->pluck('funcionalidad')
            ->flip();

        return MenuItem::query()
            ->whereNull('parent_id')
            ->where('state', 'a')
            ->with([
                'children' => fn ($query) => $query
                    ->where('state', 'a')
                    ->orderBy('orden')
                    ->orderBy('id'),
            ])
            ->orderBy('orden')
            ->orderBy('id')
            ->get()
            ->map(function (MenuItem $item) use (
                $funcionalidadesPermitidas
            ): ?array {
                $children = $item->children
                    ->filter(fn (MenuItem $child) =>
                        $this->estaAutorizado(
                            $child,
                            $funcionalidadesPermitidas
                        )
                        && $this->tieneRutaValida($child)
                    )
                    ->map(fn (MenuItem $child) =>
                        $this->serializar($child)
                    )
                    ->values()
                    ->all();

                if ($children !== []) {
                    return $this->serializar($item, $children);
                }

                if (
                    ! $this->estaAutorizado(
                        $item,
                        $funcionalidadesPermitidas
                    )
                    || ! $this->tieneRutaValida($item)
                ) {
                    return null;
                }

                return $this->serializar($item);
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param Collection<string, int> $permitidas
     */
    private function estaAutorizado(
        MenuItem $item,
        Collection $permitidas
    ): bool {
        return $item->funcionalidad === null
            || $permitidas->has($item->funcionalidad);
    }

    private function tieneRutaValida(MenuItem $item): bool
    {
        return $item->route_name !== null
            && Route::has($item->route_name);
    }

    /**
     * @param array<int, array<string, mixed>> $children
     * @return array<string, mixed>
     */
    private function serializar(
        MenuItem $item,
        array $children = []
    ): array {
        $ruta = null;

        if ($item->route_name !== null && Route::has($item->route_name)) {
            $ruta = route($item->route_name, absolute: false);
        }

        return [
            'id' => (int) $item->id,
            'clave' => $item->clave,
            'nombre' => $item->nombre,
            'funcionalidad' => $item->funcionalidad,
            'icono' => $item->icono,
            'orden' => (int) $item->orden,
            'ruta' => $ruta,
            'active_path' => $item->active_path ?: $ruta,
            'children' => $children,
        ];
    }
}
