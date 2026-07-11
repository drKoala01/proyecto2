<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Privilegio;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(): Response
    {
        $num = (new Contador())->contarModel(1);

        $funcionalidades = Privilegio::FUNCIONALIDADES;

        $roles = Role::query()
            ->where('state', 'a')
            ->with([
                'privilegios' => fn ($query) => $query
                    ->where('state', 'a')
                    ->orderBy('funcionalidad'),
            ])
            ->withCount([
                'usuarios as usuarios_activos_count' =>
                    fn ($query) => $query->where('state', 'a'),
            ])
            ->orderBy('id')
            ->get()
            ->map(function (Role $rol) use ($funcionalidades): array {
                $privilegios = $rol->privilegios
                    ->keyBy('funcionalidad');

                $matriz = [];

                foreach ($funcionalidades as $funcionalidad) {
                    $privilegio = $privilegios->get(
                        $funcionalidad
                    );

                    $matriz[$funcionalidad] = [
                        'leer' => (bool) (
                            $privilegio?->leer ?? false
                        ),
                        'agregar' => (bool) (
                            $privilegio?->agregar ?? false
                        ),
                        'modificar' => (bool) (
                            $privilegio?->modificar ?? false
                        ),
                        'borrar' => (bool) (
                            $privilegio?->borrar ?? false
                        ),
                    ];
                }

                return [
                    'id' => $rol->id,
                    'nombre' => $rol->nombre,
                    'descripcion' => $rol->descripcion,
                    'state' => $rol->state,
                    'usuarios_activos_count' =>
                        $rol->usuarios_activos_count,
                    'privilegios' =>
                        $rol->privilegios->values(),
                    'matriz_permisos' => $matriz,
                ];
            })
            ->values();

        return Inertia::render('Rol/Index', [
            'roles' => $roles,
            'funcionalidades' => $funcionalidades,
            'num' => $num,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validarRol($request);

        DB::transaction(function () use ($data): void {
            $nombreMinuscula = mb_strtolower($data['nombre']);

            $rol = Role::query()
                ->whereRaw(
                    'LOWER(nombre) = ?',
                    [$nombreMinuscula]
                )
                ->lockForUpdate()
                ->first();

            if ($rol !== null && $rol->state === 'a') {
                throw ValidationException::withMessages([
                    'nombre' =>
                        'Ya existe un rol activo con ese nombre.',
                ]);
            }

            if ($rol === null) {
                $rol = Role::query()->create([
                    'nombre' => $data['nombre'],
                    'descripcion' => $data['descripcion'],
                    'state' => 'a',
                ]);
            } else {
                $rol->update([
                    'nombre' => $data['nombre'],
                    'descripcion' => $data['descripcion'],
                    'state' => 'a',
                ]);
            }

            foreach (
                Privilegio::FUNCIONALIDADES as $funcionalidad
            ) {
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
        }, 3);

        return to_route('rol.index')
            ->with('success', 'Rol agregado exitosamente.');
    }

    public function update(
        Request $request,
        Role $rol
    ): RedirectResponse {
        $this->asegurarRolActivo($rol);

        $data = $this->validarRol(
            $request,
            (int) $rol->id
        );

        $rol->update([
            'nombre' => $data['nombre'],
            'descripcion' => $data['descripcion'],
        ]);

        return to_route('rol.index')
            ->with('success', 'Rol actualizado exitosamente.');
    }

    public function actualizarPermisos(
        Request $request,
        Role $rol
    ): RedirectResponse {
        $this->asegurarRolActivo($rol);

        $data = $request->validate(
            [
                'permisos' => [
                    'required',
                    'array',
                    'max:' . count(Privilegio::FUNCIONALIDADES),
                ],
                'permisos.*' => ['required', 'array'],
                'permisos.*.leer' => ['required', 'boolean'],
                'permisos.*.agregar' => ['required', 'boolean'],
                'permisos.*.modificar' => ['required', 'boolean'],
                'permisos.*.borrar' => ['required', 'boolean'],
            ],
            [
                'permisos.required' =>
                    'Debe enviar la matriz de acceso.',
                'permisos.array' =>
                    'La matriz de acceso no tiene un formato válido.',
                'permisos.max' =>
                    'La matriz contiene más funcionalidades de las permitidas.',
                'permisos.*.required' =>
                    'Falta configurar una funcionalidad.',
                'permisos.*.array' =>
                    'Uno de los permisos no tiene un formato válido.',
                'permisos.*.*.required' =>
                    'Todos los permisos deben tener un valor.',
                'permisos.*.*.boolean' =>
                    'Los permisos solamente pueden estar activados o desactivados.',
            ]
        );

        $funcionalidadesRecibidas = array_keys(
            $data['permisos']
        );

        $funcionalidadesInvalidas = array_diff(
            $funcionalidadesRecibidas,
            Privilegio::FUNCIONALIDADES
        );

        if ($funcionalidadesInvalidas !== []) {
            throw ValidationException::withMessages([
                'permisos' =>
                    'La matriz contiene funcionalidades no permitidas.',
            ]);
        }

        if (
            (int) $request->user()->id_rol === (int) $rol->id
        ) {
            $permisoRol = $data['permisos']['Rol'] ?? [];

            if (! ($permisoRol['modificar'] ?? false)) {
                throw ValidationException::withMessages([
                    'permisos' =>
                        'No puede retirar de su propio rol el permiso para modificar roles.',
                ]);
            }
        }

        DB::transaction(function () use ($data, $rol): void {
            foreach (
                Privilegio::FUNCIONALIDADES as $funcionalidad
            ) {
                $permiso =
                    $data['permisos'][$funcionalidad] ?? [];

                $agregar = (bool) (
                    $permiso['agregar'] ?? false
                );
                $modificar = (bool) (
                    $permiso['modificar'] ?? false
                );
                $borrar = (bool) (
                    $permiso['borrar'] ?? false
                );
                $leer = (bool) (
                    $permiso['leer'] ?? false
                ) || $agregar || $modificar || $borrar;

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
        }, 3);

        return to_route('rol.index')
            ->with(
                'success',
                'Matriz de acceso actualizada exitosamente.'
            );
    }

    public function destroy(
        Request $request,
        Role $rol
    ): RedirectResponse {
        $this->asegurarRolActivo($rol);

        if (
            (int) $request->user()->id_rol === (int) $rol->id
        ) {
            throw ValidationException::withMessages([
                'rol' =>
                    'No puede eliminar el rol asignado a su propia cuenta.',
            ]);
        }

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
            $rolBloqueado = Role::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($rol->id);

            $rolBloqueado->privilegios()
                ->where('state', 'a')
                ->update(['state' => 'i']);

            $rolBloqueado->update(['state' => 'i']);
        }, 3);

        return to_route('rol.index')
            ->with('success', 'Rol eliminado exitosamente.');
    }

    private function validarRol(
        Request $request,
        ?int $rolId = null
    ): array {
        $request->merge([
            'nombre' => $this->normalizarTexto(
                $request->input('nombre')
            ),
            'descripcion' => $this->normalizarTexto(
                $request->input('descripcion')
            ),
        ]);

        $data = $request->validate(
            [
                'nombre' => [
                    'bail',
                    'required',
                    'string',
                    'min:2',
                    'max:100',
                    'regex:/^[\pL\pM0-9\s._-]+$/u',
                ],
                'descripcion' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
            ],
            [
                'nombre.required' =>
                    'El nombre del rol es obligatorio.',
                'nombre.string' =>
                    'El nombre del rol debe ser texto.',
                'nombre.min' =>
                    'El nombre del rol debe tener al menos 2 caracteres.',
                'nombre.max' =>
                    'El nombre del rol no puede superar los 100 caracteres.',
                'nombre.regex' =>
                    'El nombre del rol contiene caracteres no permitidos.',
                'descripcion.string' =>
                    'La descripción debe ser texto.',
                'descripcion.max' =>
                    'La descripción no puede superar los 255 caracteres.',
            ]
        );

        $duplicado = Role::query()
            ->where('state', 'a')
            ->whereRaw(
                'LOWER(nombre) = ?',
                [mb_strtolower($data['nombre'])]
            )
            ->when(
                $rolId !== null,
                fn ($query) => $query->where(
                    'id',
                    '<>',
                    $rolId
                )
            )
            ->exists();

        if ($duplicado) {
            throw ValidationException::withMessages([
                'nombre' =>
                    'Ya existe un rol activo con ese nombre.',
            ]);
        }

        $data['descripcion'] = $data['descripcion'] ?? null;

        return $data;
    }

    private function normalizarTexto(mixed $valor): mixed
    {
        if (! is_string($valor)) {
            return $valor;
        }

        $valor = preg_replace(
            '/\s+/u',
            ' ',
            trim($valor)
        ) ?? trim($valor);

        return $valor === '' ? null : $valor;
    }

    private function asegurarRolActivo(Role $rol): void
    {
        if ($rol->state !== 'a') {
            abort(404);
        }
    }
}
