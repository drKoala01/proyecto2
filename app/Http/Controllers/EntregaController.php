<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Entrega;
use App\Models\Pedido;
use App\Models\Role;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EntregaController extends Controller
{
    private const ESTADOS_VALIDOS = [
        'pendiente',
        'en ruta',
        'entregado',
        'cancelado',
    ];

    public function index(): Response
    {
        $num = (new Contador())->contarModel(9);
        $repartidorRoleId = $this->obtenerRolRepartidorId();

        $repartidores = $repartidorRoleId === null
            ? collect()
            : Usuario::query()
                ->where('state', 'a')
                ->where('id_rol', $repartidorRoleId)
                ->orderBy('nombre')
                ->orderBy('apellido')
                ->get()
                ->map(function (Usuario $usuario): Usuario {
                    $usuario->setAttribute(
                        'nombre_completo',
                        trim(
                            ($usuario->nombre ?? '')
                            . ' '
                            . ($usuario->apellido ?? '')
                        ) ?: "Usuario #{$usuario->id}"
                    );

                    return $usuario;
                });

        $pedidos = Pedido::query()
            ->where('state', 'a')
            ->orderByDesc('id')
            ->get()
            ->map(function (Pedido $pedido): Pedido {
                $pedido->setAttribute(
                    'etiqueta_entrega',
                    sprintf(
                        '#%d — %s — Bs %s',
                        $pedido->id,
                        ucfirst((string) $pedido->estado_pedido),
                        number_format((float) $pedido->total, 2, '.', '')
                    )
                );

                return $pedido;
            });

        return Inertia::render('Entrega/Index', [
            'entregas' => Entrega::query()
                ->with(['pedido.cliente', 'repartidor'])
                ->where('state', 'a')
                ->orderByDesc('id')
                ->get(),
            'pedidos' => $pedidos,
            'repartidores' => $repartidores,
            'estadosEntrega' => collect(self::ESTADOS_VALIDOS)
                ->map(fn (string $estado): array => [
                    'id' => $estado,
                    'nombre' => ucfirst($estado),
                ])
                ->values(),
            'num' => $num,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validarDatos($request);

        try {
            DB::transaction(function () use ($data): void {
                $pedido = Pedido::query()
                    ->where('id', $data['id_pedido'])
                    ->where('state', 'a')
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->asegurarPedidoElegible($pedido);
                $this->asegurarPedidoSinEntregaActiva(
                    (int) $pedido->id
                );

                Entrega::query()->create([
                    ...$data,
                    'state' => 'a',
                ]);
            }, 3);
        } catch (QueryException $exception) {
            if ($this->esViolacionUnica($exception)) {
                return back()
                    ->withErrors([
                        'id_pedido' =>
                            'El pedido ya tiene una entrega activa registrada.',
                    ])
                    ->withInput();
            }

            throw $exception;
        }

        return to_route('entrega.index')->with(
            'success',
            'Entrega agregada exitosamente.'
        );
    }

    public function update(
        Request $request,
        int $id
    ): RedirectResponse {
        $data = $this->validarDatos($request, $id);

        try {
            DB::transaction(function () use ($data, $id): void {
                $entrega = Entrega::query()
                    ->where('state', 'a')
                    ->lockForUpdate()
                    ->findOrFail($id);

                if ((int) $data['id_pedido'] !== (int) $entrega->id_pedido) {
                    throw ValidationException::withMessages([
                        'id_pedido' =>
                            'No se puede cambiar el pedido asociado a una entrega.',
                    ]);
                }

                if (
                    mb_strtolower((string) $entrega->estado_entrega)
                    === 'entregado'
                    && $data['estado_entrega'] !== 'entregado'
                ) {
                    throw ValidationException::withMessages([
                        'estado_entrega' =>
                            'Una entrega completada no puede volver a un estado anterior.',
                    ]);
                }

                $pedido = Pedido::query()
                    ->where('id', $data['id_pedido'])
                    ->where('state', 'a')
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->asegurarPedidoElegible($pedido);
                $this->asegurarPedidoSinEntregaActiva(
                    (int) $pedido->id,
                    $entrega->id
                );

                $entrega->update($data);
            }, 3);
        } catch (QueryException $exception) {
            if ($this->esViolacionUnica($exception)) {
                return back()
                    ->withErrors([
                        'id_pedido' =>
                            'El pedido ya tiene una entrega activa registrada.',
                    ])
                    ->withInput();
            }

            throw $exception;
        }

        return to_route('entrega.index')->with(
            'success',
            'Entrega actualizada exitosamente.'
        );
    }

    public function destroy(int $id): RedirectResponse
    {
        DB::transaction(function () use ($id): void {
            $entrega = Entrega::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            if (
                mb_strtolower((string) $entrega->estado_entrega)
                === 'entregado'
            ) {
                throw ValidationException::withMessages([
                    'entrega' =>
                        'No se puede eliminar una entrega completada. Corrija sus datos o conserve el registro histórico.',
                ]);
            }

            $entrega->update(['state' => 'i']);
        }, 3);

        return to_route('entrega.index')->with(
            'success',
            'Entrega eliminada exitosamente.'
        );
    }

    private function validarDatos(
        Request $request,
        ?int $entregaId = null
    ): array {
        $this->normalizarEntrada($request);

        $estado = (string) $request->input('estado_entrega');
        $requiereOperacion = in_array(
            $estado,
            ['en ruta', 'entregado'],
            true
        );

        $pedidoUnico = Rule::unique(
            'entregas',
            'id_pedido'
        )->where(
            fn ($query) => $query->where('state', 'a')
        );

        if ($entregaId !== null) {
            $pedidoUnico->ignore($entregaId);
        }

        $validator = Validator::make(
            $request->all(),
            [
                'id_pedido' => [
                    'bail',
                    'required',
                    'integer',
                    Rule::exists('pedidos', 'id')->where(
                        fn ($query) => $query->where('state', 'a')
                    ),
                    $pedidoUnico,
                ],
                'id_repartidor' => [
                    Rule::requiredIf($requiereOperacion),
                    'nullable',
                    'integer',
                    Rule::exists('users', 'id')->where(
                        fn ($query) => $query->where('state', 'a')
                    ),
                ],
                'fecha_salida' => [
                    Rule::requiredIf($requiereOperacion),
                    'nullable',
                    'date_format:Y-m-d',
                    'before_or_equal:today',
                ],
                'fecha_entrega' => [
                    Rule::requiredIf($estado === 'entregado'),
                    'nullable',
                    'date_format:Y-m-d',
                    'before_or_equal:today',
                    'after_or_equal:fecha_salida',
                ],
                'direccion_entrega' => [
                    Rule::requiredIf($requiereOperacion),
                    'nullable',
                    'string',
                    'min:5',
                    'max:255',
                ],
                'estado_entrega' => [
                    'bail',
                    'required',
                    'string',
                    Rule::in(self::ESTADOS_VALIDOS),
                ],
                'observacion' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
            ],
            [
                'id_pedido.required' =>
                    'Debe seleccionar un pedido.',
                'id_pedido.integer' =>
                    'El pedido seleccionado no es válido.',
                'id_pedido.exists' =>
                    'El pedido seleccionado no existe o está inactivo.',
                'id_pedido.unique' =>
                    'El pedido ya tiene una entrega activa registrada.',
                'id_repartidor.required' =>
                    'Debe seleccionar un repartidor para una entrega en ruta o entregada.',
                'id_repartidor.integer' =>
                    'El repartidor seleccionado no es válido.',
                'id_repartidor.exists' =>
                    'El repartidor seleccionado no existe o está inactivo.',
                'fecha_salida.required' =>
                    'Debe ingresar la fecha de salida.',
                'fecha_salida.date_format' =>
                    'La fecha de salida no tiene un formato válido.',
                'fecha_salida.before_or_equal' =>
                    'La fecha de salida no puede ser posterior a hoy.',
                'fecha_entrega.required' =>
                    'La fecha de entrega es obligatoria cuando el estado es entregado.',
                'fecha_entrega.date_format' =>
                    'La fecha de entrega no tiene un formato válido.',
                'fecha_entrega.before_or_equal' =>
                    'La fecha de entrega no puede ser posterior a hoy.',
                'fecha_entrega.after_or_equal' =>
                    'La fecha de entrega no puede ser anterior a la fecha de salida.',
                'direccion_entrega.required' =>
                    'Debe ingresar la dirección de entrega.',
                'direccion_entrega.string' =>
                    'La dirección debe ser texto.',
                'direccion_entrega.min' =>
                    'La dirección debe tener al menos 5 caracteres.',
                'direccion_entrega.max' =>
                    'La dirección no debe superar los 255 caracteres.',
                'estado_entrega.required' =>
                    'Debe seleccionar el estado de la entrega.',
                'estado_entrega.in' =>
                    'El estado de entrega seleccionado no es válido.',
                'observacion.string' =>
                    'La observación debe ser texto.',
                'observacion.max' =>
                    'La observación no debe superar los 255 caracteres.',
            ]
        );

        $validator->after(function ($validator) use ($request): void {
            $pedidoId = $request->input('id_pedido');

            if (! is_numeric($pedidoId)) {
                return;
            }

            $pedido = Pedido::query()
                ->whereKey((int) $pedidoId)
                ->where('state', 'a')
                ->first();

            if (! $pedido) {
                return;
            }

            $fechaSalida = $request->input('fecha_salida');

            if (
                is_string($fechaSalida)
                && $pedido->fecha_pedido
                && Carbon::parse($fechaSalida)->lt(
                    Carbon::parse($pedido->fecha_pedido)
                )
            ) {
                $validator->errors()->add(
                    'fecha_salida',
                    'La fecha de salida no puede ser anterior a la fecha del pedido.'
                );
            }

            $repartidorId = $request->input('id_repartidor');

            if ($repartidorId !== null) {
                $rolId = $this->obtenerRolRepartidorId();
                $esRepartidor = $rolId !== null
                    && Usuario::query()
                        ->whereKey((int) $repartidorId)
                        ->where('state', 'a')
                        ->where('id_rol', $rolId)
                        ->exists();

                if (! $esRepartidor) {
                    $validator->errors()->add(
                        'id_repartidor',
                        'El usuario seleccionado no tiene el rol de Repartidor.'
                    );
                }
            }
        });

        $data = $validator->validate();

        $data['id_pedido'] = (int) $data['id_pedido'];
        $data['id_repartidor'] = isset($data['id_repartidor'])
            ? (int) $data['id_repartidor']
            : null;
        $data['fecha_salida'] = $data['fecha_salida'] ?? null;
        $data['fecha_entrega'] = $data['fecha_entrega'] ?? null;
        $data['direccion_entrega'] = $data['direccion_entrega'] ?? null;
        $data['observacion'] = $data['observacion'] ?? null;

        if ($data['estado_entrega'] !== 'entregado') {
            $data['fecha_entrega'] = null;
        }

        return $data;
    }

    private function normalizarEntrada(Request $request): void
    {
        $estado = $request->input('estado_entrega');

        $request->merge([
            'id_pedido' => $request->input('id_pedido') === ''
                ? null
                : $request->input('id_pedido'),
            'id_repartidor' => $request->input('id_repartidor') === ''
                ? null
                : $request->input('id_repartidor'),
            'fecha_salida' => $request->input('fecha_salida') === ''
                ? null
                : $request->input('fecha_salida'),
            'fecha_entrega' => $request->input('fecha_entrega') === ''
                ? null
                : $request->input('fecha_entrega'),
            'estado_entrega' => is_string($estado)
                ? mb_strtolower(trim($estado))
                : $estado,
            'direccion_entrega' => $this->normalizarTexto(
                $request->input('direccion_entrega')
            ),
            'observacion' => $this->normalizarTexto(
                $request->input('observacion')
            ),
        ]);
    }

    private function asegurarPedidoElegible(Pedido $pedido): void
    {
        if (
            in_array(
                mb_strtolower(trim((string) $pedido->estado_pedido)),
                ['cancelado', 'anulado'],
                true
            )
        ) {
            throw ValidationException::withMessages([
                'id_pedido' =>
                    'No se puede registrar una entrega para un pedido cancelado o anulado.',
            ]);
        }
    }

    private function asegurarPedidoSinEntregaActiva(
        int $pedidoId,
        ?int $ignorarEntregaId = null
    ): void {
        $existe = Entrega::query()
            ->where('id_pedido', $pedidoId)
            ->where('state', 'a')
            ->when(
                $ignorarEntregaId !== null,
                fn ($query) => $query->where(
                    'id',
                    '!=',
                    $ignorarEntregaId
                )
            )
            ->exists();

        if ($existe) {
            throw ValidationException::withMessages([
                'id_pedido' =>
                    'El pedido ya tiene una entrega activa registrada.',
            ]);
        }
    }

    private function obtenerRolRepartidorId(): ?int
    {
        $id = Role::query()
            ->where('state', 'a')
            ->whereRaw('LOWER(nombre) = ?', ['repartidor'])
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    private function normalizarTexto(mixed $valor): mixed
    {
        if (! is_string($valor)) {
            return $valor;
        }

        $valor = preg_replace('/\s+/u', ' ', trim($valor))
            ?? trim($valor);

        return $valor === '' ? null : $valor;
    }

    private function esViolacionUnica(
        QueryException $exception
    ): bool {
        return (string) $exception->getCode() === '23505'
            || str_contains(
                $exception->getMessage(),
                'entregas_unique_active_pedido'
            );
    }
}
