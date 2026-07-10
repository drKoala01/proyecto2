<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UsuarioController extends Controller
{
    public function index(): Response
    {
        $num = (new Contador())->contarModel(2);

        return Inertia::render('Usuario/Index', [
            'usuarios' => Usuario::query()
                ->with('rol')
                ->where('state', 'a')
                ->orderBy('id')
                ->get(),
            'roles' => Role::query()
                ->where('state', 'a')
                ->orderBy('nombre')
                ->get(),
            'num' => $num,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validarUsuario($request);

        DB::transaction(function () use ($data): void {
            $data['password'] = Hash::make($data['password']);
            unset($data['password_confirmation']);

            $data['username'] = $this->generateUsername(
                $data['username'] ?? null,
                $data['email']
            );

            $data['state'] = 'a';

            Usuario::query()->create($data);
        }, 3);

        return to_route('usuario.index')
            ->with('success', 'Usuario agregado exitosamente.');
    }

    public function update(
        Request $request,
        int $id
    ): RedirectResponse {
        $usuario = Usuario::query()
            ->where('state', 'a')
            ->findOrFail($id);

        $data = $this->validarUsuario(
            $request,
            $usuario->id,
            true
        );

        if (
            (int) $request->user()->id === (int) $usuario->id
            && (int) $data['id_rol'] !== (int) $usuario->id_rol
        ) {
            throw ValidationException::withMessages([
                'id_rol' =>
                    'No puede cambiar su propio rol desde la gestión de usuarios.',
            ]);
        }

        DB::transaction(function () use ($data, $usuario): void {
            $usuarioBloqueado = Usuario::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($usuario->id);

            $emailAnterior = mb_strtolower(
                (string) $usuarioBloqueado->email
            );

            if (! empty($data['password'])) {
                $data['password'] = Hash::make($data['password']);
            } else {
                unset($data['password']);
            }

            unset($data['password_confirmation']);

            $data['username'] = $this->generateUsername(
                $data['username'] ?? $usuarioBloqueado->username,
                $data['email'],
                $usuarioBloqueado->id
            );

            if (
                $emailAnterior !== mb_strtolower($data['email'])
            ) {
                $data['email_verified_at'] = null;
            }

            $usuarioBloqueado->update($data);
        }, 3);

        return to_route('usuario.index')
            ->with('success', 'Usuario actualizado exitosamente.');
    }

    public function destroy(
        Request $request,
        int $id
    ): RedirectResponse {
        if ((int) $request->user()->id === $id) {
            throw ValidationException::withMessages([
                'usuario' =>
                    'No puede desactivar su propia cuenta desde este módulo.',
            ]);
        }

        DB::transaction(function () use ($id): void {
            $usuario = Usuario::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            $usuario->update(['state' => 'i']);
        }, 3);

        return to_route('usuario.index')
            ->with('success', 'Usuario desactivado exitosamente.');
    }

    private function validarUsuario(
        Request $request,
        ?int $usuarioId = null,
        bool $esActualizacion = false
    ): array {
        $this->normalizarEntrada($request);

        $emailRule = Rule::unique('users', 'email');

        $usernameRule = Rule::unique('users', 'username');

        $ciRule = Rule::unique('users', 'ci');

        if ($usuarioId !== null) {
            $emailRule->ignore($usuarioId);
            $usernameRule->ignore($usuarioId);
            $ciRule->ignore($usuarioId);
        }

        $passwordRules = $esActualizacion
            ? [
                'nullable',
                'string',
                'min:8',
                'max:72',
                'confirmed',
            ]
            : [
                'required',
                'string',
                'min:8',
                'max:72',
                'confirmed',
            ];

        $data = $request->validate(
            [
                'nombre' => [
                    'bail',
                    'required',
                    'string',
                    'min:2',
                    'max:100',
                    'regex:/^[\pL\pM\s.\'-]+$/u',
                ],
                'apellido' => [
                    'nullable',
                    'string',
                    'max:100',
                    'regex:/^[\pL\pM\s.\'-]+$/u',
                ],
                'ci' => [
                    'nullable',
                    'string',
                    'min:4',
                    'max:30',
                    'regex:/^[A-Za-z0-9.\-\s]+$/',
                    $ciRule,
                ],
                'telefono' => [
                    'nullable',
                    'string',
                    'min:7',
                    'max:20',
                    'regex:/^[0-9+()\-\s]+$/',
                ],
                'email' => [
                    'bail',
                    'required',
                    'string',
                    'email:rfc',
                    'max:255',
                    $emailRule,
                ],
                'direccion' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
                'username' => [
                    'nullable',
                    'string',
                    'min:3',
                    'max:50',
                    'regex:/^[a-z0-9._-]+$/',
                    $usernameRule,
                ],
                'password' => $passwordRules,
                'password_confirmation' => [
                    $esActualizacion ? 'nullable' : 'required',
                    'string',
                    'max:72',
                ],
                'id_rol' => [
                    'bail',
                    'required',
                    'integer',
                    Rule::exists('roles', 'id')->where(
                        fn ($query) => $query->where('state', 'a')
                    ),
                ],
            ],
            [
                'nombre.required' =>
                    'Debe ingresar el nombre del usuario.',
                'nombre.string' =>
                    'El nombre debe ser texto.',
                'nombre.min' =>
                    'El nombre debe tener al menos 2 caracteres.',
                'nombre.max' =>
                    'El nombre no puede superar los 100 caracteres.',
                'nombre.regex' =>
                    'El nombre contiene caracteres no permitidos.',

                'apellido.string' =>
                    'El apellido debe ser texto.',
                'apellido.max' =>
                    'El apellido no puede superar los 100 caracteres.',
                'apellido.regex' =>
                    'El apellido contiene caracteres no permitidos.',

                'ci.string' =>
                    'El documento de identidad debe ser texto.',
                'ci.min' =>
                    'El documento de identidad debe tener al menos 4 caracteres.',
                'ci.max' =>
                    'El documento de identidad no puede superar los 30 caracteres.',
                'ci.regex' =>
                    'El documento de identidad contiene caracteres no permitidos.',
                'ci.unique' =>
                    'El documento de identidad ya está registrado.',

                'telefono.string' =>
                    'El teléfono debe ser texto.',
                'telefono.min' =>
                    'El teléfono debe tener al menos 7 caracteres.',
                'telefono.max' =>
                    'El teléfono no puede superar los 20 caracteres.',
                'telefono.regex' =>
                    'El teléfono contiene caracteres no permitidos.',

                'email.required' =>
                    'Debe ingresar el correo electrónico.',
                'email.email' =>
                    'El correo electrónico no tiene un formato válido.',
                'email.max' =>
                    'El correo electrónico no puede superar los 255 caracteres.',
                'email.unique' =>
                    'El correo electrónico ya está registrado.',

                'direccion.string' =>
                    'La dirección debe ser texto.',
                'direccion.max' =>
                    'La dirección no puede superar los 255 caracteres.',

                'username.string' =>
                    'El nombre de usuario debe ser texto.',
                'username.min' =>
                    'El nombre de usuario debe tener al menos 3 caracteres.',
                'username.max' =>
                    'El nombre de usuario no puede superar los 50 caracteres.',
                'username.regex' =>
                    'El nombre de usuario solo puede contener letras minúsculas, números, puntos, guiones y guiones bajos.',
                'username.unique' =>
                    'El nombre de usuario ya está registrado.',

                'password.required' =>
                    'Debe ingresar una contraseña.',
                'password.string' =>
                    'La contraseña no tiene un formato válido.',
                'password.min' =>
                    'La contraseña debe tener al menos 8 caracteres.',
                'password.max' =>
                    'La contraseña no puede superar los 72 caracteres.',
                'password.confirmed' =>
                    'La confirmación de la contraseña no coincide.',

                'password_confirmation.required' =>
                    'Debe confirmar la contraseña.',

                'id_rol.required' =>
                    'Debe seleccionar un rol.',
                'id_rol.integer' =>
                    'El rol seleccionado no es válido.',
                'id_rol.exists' =>
                    'El rol seleccionado no existe o está inactivo.',
            ]
        );

        return $data;
    }

    private function normalizarEntrada(Request $request): void
    {
        $request->merge([
            'nombre' => $this->normalizarTexto(
                $request->input('nombre')
            ),
            'apellido' => $this->normalizarTexto(
                $request->input('apellido')
            ),
            'ci' => $this->normalizarTexto(
                $request->input('ci')
            ),
            'telefono' => $this->normalizarTexto(
                $request->input('telefono')
            ),
            'email' => is_string($request->input('email'))
                ? mb_strtolower(trim($request->input('email')))
                : $request->input('email'),
            'direccion' => $this->normalizarTexto(
                $request->input('direccion')
            ),
            'username' => $this->normalizarUsername(
                $request->input('username')
            ),
            'password' =>
                $request->input('password') === ''
                    ? null
                    : $request->input('password'),
            'password_confirmation' =>
                $request->input('password_confirmation') === ''
                    ? null
                    : $request->input('password_confirmation'),
            'id_rol' =>
                $request->input('id_rol') === ''
                    ? null
                    : $request->input('id_rol'),
        ]);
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

    private function normalizarUsername(mixed $valor): mixed
    {
        if (! is_string($valor)) {
            return $valor;
        }

        $valor = Str::slug(trim($valor), '_');

        return $valor === '' ? null : $valor;
    }

    private function generateUsername(
        ?string $username,
        string $email,
        ?int $ignoreId = null
    ): string {
        $base = trim((string) $username);

        if ($base === '') {
            $base = explode('@', $email)[0];
        }

        $base = Str::slug($base, '_');

        if ($base === '') {
            $base = 'usuario';
        }

        $base = mb_substr($base, 0, 45);
        $candidate = $base;
        $counter = 1;

        while (
            Usuario::query()
                ->where('username', $candidate)
                ->when(
                    $ignoreId !== null,
                    fn ($query) =>
                        $query->where('id', '<>', $ignoreId)
                )
                ->exists()
        ) {
            $suffix = '_' . $counter;
            $candidate = mb_substr(
                $base,
                0,
                50 - mb_strlen($suffix)
            ) . $suffix;

            $counter++;
        }

        return $candidate;
    }
}
