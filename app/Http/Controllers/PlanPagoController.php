<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Cuota;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PlanPago;
use App\Services\PagoFacilService;
use App\Services\PlanPagoService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PlanPagoController extends Controller
{
    private const CANTIDAD_CUOTAS_MAXIMA = 60;

    private const MONTO_MAXIMO = 99999999.99;

    private const ESTADOS_EDITABLES = [
        'pendiente',
        'en curso',
    ];

    public function __construct(
        protected PagoFacilService $pagoService,
        protected PlanPagoService $planPagoService
    ) {
    }

    public function index(): Response
    {
        $num = (new Contador())->contarModel(11);

        $planes = PlanPago::query()
            ->with([
                'pedido.cliente',
                'cuotas' => fn ($query) => $query
                    ->where('state', 'a')
                    ->orderBy('numero_cuota'),
            ])
            ->where('state', 'a')
            ->orderByDesc('id')
            ->get();

        $pedidos = Pedido::query()
            ->with('cliente')
            ->withCount([
                'pagos as pagos_activos_count' => fn ($query) => $query
                    ->where('state', 'a'),
                'planPago as planes_activos_count' => fn ($query) => $query
                    ->where('state', 'a'),
            ])
            ->where('state', 'a')
            ->orderByDesc('id')
            ->get()
            ->map(function (Pedido $pedido): Pedido {
                $pedido->setAttribute(
                    'etiqueta_plan',
                    sprintf(
                        '#%d — Bs %s — %s',
                        $pedido->id,
                        number_format((float) $pedido->total, 2, '.', ''),
                        $pedido->cliente
                            ? trim(
                                ($pedido->cliente->nombre ?? '')
                                . ' '
                                . ($pedido->cliente->apellido ?? '')
                            )
                            : 'Sin cliente'
                    )
                );

                $pedido->setAttribute(
                    'disponible_plan',
                    $this->pedidoPuedeTenerPlan($pedido)
                );

                return $pedido;
            });

        return Inertia::render('Planes/Index', [
            'planes' => $planes,
            'pedidos' => $pedidos,
            'estadosPlan' => collect(self::ESTADOS_EDITABLES)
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
        $data = $this->validarPlanSimple($request);

        try {
            DB::transaction(function () use ($data): void {
                $pedido = Pedido::query()
                    ->where('state', 'a')
                    ->lockForUpdate()
                    ->findOrFail((int) $data['id_pedido']);

                $this->asegurarPedidoElegible($pedido);
                $this->validarFechaInicioContraPedido(
                    $data['fecha_inicio'],
                    $pedido
                );

                $totalDeuda = round((float) $pedido->total, 2);
                $cuotas = $this->construirCuotasIguales(
                    $totalDeuda,
                    (int) $data['cantidad_cuotas'],
                    $data['fecha_inicio']
                );

                $plan = PlanPago::query()->create([
                    'id_pedido' => $pedido->id,
                    'cantidad_cuotas' => count($cuotas),
                    'monto_cuota' => round(
                        $totalDeuda / count($cuotas),
                        2
                    ),
                    'total_deuda' => $totalDeuda,
                    'saldo_pendiente' => $totalDeuda,
                    'fecha_inicio' => $data['fecha_inicio'],
                    'estado_plan' => $data['estado_plan'],
                    'state' => 'a',
                ]);

                $this->crearCuotas($plan, $cuotas);
                $pedido->update(['estado_pedido' => 'plan de pago']);
            }, 3);
        } catch (QueryException $exception) {
            if ($this->esViolacionUnica($exception)) {
                return back()
                    ->withErrors([
                        'id_pedido' =>
                            'Este pedido ya tiene un plan de pago activo.',
                    ])
                    ->withInput();
            }

            throw $exception;
        }

        return to_route('planes.index')->with(
            'success',
            'Plan de pago agregado exitosamente.'
        );
    }

    public function guardarPlan(
        Request $request,
        Pedido $pedido
    ): RedirectResponse {
        $data = $this->validarPlanDetallado($request);

        try {
            DB::transaction(function () use ($pedido, $data): void {
                $pedidoBloqueado = Pedido::query()
                    ->where('state', 'a')
                    ->lockForUpdate()
                    ->findOrFail((int) $pedido->id);

                $this->asegurarPedidoElegible($pedidoBloqueado);
                $this->validarCuotasContraPedido(
                    $data,
                    $pedidoBloqueado
                );

                $totalDeuda = round((float) $pedidoBloqueado->total, 2);

                $plan = PlanPago::query()->create([
                    'id_pedido' => $pedidoBloqueado->id,
                    'cantidad_cuotas' => (int) $data['cantidad_cuotas'],
                    'monto_cuota' => round(
                        $totalDeuda / (int) $data['cantidad_cuotas'],
                        2
                    ),
                    'total_deuda' => $totalDeuda,
                    'saldo_pendiente' => $totalDeuda,
                    'fecha_inicio' => $data['fecha_inicio'],
                    'estado_plan' => $data['estado_plan'],
                    'state' => 'a',
                ]);

                $this->crearCuotas($plan, $data['cuotas']);
                $pedidoBloqueado->update([
                    'estado_pedido' => 'plan de pago',
                ]);
            }, 3);
        } catch (QueryException $exception) {
            if ($this->esViolacionUnica($exception)) {
                return back()
                    ->withErrors([
                        'plan' =>
                            'Este pedido ya tiene un plan de pago activo.',
                    ])
                    ->withInput();
            }

            throw $exception;
        }

        return to_route('pedido.index')->with(
            'success',
            'Plan de pago creado y cuotas generadas.'
        );
    }

    public function registrarPagoCuotaManual(
        Request $request,
        Pedido $pedido
    ): RedirectResponse {
        $request->merge([
            'tipo_pago' => is_string($request->input('tipo_pago'))
                ? mb_strtolower(trim($request->input('tipo_pago')))
                : $request->input('tipo_pago'),
            'observacion' => $this->normalizarTexto(
                $request->input('observacion')
            ),
        ]);

        $data = $request->validate(
            [
                'cuota_id' => [
                    'bail',
                    'required',
                    'integer',
                    Rule::exists('cuotas', 'id')->where(
                        fn ($query) => $query->where('state', 'a')
                    ),
                ],
                'fecha_pago' => [
                    'nullable',
                    'date_format:Y-m-d',
                    'before_or_equal:today',
                ],
                'tipo_pago' => [
                    'bail',
                    'required',
                    'string',
                    Rule::in([
                        'efectivo',
                        'transferencia',
                        'tarjeta',
                    ]),
                ],
                'observacion' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
            ],
            [
                'cuota_id.required' =>
                    'Debe seleccionar una cuota pendiente.',
                'cuota_id.integer' =>
                    'La cuota seleccionada no es válida.',
                'cuota_id.exists' =>
                    'La cuota seleccionada no existe o está inactiva.',
                'fecha_pago.date_format' =>
                    'La fecha del pago no tiene un formato válido.',
                'fecha_pago.before_or_equal' =>
                    'La fecha del pago no puede ser posterior a hoy.',
                'tipo_pago.required' =>
                    'Debe seleccionar el método de pago.',
                'tipo_pago.in' =>
                    'El método de pago seleccionado no es válido.',
                'observacion.string' =>
                    'La observación debe ser texto.',
                'observacion.max' =>
                    'La observación no debe superar los 255 caracteres.',
            ]
        );

        $cuota = Cuota::query()
            ->with('planPago')
            ->where('state', 'a')
            ->findOrFail((int) $data['cuota_id']);

        if (
            ! $cuota->planPago
            || $cuota->planPago->state !== 'a'
            || (int) $cuota->planPago->id_pedido !== (int) $pedido->id
        ) {
            throw ValidationException::withMessages([
                'cuota_id' =>
                    'La cuota seleccionada no pertenece al pedido indicado.',
            ]);
        }

        $fechaPago = $data['fecha_pago'] ?? now()->toDateString();

        if (
            Carbon::parse($fechaPago)->lt(
                Carbon::parse($cuota->planPago->fecha_inicio)
            )
        ) {
            throw ValidationException::withMessages([
                'fecha_pago' =>
                    'La fecha del pago no puede ser anterior al inicio del plan.',
            ]);
        }

        $this->planPagoService->registrarPagoCuota(
            (int) $cuota->id,
            (int) $pedido->id,
            $data['tipo_pago'],
            $data['observacion'] ?? null
        );

        /*
         * El servicio existente registra el pago con la fecha actual.
         * Si el formulario envía otra fecha válida, la aplicamos de forma
         * consistente al pago y a la cuota recién confirmados.
         */
        if ($fechaPago !== now()->toDateString()) {
            DB::transaction(function () use ($cuota, $fechaPago): void {
                $cuotaBloqueada = Cuota::query()
                    ->whereKey($cuota->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $pago = Pago::query()
                    ->where('id_cuota', $cuotaBloqueada->id)
                    ->where('state', 'a')
                    ->where('estado_pago', 'pagado')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                if ($pago) {
                    $pago->update(['fecha_pago' => $fechaPago]);
                }

                $cuotaBloqueada->update(['fecha_pago' => $fechaPago]);

                $this->planPagoService->sincronizarPlan(
                    (int) $cuotaBloqueada->id_plan_pago
                );
            }, 3);
        }

        return to_route('pedido.index')->with(
            'success',
            'Pago de cuota registrado correctamente.'
        );
    }

    public function pagarCuota(
        Request $request,
        Pedido $pedido
    ): RedirectResponse {
        $data = $request->validate(
            [
                'cuotas' => [
                    'bail',
                    'required',
                    'array',
                    'min:1',
                    'max:1',
                ],
                'cuotas.*' => [
                    'required',
                    'integer',
                    'distinct',
                    Rule::exists('cuotas', 'id')->where(
                        fn ($query) => $query->where('state', 'a')
                    ),
                ],
            ],
            [
                'cuotas.required' =>
                    'Debe seleccionar una cuota pendiente.',
                'cuotas.array' =>
                    'La selección de cuotas no tiene un formato válido.',
                'cuotas.min' =>
                    'Debe seleccionar una cuota pendiente.',
                'cuotas.max' =>
                    'Solo puede pagar una cuota por operación.',
                'cuotas.*.integer' =>
                    'La cuota seleccionada no es válida.',
                'cuotas.*.exists' =>
                    'La cuota seleccionada no existe o está inactiva.',
            ]
        );

        $cuota = Cuota::query()
            ->whereIn('id', $data['cuotas'])
            ->where('state', 'a')
            ->whereIn('estado_cuota', ['pendiente', 'vencido'])
            ->whereHas(
                'planPago',
                fn ($query) => $query
                    ->where('id_pedido', $pedido->id)
                    ->where('state', 'a')
            )
            ->orderBy('numero_cuota')
            ->first();

        if (! $cuota) {
            return back()->withErrors([
                'cuotas' =>
                    'No se encontró una cuota pendiente válida para este pedido.',
            ]);
        }

        return to_route('planes.cuota.pagarQR', [
            'cuota' => $cuota->id,
        ]);
    }

    public function pagarQR(Pedido $pedido): Response|RedirectResponse
    {
        $pedido = Pedido::query()
            ->with([
                'cliente',
                'detalles.producto',
                'pagos',
                'planPago.cuotas',
            ])
            ->where('state', 'a')
            ->findOrFail($pedido->id);

        $estadoPedido = mb_strtolower(
            trim((string) $pedido->estado_pedido)
        );

        if (in_array($estadoPedido, ['cancelado', 'anulado'], true)) {
            return back()->withErrors([
                'tipo_pago' =>
                    'No se puede generar un QR para un pedido cancelado o anulado.',
            ]);
        }

        if ($pedido->planPago()->where('state', 'a')->exists()) {
            return back()->withErrors([
                'tipo_pago' =>
                    'Este pedido tiene un plan activo. Debe pagar una cuota específica.',
            ]);
        }

        $totalPagado = (float) Pago::query()
            ->where('id_pedido', $pedido->id)
            ->whereNull('id_cuota')
            ->where('state', 'a')
            ->where('estado_pago', 'pagado')
            ->sum('monto');

        $saldo = round(
            max(0, (float) $pedido->total - $totalPagado),
            2
        );

        if ($saldo <= 0) {
            return back()->withErrors([
                'monto' =>
                    'El pedido ya se encuentra completamente pagado.',
            ]);
        }

        $resultado = [
            'qrBase64' => null,
            'transactionId' => null,
        ];

        try {
            $resultado = $this->pagoService->generarQrPedido($pedido);

            $pedido->update([
                'pagofacil_transaction_id' =>
                    $resultado['transactionId'] ?? null,
            ]);
        } catch (\Throwable $exception) {
            Log::error('No se pudo generar el QR del pedido.', [
                'pedido_id' => $pedido->id,
                'exception' => $exception,
            ]);

            return back()->withErrors([
                'error' =>
                    'No fue posible conectar con PagoFácil. Intente nuevamente.',
            ]);
        }

        return Inertia::render('Pedido/ShowQrPedido', [
            'pedido' => $pedido->fresh([
                'cliente',
                'detalles.producto',
                'pagos',
                'planPago.cuotas',
            ]),
            'qrImage' => $resultado['qrBase64'] ?? null,
            'callbackUrl' => config('services.pagofacil.callback_url')
                ?: route('pagofacil.callback'),
            'montoPrueba' => $this->pagoService->montoPrueba(),
        ]);
    }

    public function pagarCuota2(
        Cuota $cuota
    ): Response|RedirectResponse {
        $cuota = Cuota::query()
            ->with('planPago.pedido.cliente')
            ->where('state', 'a')
            ->findOrFail($cuota->id);

        if (
            ! $cuota->planPago
            || $cuota->planPago->state !== 'a'
            || ! $cuota->planPago->pedido
            || $cuota->planPago->pedido->state !== 'a'
        ) {
            return back()->withErrors([
                'cuota_id' =>
                    'La cuota no pertenece a un plan y pedido activos.',
            ]);
        }

        if (
            ! in_array(
                mb_strtolower((string) $cuota->estado_cuota),
                ['pendiente', 'vencido'],
                true
            )
        ) {
            return back()->withErrors([
                'cuota_id' =>
                    'La cuota seleccionada no está pendiente de pago.',
            ]);
        }

        if ((float) $cuota->monto <= 0) {
            return back()->withErrors([
                'cuota_id' =>
                    'La cuota debe tener un monto mayor a cero.',
            ]);
        }

        $resultado = [
            'qrBase64' => null,
            'transactionId' => null,
        ];

        try {
            $resultado = $this->pagoService->generarQrParaCuota($cuota);

            $cuota->update([
                'pagofacil_transaction_id' =>
                    $resultado['transactionId'] ?? null,
            ]);
        } catch (\Throwable $exception) {
            Log::error('No se pudo generar el QR de la cuota.', [
                'cuota_id' => $cuota->id,
                'exception' => $exception,
            ]);

            return back()->withErrors([
                'error' =>
                    'No fue posible conectar con PagoFácil. Intente nuevamente.',
            ]);
        }

        return Inertia::render('Pedido/ShowQrCuota', [
            'cuota' => $cuota->fresh(
                'planPago.pedido.cliente'
            ),
            'qrImage' => $resultado['qrBase64'] ?? null,
            'callbackUrl' => config('services.pagofacil.callback_url')
                ?: route('pagofacil.callback'),
            'montoPrueba' => $this->pagoService->montoPrueba(),
        ]);
    }

    public function update(
        Request $request,
        int $id
    ): RedirectResponse {
        $data = $this->validarPlanSimple($request);

        DB::transaction(function () use ($data, $id): void {
            $plan = PlanPago::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            $this->asegurarPlanEditable($plan);

            if ((int) $data['id_pedido'] !== (int) $plan->id_pedido) {
                throw ValidationException::withMessages([
                    'id_pedido' =>
                        'No se puede cambiar el pedido asociado al plan.',
                ]);
            }

            $pedido = Pedido::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail((int) $plan->id_pedido);

            $this->validarFechaInicioContraPedido(
                $data['fecha_inicio'],
                $pedido
            );

            $totalDeuda = round((float) $pedido->total, 2);
            $cuotas = $this->construirCuotasIguales(
                $totalDeuda,
                (int) $data['cantidad_cuotas'],
                $data['fecha_inicio']
            );

            $plan->cuotas()
                ->where('state', 'a')
                ->update(['state' => 'i']);

            $plan->update([
                'cantidad_cuotas' => count($cuotas),
                'monto_cuota' => round(
                    $totalDeuda / count($cuotas),
                    2
                ),
                'total_deuda' => $totalDeuda,
                'saldo_pendiente' => $totalDeuda,
                'fecha_inicio' => $data['fecha_inicio'],
                'estado_plan' => $data['estado_plan'],
            ]);

            $this->crearCuotas($plan, $cuotas);
            $pedido->update(['estado_pedido' => 'plan de pago']);
        }, 3);

        return to_route('planes.index')->with(
            'success',
            'Plan de pago actualizado y cuotas regeneradas.'
        );
    }

    public function destroy(int $id): RedirectResponse
    {
        DB::transaction(function () use ($id): void {
            $plan = PlanPago::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            $this->asegurarPlanEditable($plan);

            $pedido = Pedido::query()
                ->whereKey($plan->id_pedido)
                ->where('state', 'a')
                ->lockForUpdate()
                ->first();

            $plan->cuotas()
                ->where('state', 'a')
                ->update(['state' => 'i']);

            $plan->update(['state' => 'i']);

            if (
                $pedido
                && mb_strtolower(
                    (string) $pedido->estado_pedido
                ) === 'plan de pago'
            ) {
                $pedido->update(['estado_pedido' => 'pendiente']);
            }
        }, 3);

        return to_route('planes.index')->with(
            'success',
            'Plan de pago eliminado exitosamente.'
        );
    }

    private function validarPlanSimple(Request $request): array
    {
        $request->merge([
            'id_pedido' => $request->input('id_pedido') === ''
                ? null
                : $request->input('id_pedido'),
            'estado_plan' => is_string($request->input('estado_plan'))
                ? mb_strtolower(trim($request->input('estado_plan')))
                : $request->input('estado_plan'),
        ]);

        return $request->validate(
            [
                'id_pedido' => [
                    'bail',
                    'required',
                    'integer',
                    Rule::exists('pedidos', 'id')->where(
                        fn ($query) => $query->where('state', 'a')
                    ),
                ],
                'cantidad_cuotas' => [
                    'bail',
                    'required',
                    'integer',
                    'min:1',
                    'max:' . self::CANTIDAD_CUOTAS_MAXIMA,
                ],
                'fecha_inicio' => [
                    'bail',
                    'required',
                    'date_format:Y-m-d',
                ],
                'estado_plan' => [
                    'bail',
                    'required',
                    'string',
                    Rule::in(self::ESTADOS_EDITABLES),
                ],
            ],
            [
                'id_pedido.required' =>
                    'Debe seleccionar un pedido.',
                'id_pedido.integer' =>
                    'El pedido seleccionado no es válido.',
                'id_pedido.exists' =>
                    'El pedido seleccionado no existe o está inactivo.',
                'cantidad_cuotas.required' =>
                    'Debe ingresar la cantidad de cuotas.',
                'cantidad_cuotas.integer' =>
                    'La cantidad de cuotas debe ser un número entero.',
                'cantidad_cuotas.min' =>
                    'El plan debe tener al menos una cuota.',
                'cantidad_cuotas.max' =>
                    'El plan no puede superar las 60 cuotas.',
                'fecha_inicio.required' =>
                    'Debe ingresar la fecha de inicio.',
                'fecha_inicio.date_format' =>
                    'La fecha de inicio no tiene un formato válido.',
                'estado_plan.required' =>
                    'Debe seleccionar el estado del plan.',
                'estado_plan.in' =>
                    'El estado del plan seleccionado no es válido.',
            ]
        );
    }

    private function validarPlanDetallado(Request $request): array
    {
        $request->merge([
            'estado_plan' => is_string($request->input('estado_plan'))
                ? mb_strtolower(trim($request->input('estado_plan')))
                : $request->input('estado_plan'),
        ]);

        $validator = Validator::make(
            $request->all(),
            [
                'cantidad_cuotas' => [
                    'bail',
                    'required',
                    'integer',
                    'min:1',
                    'max:' . self::CANTIDAD_CUOTAS_MAXIMA,
                ],
                'total_deuda' => [
                    'bail',
                    'required',
                    'numeric',
                    'min:0.01',
                    'max:' . self::MONTO_MAXIMO,
                    'decimal:0,2',
                ],
                'fecha_inicio' => [
                    'bail',
                    'required',
                    'date_format:Y-m-d',
                ],
                'estado_plan' => [
                    'bail',
                    'required',
                    'string',
                    Rule::in(self::ESTADOS_EDITABLES),
                ],
                'cuotas' => [
                    'bail',
                    'required',
                    'array',
                    'min:1',
                    'max:' . self::CANTIDAD_CUOTAS_MAXIMA,
                ],
                'cuotas.*.monto' => [
                    'bail',
                    'required',
                    'numeric',
                    'min:0.01',
                    'max:' . self::MONTO_MAXIMO,
                    'decimal:0,2',
                ],
                'cuotas.*.fecha_vencimiento' => [
                    'bail',
                    'required',
                    'date_format:Y-m-d',
                    'after_or_equal:fecha_inicio',
                ],
            ],
            [
                'cantidad_cuotas.required' =>
                    'Debe ingresar la cantidad de cuotas.',
                'cantidad_cuotas.integer' =>
                    'La cantidad de cuotas debe ser un número entero.',
                'cantidad_cuotas.min' =>
                    'El plan debe tener al menos una cuota.',
                'cantidad_cuotas.max' =>
                    'El plan no puede superar las 60 cuotas.',
                'total_deuda.required' =>
                    'Debe ingresar el total de la deuda.',
                'total_deuda.numeric' =>
                    'El total de la deuda debe ser un número.',
                'total_deuda.min' =>
                    'El total de la deuda debe ser mayor a cero.',
                'total_deuda.max' =>
                    'El total de la deuda supera el máximo permitido.',
                'total_deuda.decimal' =>
                    'El total de la deuda puede tener como máximo 2 decimales.',
                'fecha_inicio.required' =>
                    'Debe ingresar la fecha de inicio.',
                'fecha_inicio.date_format' =>
                    'La fecha de inicio no tiene un formato válido.',
                'estado_plan.required' =>
                    'Debe seleccionar el estado del plan.',
                'estado_plan.in' =>
                    'El estado del plan seleccionado no es válido.',
                'cuotas.required' =>
                    'Debe generar al menos una cuota.',
                'cuotas.array' =>
                    'Las cuotas no tienen un formato válido.',
                'cuotas.min' =>
                    'Debe generar al menos una cuota.',
                'cuotas.max' =>
                    'El plan no puede superar las 60 cuotas.',
                'cuotas.*.monto.required' =>
                    'Debe ingresar el monto de cada cuota.',
                'cuotas.*.monto.numeric' =>
                    'El monto de cada cuota debe ser un número.',
                'cuotas.*.monto.min' =>
                    'Cada cuota debe tener un monto mayor a cero.',
                'cuotas.*.monto.max' =>
                    'El monto de una cuota supera el máximo permitido.',
                'cuotas.*.monto.decimal' =>
                    'Cada cuota puede tener como máximo 2 decimales.',
                'cuotas.*.fecha_vencimiento.required' =>
                    'Debe ingresar la fecha de vencimiento de cada cuota.',
                'cuotas.*.fecha_vencimiento.date_format' =>
                    'Una fecha de vencimiento no tiene un formato válido.',
                'cuotas.*.fecha_vencimiento.after_or_equal' =>
                    'Las fechas de vencimiento no pueden ser anteriores al inicio del plan.',
            ]
        );

        $validator->after(function ($validator) use ($request): void {
            $cantidad = (int) $request->input('cantidad_cuotas', 0);
            $cuotas = $request->input('cuotas');

            if (is_array($cuotas) && count($cuotas) !== $cantidad) {
                $validator->errors()->add(
                    'cuotas',
                    'La cantidad de cuotas generadas debe coincidir con la cantidad indicada.'
                );
            }

            if (! is_array($cuotas)) {
                return;
            }

            $fechaAnterior = null;

            foreach ($cuotas as $index => $cuota) {
                if (! is_array($cuota)) {
                    continue;
                }

                $fecha = $cuota['fecha_vencimiento'] ?? null;

                if (
                    is_string($fecha)
                    && $fechaAnterior !== null
                    && $fecha <= $fechaAnterior
                ) {
                    $validator->errors()->add(
                        "cuotas.{$index}.fecha_vencimiento",
                        'Cada vencimiento debe ser posterior al vencimiento anterior.'
                    );
                }

                if (is_string($fecha)) {
                    $fechaAnterior = $fecha;
                }
            }
        });

        $data = $validator->validate();
        $data['cantidad_cuotas'] = (int) $data['cantidad_cuotas'];
        $data['total_deuda'] = round((float) $data['total_deuda'], 2);
        $data['cuotas'] = array_map(
            static fn (array $cuota): array => [
                'monto' => round((float) $cuota['monto'], 2),
                'fecha_vencimiento' => $cuota['fecha_vencimiento'],
            ],
            $data['cuotas']
        );

        return $data;
    }

    private function validarCuotasContraPedido(
        array $data,
        Pedido $pedido
    ): void {
        $totalPedido = round((float) $pedido->total, 2);
        $totalDeclarado = round((float) $data['total_deuda'], 2);
        $totalCuotas = round(
            collect($data['cuotas'])
                ->sum(fn (array $cuota): float => (float) $cuota['monto']),
            2
        );

        if ($totalDeclarado !== $totalPedido) {
            throw ValidationException::withMessages([
                'total_deuda' =>
                    'El total de la deuda debe coincidir con el total del pedido: Bs '
                    . number_format($totalPedido, 2, '.', '')
                    . '.',
            ]);
        }

        if ($totalCuotas !== $totalPedido) {
            throw ValidationException::withMessages([
                'cuotas' =>
                    'La suma de las cuotas debe coincidir exactamente con el total del pedido.',
            ]);
        }

        if (
            Carbon::parse($data['fecha_inicio'])->lt(
                Carbon::parse($pedido->fecha_pedido)
            )
        ) {
            throw ValidationException::withMessages([
                'fecha_inicio' =>
                    'La fecha de inicio no puede ser anterior a la fecha del pedido.',
            ]);
        }
    }

    private function validarFechaInicioContraPedido(
        string $fechaInicio,
        Pedido $pedido
    ): void {
        if (
            Carbon::parse($fechaInicio)->lt(
                Carbon::parse($pedido->fecha_pedido)
            )
        ) {
            throw ValidationException::withMessages([
                'fecha_inicio' =>
                    'La fecha de inicio no puede ser anterior a la fecha del pedido.',
            ]);
        }
    }

    private function asegurarPedidoElegible(Pedido $pedido): void
    {
        $estado = mb_strtolower(trim((string) $pedido->estado_pedido));

        if (in_array($estado, ['cancelado', 'anulado', 'pagado'], true)) {
            throw ValidationException::withMessages([
                'id_pedido' =>
                    'No se puede crear un plan para un pedido cancelado, anulado o pagado.',
            ]);
        }

        if ((float) $pedido->total <= 0) {
            throw ValidationException::withMessages([
                'id_pedido' =>
                    'El pedido debe tener un total mayor a cero.',
            ]);
        }

        if ($pedido->planPago()->where('state', 'a')->exists()) {
            throw ValidationException::withMessages([
                'id_pedido' =>
                    'Este pedido ya tiene un plan de pago activo.',
            ]);
        }

        if ($pedido->pagos()->where('state', 'a')->exists()) {
            throw ValidationException::withMessages([
                'id_pedido' =>
                    'No se puede crear un plan porque el pedido ya tiene pagos registrados.',
            ]);
        }
    }

    private function asegurarPlanEditable(PlanPago $plan): void
    {
        $cuotasIds = $plan->cuotas()
            ->where('state', 'a')
            ->pluck('id');

        $tieneCuotasPagadas = $plan->cuotas()
            ->where('state', 'a')
            ->where(function ($query): void {
                $query
                    ->where('estado_cuota', 'pagado')
                    ->orWhereNotNull('fecha_pago');
            })
            ->exists();

        $tieneQr = $plan->cuotas()
            ->where('state', 'a')
            ->whereNotNull('pagofacil_transaction_id')
            ->exists();

        $tienePagos = Pago::query()
            ->whereIn('id_cuota', $cuotasIds)
            ->where('state', 'a')
            ->exists();

        if ($tieneCuotasPagadas || $tieneQr || $tienePagos) {
            throw ValidationException::withMessages([
                'plan' =>
                    'No se puede modificar ni eliminar un plan que tiene pagos o transacciones QR asociadas.',
            ]);
        }
    }

    private function construirCuotasIguales(
        float $total,
        int $cantidad,
        string $fechaInicio
    ): array {
        $totalCentavos = (int) round($total * 100);
        $baseCentavos = intdiv($totalCentavos, $cantidad);
        $residuo = $totalCentavos % $cantidad;
        $cuotas = [];

        for ($indice = 0; $indice < $cantidad; $indice++) {
            $montoCentavos = $baseCentavos
                + ($indice < $residuo ? 1 : 0);

            $cuotas[] = [
                'monto' => $montoCentavos / 100,
                'fecha_vencimiento' => Carbon::parse($fechaInicio)
                    ->addMonthsNoOverflow($indice)
                    ->toDateString(),
            ];
        }

        return $cuotas;
    }

    private function crearCuotas(
        PlanPago $plan,
        array $cuotas
    ): void {
        foreach ($cuotas as $index => $cuota) {
            Cuota::query()->create([
                'id_plan_pago' => $plan->id,
                'numero_cuota' => $index + 1,
                'fecha_vencimiento' => $cuota['fecha_vencimiento'],
                'monto' => round((float) $cuota['monto'], 2),
                'estado_cuota' => 'pendiente',
                'fecha_pago' => null,
                'pagofacil_transaction_id' => null,
                'state' => 'a',
            ]);
        }
    }

    private function pedidoPuedeTenerPlan(Pedido $pedido): bool
    {
        $estado = mb_strtolower(trim((string) $pedido->estado_pedido));

        return ! in_array(
            $estado,
            ['cancelado', 'anulado', 'pagado'],
            true
        )
            && (float) $pedido->total > 0
            && (int) $pedido->pagos_activos_count === 0
            && (int) $pedido->planes_activos_count === 0;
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
                'plan_pago_unique_active_pedido'
            );
    }
}
