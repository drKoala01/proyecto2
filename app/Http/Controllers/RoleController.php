<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Privilegio;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(): Response
    {
        $num = (new Contador())->contarModel(1);

        $roles = Role::query()
            ->where('state', 'a')
            ->with([
                'privilegios' => fn ($query) => $query
                    ->where('state', 'a')
                    ->orderBy('funcionalidad'),
            ])
            ->withCount([
                'usuarios as usuarios_activos_count' => fn ($query) =>
                    $query->where('state', 'a'),
            ])
            ->orderBy('id')
            ->get();

        return Inertia::render('Rol/Index', [
            'roles' => $roles,
            'funcionalidades' => Privilegio::FUNCIONALIDADES,
            'num' => $num,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ], $this->mensajesValidacion());

        DB::transaction(function () use ($data): void {
            $nombreNormalizado = trim($data['nombre']);

            $rol = Role::query()
                ->whereRaw('LOWER(nombre) = ?', [
                    mb_strtolower($nombreNormalizado),
                ])
                ->lockForUpdate()
                ->first();

            if ($rol !== null && $rol->state === 'a') {
                throw ValidationException::withMessages([
                    'nombre' => 'Ya existe un rol activo con ese nombre.',
                ]);
            }

            if ($rol === null) {
                $rol = Role::query()->create([
                    'nombre' => $nombreNormalizado,
                    'descripcion' => $data['descripcion'] ?? null,
                    'state' => 'a',
                ]);
            } else {
                $rol->update([
                    'nombre' => $nombreNormalizado,
                    'descripcion' => $data['descripcion'] ?? null,
                    'state' => 'a',
                ]);
            }

            foreach (Privilegio::FUNCIONALIDADES as $funcionalidad) {
                Privilegio::query()->updateOrCreate(
                    [
                        'id_rol' => $rol->id,
                        'funcionalidad' => $funcionalidad,
                    ],
                    [
                        'leer' => false,
                        'agregar' => false,
                        'modificar' => false,
                        'borrar' => false,
                        'state' => 'a',
                    ]
                );
            }
        });

        return to_route('rol.index')
            ->with('success', 'Rol agregado exitosamente.');
    }

    public function update(
        Request $request,
        Role $rol
    ): RedirectResponse {
        $data = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:100',
                Rule::unique('roles', 'nombre')->ignore($rol->id),
            ],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ], $this->mensajesValidacion());

        $rol->update([
            'nombre' => trim($data['nombre']),
            'descripcion' => $data['descripcion'] ?? null,
        ]);

        return to_route('rol.index')
            ->with('success', 'Rol actualizado exitosamente.');
    }

    public function actualizarPermisos(
        Request $request,
        Role $rol
    ): RedirectResponse {
        $data = $request->validate([
            'permisos' => ['required', 'array'],
            'permisos.*' => ['array'],
            'permisos.*.leer' => ['required', 'boolean'],
            'permisos.*.agregar' => ['required', 'boolean'],
            'permisos.*.modificar' => ['required', 'boolean'],
            'permisos.*.borrar' => ['required', 'boolean'],
        ], [
            'permisos.required' => 'Debes enviar la matriz de acceso.',
            'permisos.*.*.boolean' =>
                'Los permisos solamente pueden estar activados o desactivados.',
        ]);

        $funcionalidadesRecibidas = array_keys($data['permisos']);
        $funcionalidadesInvalidas = array_diff(
            $funcionalidadesRecibidas,
            Privilegio::FUNCIONALIDADES
        );

        if ($funcionalidadesInvalidas !== []) {
            throw ValidationException::withMessages([
                'permisos' => 'La matriz contiene funcionalidades no permitidas.',
            ]);
        }

        if ((int) $request->user()->id_rol === (int) $rol->id) {
            $permisoRol = $data['permisos']['Rol'] ?? [];

            if (! ($permisoRol['modificar'] ?? false)) {
                throw ValidationException::withMessages([
                    'permisos' =>
                        'No puedes retirar de tu propio rol el permiso para modificar roles.',
                ]);
            }
        }

        DB::transaction(function () use ($data, $rol): void {
            foreach (Privilegio::FUNCIONALIDADES as $funcionalidad) {
                $permiso = $data['permisos'][$funcionalidad] ?? [];

                $agregar = (bool) ($permiso['agregar'] ?? false);
                $modificar = (bool) ($permiso['modificar'] ?? false);
                $borrar = (bool) ($permiso['borrar'] ?? false);
                $leer = (bool) ($permiso['leer'] ?? false)
                    || $agregar
                    || $modificar
                    || $borrar;

                Privilegio::query()->updateOrCreate(
                    [
                        'id_rol' => $rol->id,
                        'funcionalidad' => $funcionalidad,
                    ],
                    [
                        'leer' => $leer,
                        'agregar' => $agregar,
                        'modificar' => $modificar,
                        'borrar' => $borrar,
                        'state' => 'a',
                    ]
                );
            }
        });

        return to_route('rol.index')
            ->with('success', 'Matriz de acceso actualizada exitosamente.');
    }

    public function destroy(Role $rol): RedirectResponse
    {
        $usuariosActivos = $rol->usuarios()
            ->where('state', 'a')
            ->count();

        if ($usuariosActivos > 0) {
            throw ValidationException::withMessages([
                'rol' =>
                    "No se puede eliminar el rol porque tiene {$usuariosActivos} usuario(s) activo(s).",
            ]);
        }

        DB::transaction(function () use ($rol): void {
            $rol->privilegios()->update(['state' => 'i']);
            $rol->update(['state' => 'i']);
        });

        return to_route('rol.index')
            ->with('success', 'Rol eliminado exitosamente.');
    }

    private function mensajesValidacion(): array
    {
        return [
            'nombre.required' => 'El nombre del rol es obligatorio.',
            'nombre.string' => 'El nombre del rol debe ser texto.',
            'nombre.max' => 'El nombre no puede superar los 100 caracteres.',
            'nombre.unique' => 'Ya existe un rol con ese nombre.',
            'descripcion.string' => 'La descripción debe ser texto.',
            'descripcion.max' =>
                'La descripción no puede superar los 255 caracteres.',
        ];
    }
}
