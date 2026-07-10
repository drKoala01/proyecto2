<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Entrega;
use App\Models\Pedido;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        $repartidorRole = Role::query()
            ->where('nombre', 'Repartidor')
            ->first();

        $repartidores = Usuario::query()
            ->where('state', 'a')
            ->when(
                $repartidorRole,
                fn ($query) => $query->where(
                    'id_rol',
                    $repartidorRole->id
                )
            )
            ->orderBy('nombre')
            ->get();

        return Inertia::render('Entrega/Index', [
            'entregas' => Entrega::query()
                ->with(['pedido', 'repartidor'])
                ->where('state', 'a')
                ->orderByDesc('id')
                ->get(),

            'pedidos' => Pedido::query()
                ->where('state', 'a')
                ->orderByDesc('id')
                ->get(),

            'repartidores' => $repartidores,
            'num' => $num,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateData($request);

        try {
            DB::transaction(function () use ($data): void {
                /*
                 * Bloqueamos el pedido para impedir que dos solicitudes
                 * simultáneas creen dos entregas para el mismo pedido.
                 */
                Pedido::query()
                    ->where('id', $data['id_pedido'])
                    ->where('state', 'a')
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->ensurePedidoHasNoActiveDelivery(
                    (int) $data['id_pedido']
                );

                Entrega::create([
                    ...$data,
                    'state' => 'a',
                ]);
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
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
        $data = $this->validateData($request, $id);

        try {
            DB::transaction(function () use ($data, $id): void {
                $entrega = Entrega::query()
                    ->where('state', 'a')
                    ->lockForUpdate()
                    ->findOrFail($id);

                Pedido::query()
                    ->where('id', $data['id_pedido'])
                    ->where('state', 'a')
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->ensurePedidoHasNoActiveDelivery(
                    (int) $data['id_pedido'],
                    $entrega->id
                );

                $entrega->update($data);
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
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

            $entrega->update([
                'state' => 'i',
            ]);
        });

        return to_route('entrega.index')->with(
            'success',
            'Entrega eliminada exitosamente.'
        );
    }

    private function validateData(
        Request $request,
        ?int $entregaId = null
    ): array {
        $uniquePedidoRule = Rule::unique(
            'entregas',
            'id_pedido'
        )->where(
            fn ($query) => $query->where('state', 'a')
        );

        if ($entregaId !== null) {
            $uniquePedidoRule->ignore($entregaId);
        }

        return $request->validate([
            'id_pedido' => [
                'required',
                'integer',

                Rule::exists('pedidos', 'id')->where(
                    fn ($query) => $query->where('state', 'a')
                ),

                $uniquePedidoRule,
            ],

            'id_repartidor' => [
                'nullable',
                'integer',

                Rule::exists('users', 'id')->where(
                    fn ($query) => $query->where('state', 'a')
                ),
            ],

            'fecha_salida' => [
                'nullable',
                'date',
                'required_with:fecha_entrega',
            ],

            'fecha_entrega' => [
                Rule::requiredIf(
                    fn () =>
                        $request->input('estado_entrega') ===
                        'entregado'
                ),
                'nullable',
                'date',
                'after_or_equal:fecha_salida',
            ],

            'direccion_entrega' => [
                'nullable',
                'string',
                'max:255',
            ],

            'estado_entrega' => [
                'required',
                'string',
                Rule::in(self::ESTADOS_VALIDOS),
            ],

            'observacion' => [
                'nullable',
                'string',
                'max:255',
            ],
        ], [
            'id_pedido.required' =>
                'Debe seleccionar un pedido.',

            'id_pedido.exists' =>
                'El pedido seleccionado no existe o está inactivo.',

            'id_pedido.unique' =>
                'El pedido ya tiene una entrega activa registrada.',

            'id_repartidor.exists' =>
                'El repartidor seleccionado no existe o está inactivo.',

            'fecha_salida.required_with' =>
                'Debe ingresar la fecha de salida cuando existe una fecha de entrega.',

            'fecha_salida.date' =>
                'La fecha de salida no tiene un formato válido.',

            'fecha_entrega.required' =>
                'La fecha de entrega es obligatoria cuando el estado es entregado.',

            'fecha_entrega.date' =>
                'La fecha de entrega no tiene un formato válido.',

            'fecha_entrega.after_or_equal' =>
                'La fecha de entrega no puede ser anterior a la fecha de salida.',

            'estado_entrega.required' =>
                'Debe seleccionar el estado de la entrega.',

            'estado_entrega.in' =>
                'El estado de entrega seleccionado no es válido.',

            'direccion_entrega.max' =>
                'La dirección no debe superar los 255 caracteres.',

            'observacion.max' =>
                'La observación no debe superar los 255 caracteres.',
        ]);
    }

    private function ensurePedidoHasNoActiveDelivery(
        int $pedidoId,
        ?int $ignoreEntregaId = null
    ): void {
        $duplicateExists = Entrega::query()
            ->where('id_pedido', $pedidoId)
            ->where('state', 'a')
            ->when(
                $ignoreEntregaId !== null,
                fn ($query) =>
                    $query->where('id', '!=', $ignoreEntregaId)
            )
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'id_pedido' =>
                    'El pedido ya tiene una entrega activa registrada.',
            ]);
        }
    }

    private function isUniqueViolation(
        QueryException $exception
    ): bool {
        return (string) $exception->getCode() === '23505'
            || str_contains(
                $exception->getMessage(),
                'entregas_unique_active_pedido'
            );
    }
}