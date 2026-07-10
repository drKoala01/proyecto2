<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('Profile', [
            'user' => $request->user()->load('rol'),
        ]);
    }

    public function update(
        Request $request
    ): RedirectResponse {
        $user = $request->user();

        $this->normalizarEntrada($request);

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
                    Rule::unique('users', 'ci')
                        ->ignore($user->id),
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
                    Rule::unique('users', 'email')
                        ->ignore($user->id),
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
                    Rule::unique('users', 'username')
                        ->ignore($user->id),
                ],
                'current_password' => [
                    'nullable',
                    'required_with:password',
                    'current_password',
                ],
                'password' => [
                    'nullable',
                    'string',
                    'min:8',
                    'max:72',
                    'confirmed',
                ],
                'password_confirmation' => [
                    'nullable',
                    'string',
                    'max:72',
                ],
            ],
            $this->mensajesValidacion()
        );

        DB::transaction(function () use ($data, $user): void {
            $usuario = Usuario::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($user->id);

            $emailAnterior = mb_strtolower(
                (string) $usuario->email
            );

            $actualizacion = [
                'nombre' => $data['nombre'],
                'apellido' => $data['apellido'] ?? null,
                'ci' => $data['ci'] ?? null,
                'telefono' => $data['telefono'] ?? null,
                'email' => $data['email'],
                'direccion' => $data['direccion'] ?? null,
                'username' => $this->generateUsername(
                    $data['username'] ?? $usuario->username,
                    $data['email'],
                    (int) $usuario->id
                ),
            ];

            if (! empty($data['password'])) {
                $actualizacion['password'] = Hash::make(
                    $data['password']
                );
            }

            if (
                $emailAnterior !== mb_strtolower($data['email'])
            ) {
                $actualizacion['email_verified_at'] = null;
            }

            $usuario->update($actualizacion);
        }, 3);

        return to_route('profile.edit')
            ->with(
                'success',
                'Perfil actualizado exitosamente.'
            );
    }

    public function destroy(
        Request $request
    ): RedirectResponse {
        $request->validateWithBag(
            'userDeletion',
            [
                'password' => [
                    'required',
                    'current_password',
                ],
            ],
            [
                'password.required' =>
                    'Debe ingresar su contraseña actual.',
                'password.current_password' =>
                    'La contraseña actual no es correcta.',
            ]
        );

        DB::transaction(function () use ($request): void {
            $usuario = Usuario::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($request->user()->id);

            $usuario->forceFill([
                'state' => 'i',
                'remember_token' => null,
            ])->save();
        }, 3);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')
            ->with(
                'success',
                'La cuenta fue desactivada correctamente.'
            );
    }

    private function normalizarEntrada(
        Request $request
    ): void {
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
            'current_password' =>
                $request->input('current_password') === ''
                    ? null
                    : $request->input('current_password'),
            'password' =>
                $request->input('password') === ''
                    ? null
                    : $request->input('password'),
            'password_confirmation' =>
                $request->input('password_confirmation') === ''
                    ? null
                    : $request->input('password_confirmation'),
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

    private function normalizarUsername(
        mixed $valor
    ): mixed {
        if (! is_string($valor)) {
            return $valor;
        }

        $valor = Str::slug(trim($valor), '_');

        return $valor === '' ? null : $valor;
    }

    private function generateUsername(
        ?string $username,
        string $email,
        int $ignoreId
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
                ->where('id', '<>', $ignoreId)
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

    private function mensajesValidacion(): array
    {
        return [
            'nombre.required' =>
                'Debe ingresar su nombre.',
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
                'Debe ingresar su correo electrónico.',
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

            'current_password.required_with' =>
                'Debe ingresar su contraseña actual para establecer una contraseña nueva.',
            'current_password.current_password' =>
                'La contraseña actual no es correcta.',

            'password.string' =>
                'La contraseña nueva no tiene un formato válido.',
            'password.min' =>
                'La contraseña nueva debe tener al menos 8 caracteres.',
            'password.max' =>
                'La contraseña nueva no puede superar los 72 caracteres.',
            'password.confirmed' =>
                'La confirmación de la contraseña nueva no coincide.',
        ];
    }
}
