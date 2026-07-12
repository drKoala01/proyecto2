<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAcceso;
use App\Models\Contador;
use App\Models\Role;
use App\Models\User;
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

class ClienteController extends Controller
{
    private const ROL_CLIENTE = 'cliente';

    private const ROL_ADMINISTRADOR = 'administrador';

    public function index(Request $request): Response
    {
        $num = (new Contador())->contarModel(24);
        $rolCliente = $this->obtenerRolCliente();
        $usuario = $request->user()->loadMissing('rol');
        $esAdministrador = $this->esAdministrador($usuario);

        $clientes = Usuario::query()
            ->with([
                'rol:id,nombre',
                'creador:id,nombre,apellido,email',
            ])
            ->where('state', 'a')
            ->where('id_rol', $rolCliente->id)
            ->when(
                ! $esAdministrador,
                fn ($query) => $query->where(
                    'created_by',
                    $usuario->id
                )
            )
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->get();

        return Inertia::render('Cliente/Index', [
            'clientes' => $clientes,
            'esAdministrador' => $esAdministrador,
            'num' => $num,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validarCliente($request);
        $rolCliente = $this->obtenerRolCliente();

        $cliente = DB::transaction(
            function () use ($data, $request, $rolCliente): Usuario {
                $data['username'] = $this->generarUsername(
                    $data['username'] ?? null,
                    $data['email']
                );
                $data['password'] = Hash::make($data['password']);
                unset($data['password_confirmation']);

                return Usuario::query()->create([
                    'nombre' => $data['nombre'],
                    'apellido' => $data['apellido'] ?? null,
                    'ci' => $data['ci'] ?? null,
                    'telefono' => $data['telefono'] ?? null,
                    'email' => $data['email'],
                    'direccion' => $data['direccion'] ?? null,
                    'username' => $data['username'],
                    'password' => $data['password'],
                    'id_rol' => $rolCliente->id,
                    'created_by' => $request->user()->id,
                    'state' => 'a',
                ]);
            },
            3
        );

        BitacoraAcceso::registrar(
            request: $request,
            evento: 'cliente_creado',
            estado: 'aceptado',
            descripcion: "Cliente #{$cliente->id} registrado.",
            idUsuario: (int) $request->user()->id,
            email: $request->user()->email
        );

        return to_route('cliente.index')->with(
            'success',
            'Cliente registrado exitosamente.'
        );
    }

    public function update(
        Request $request,
        int $cliente
    ): RedirectResponse {
        $registro = $this->obtenerClienteAutorizado(
            $request,
            $cliente
        );

        $data = $this->validarCliente(
            $request,
            (int) $registro->id,
            true
        );

        DB::transaction(function () use ($data, $registro): void {
            $clienteBloqueado = Usuario::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($registro->id);

            $emailAnterior = mb_strtolower(
                (string) $clienteBloqueado->email
            );

            $data['username'] = $this->generarUsername(
                $data['username'] ?? $clienteBloqueado->username,
                $data['email'],
                (int) $clienteBloqueado->id
            );

            if (! empty($data['password'])) {
                $data['password'] = Hash::make($data['password']);
            } else {
                unset($data['password']);
            }

            unset($data['password_confirmation']);

            if (
                $emailAnterior !== mb_strtolower($data['email'])
            ) {
                $data['email_verified_at'] = null;
            }

            /*
             * id_rol y created_by no se toman del navegador y se
             * conservan expresamente para evitar escalamiento de rol
             * o transferencia de propiedad del cliente.
             */
            unset($data['id_rol'], $data['created_by']);

            $clienteBloqueado->update($data);
        }, 3);

        BitacoraAcceso::registrar(
            request: $request,
            evento: 'cliente_modificado',
            estado: 'aceptado',
            descripcion: "Cliente #{$registro->id} modificado.",
            idUsuario: (int) $request->user()->id,
            email: $request->user()->email
        );

        return to_route('cliente.index')->with(
            'success',
            'Cliente actualizado exitosamente.'
        );
    }

    public function destroy(
        Request $request,
        int $cliente
    ): RedirectResponse {
        $registro = $this->obtenerClienteAutorizado(
            $request,
            $cliente
        );

        DB::transaction(function () use ($registro): void {
            Usuario::query()
                ->whereKey($registro->id)
                ->where('state', 'a')
                ->lockForUpdate()
                ->firstOrFail()
                ->update(['state' => 'i']);
        }, 3);

        BitacoraAcceso::registrar(
            request: $request,
            evento: 'cliente_desactivado',
            estado: 'aceptado',
            descripcion: "Cliente #{$registro->id} desactivado.",
            idUsuario: (int) $request->user()->id,
            email: $request->user()->email
        );

        return to_route('cliente.index')->with(
            'success',
            'Cliente desactivado exitosamente.'
        );
    }

    private function obtenerClienteAutorizado(
        Request $request,
        int $clienteId
    ): Usuario {
        $rolCliente = $this->obtenerRolCliente();

        $cliente = Usuario::query()
            ->whereKey($clienteId)
            ->where('state', 'a')
            ->where('id_rol', $rolCliente->id)
            ->firstOrFail();

        $usuario = $request->user()->loadMissing('rol');

        if (
            ! $this->esAdministrador($usuario)
            && (int) $cliente->created_by !== (int) $usuario->id
        ) {
            BitacoraAcceso::registrar(
                request: $request,
                evento: 'acceso_denegado_cliente',
                estado: 'denegado',
                descripcion:
                    "Intentó administrar el cliente #{$cliente->id} registrado por otro usuario.",
                idUsuario: (int) $usuario->id,
                email: $usuario->email
            );

            abort(
                403,
                'No tiene autorización para administrar este cliente.'
            );
        }

        return $cliente;
    }

    private function validarCliente(
        Request $request,
        ?int $clienteId = null,
        bool $esActualizacion = false
    ): array {
        $this->normalizarEntrada($request);

        $emailRule = Rule::unique('users', 'email');
        $usernameRule = Rule::unique('users', 'username');
        $ciRule = Rule::unique('users', 'ci');

        if ($clienteId !== null) {
            $emailRule->ignore($clienteId);
            $usernameRule->ignore($clienteId);
            $ciRule->ignore($clienteId);
        }

        $passwordRules = $esActualizacion
            ? ['nullable', 'string', 'min:8', 'max:72', 'confirmed']
            : ['required', 'string', 'min:8', 'max:72', 'confirmed'];

        return $request->validate(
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
            ],
            [
                'nombre.required' =>
                    'Debe ingresar el nombre del cliente.',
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
                    'El documento debe tener al menos 4 caracteres.',
                'ci.max' =>
                    'El documento no puede superar los 30 caracteres.',
                'ci.regex' =>
                    'El documento contiene caracteres no permitidos.',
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
                    'El usuario solo puede contener letras minúsculas, números, puntos, guiones y guiones bajos.',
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
            ]
        );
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

    private function generarUsername(
        ?string $username,
        string $email,
        ?int $ignorarId = null
    ): string {
        $base = trim((string) $username);

        if ($base === '') {
            $base = explode('@', $email)[0];
        }

        $base = Str::slug($base, '_');
        $base = $base === '' ? 'cliente' : $base;
        $base = mb_substr($base, 0, 45);

        $candidato = $base;
        $contador = 1;

        while (
            Usuario::query()
                ->where('username', $candidato)
                ->when(
                    $ignorarId !== null,
                    fn ($query) => $query->where(
                        'id',
                        '<>',
                        $ignorarId
                    )
                )
                ->exists()
        ) {
            $sufijo = '_' . $contador;
            $candidato = mb_substr(
                $base,
                0,
                50 - mb_strlen($sufijo)
            ) . $sufijo;
            $contador++;
        }

        return $candidato;
    }

    private function obtenerRolCliente(): Role
    {
        $rol = Role::query()
            ->where('state', 'a')
            ->whereRaw('LOWER(nombre) = ?', [self::ROL_CLIENTE])
            ->first();

        if ($rol === null) {
            throw ValidationException::withMessages([
                'cliente' =>
                    'No existe un rol Cliente activo. Ejecute los seeders del parche.',
            ]);
        }

        return $rol;
    }

    private function esAdministrador(User $usuario): bool
    {
        return mb_strtolower(
            trim((string) $usuario->rol?->nombre)
        ) === self::ROL_ADMINISTRADOR;
    }
}
