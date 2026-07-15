<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Producto;
use App\Models\Proveedor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProveedorController extends Controller
{
    private const MONTO_MAXIMO = 99999999.99;

    public function index(): Response
    {
        $num = (new Contador())->contarModel(24);

        return Inertia::render('Proveedor/Index', [
            'proveedores' => Proveedor::query()
                ->with([
                    'productos' => fn ($query) => $query
                        ->where('productos.state', 'a')
                        ->orderBy('productos.nombre'),
                ])
                ->where('state', 'a')
                ->orderBy('razon_social')
                ->get(),
            'productos' => Producto::query()
                ->where('state', 'a')
                ->orderBy('nombre')
                ->get(),
            'num' => $num,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validarProveedor($request);

        DB::transaction(function () use ($data): void {
            $productos = $data['productos'];
            unset($data['productos']);

            $proveedor = Proveedor::query()->create([
                ...$data,
                'state' => 'a',
            ]);

            $this->sincronizarProductos(
                $proveedor,
                $productos
            );
        });

        return to_route('proveedor.index')->with(
            'success',
            'Proveedor registrado exitosamente.'
        );
    }

    public function update(
        Request $request,
        int $id
    ): RedirectResponse {
        $proveedor = Proveedor::query()
            ->where('state', 'a')
            ->findOrFail($id);

        $data = $this->validarProveedor(
            $request,
            $proveedor->id
        );

        DB::transaction(
            function () use ($data, $proveedor): void {
                $productos = $data['productos'];
                unset($data['productos']);

                $proveedor->update($data);

                $this->sincronizarProductos(
                    $proveedor,
                    $productos
                );
            }
        );

        return to_route('proveedor.index')->with(
            'success',
            'Proveedor actualizado exitosamente.'
        );
    }

    public function destroy(int $id): RedirectResponse
    {
        DB::transaction(function () use ($id): void {
            $proveedor = Proveedor::query()
                ->where('state', 'a')
                ->lockForUpdate()
                ->findOrFail($id);

            $proveedor->update(['state' => 'i']);

            DB::table('proveedor_producto')
                ->where('id_proveedor', $proveedor->id)
                ->where('state', 'a')
                ->update([
                    'state' => 'i',
                    'updated_at' => now(),
                ]);
        });

        return to_route('proveedor.index')->with(
            'success',
            'Proveedor desactivado exitosamente. '
            . 'Las compras históricas se conservaron.'
        );
    }

    private function validarProveedor(
        Request $request,
        ?int $proveedorId = null
    ): array {
        $this->normalizarEntrada($request);

        $nitUnico = Rule::unique(
            'proveedores',
            'nit'
        );

        $emailUnico = Rule::unique(
            'proveedores',
            'email'
        );

        if ($proveedorId !== null) {
            $nitUnico->ignore($proveedorId);
            $emailUnico->ignore($proveedorId);
        }

        $data = $request->validate(
            [
                'razon_social' => [
                    'bail',
                    'required',
                    'string',
                    'min:2',
                    'max:255',
                ],
                'nombre_comercial' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
                'nit' => [
                    'nullable',
                    'string',
                    'max:50',
                    'regex:/^[A-Z0-9.\-\/ ]+$/',
                    $nitUnico,
                ],
                'nombre_contacto' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
                'telefono' => [
                    'nullable',
                    'string',
                    'max:30',
                    'regex:/^[0-9+()\- ]+$/',
                ],
                'email' => [
                    'nullable',
                    'email:rfc',
                    'max:255',
                    $emailUnico,
                ],
                'direccion' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
                'observacion' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
                'productos' => [
                    'present',
                    'array',
                    'max:500',
                ],
                'productos.*.id_producto' => [
                    'bail',
                    'required',
                    'integer',
                    'distinct',
                    Rule::exists('productos', 'id')
                        ->where(
                            fn ($query) => $query
                                ->where('state', 'a')
                        ),
                ],
                'productos.*.codigo_proveedor' => [
                    'nullable',
                    'string',
                    'max:100',
                    'regex:/^[A-Z0-9._\-\/ ]+$/',
                ],
                'productos.*.precio_referencia' => [
                    'nullable',
                    'numeric',
                    'min:0',
                    'max:' . self::MONTO_MAXIMO,
                    'decimal:0,2',
                ],
                'productos.*.plazo_entrega_dias' => [
                    'nullable',
                    'integer',
                    'min:0',
                    'max:3650',
                ],
            ],
            [
                'razon_social.required' =>
                    'Debe ingresar la razón social.',
                'razon_social.string' =>
                    'La razón social debe ser texto.',
                'razon_social.min' =>
                    'La razón social debe tener al menos 2 caracteres.',
                'razon_social.max' =>
                    'La razón social no puede superar 255 caracteres.',

                'nombre_comercial.string' =>
                    'El nombre comercial debe ser texto.',
                'nombre_comercial.max' =>
                    'El nombre comercial no puede superar 255 caracteres.',

                'nit.string' =>
                    'El NIT debe ser texto.',
                'nit.max' =>
                    'El NIT no puede superar 50 caracteres.',
                'nit.regex' =>
                    'El NIT contiene caracteres no permitidos.',
                'nit.unique' =>
                    'El NIT ya está registrado en otro proveedor.',

                'nombre_contacto.string' =>
                    'El nombre de contacto debe ser texto.',
                'nombre_contacto.max' =>
                    'El contacto no puede superar 255 caracteres.',

                'telefono.string' =>
                    'El teléfono debe ser texto.',
                'telefono.max' =>
                    'El teléfono no puede superar 30 caracteres.',
                'telefono.regex' =>
                    'El teléfono contiene caracteres no permitidos.',

                'email.email' =>
                    'El correo electrónico no tiene un formato válido.',
                'email.max' =>
                    'El correo no puede superar 255 caracteres.',
                'email.unique' =>
                    'El correo ya está registrado en otro proveedor.',

                'direccion.string' =>
                    'La dirección debe ser texto.',
                'direccion.max' =>
                    'La dirección no puede superar 255 caracteres.',

                'observacion.string' =>
                    'La observación debe ser texto.',
                'observacion.max' =>
                    'La observación no puede superar 255 caracteres.',

                'productos.present' =>
                    'Debe enviar la selección de productos.',
                'productos.array' =>
                    'La selección de productos no tiene un formato válido.',
                'productos.max' =>
                    'No puede asociar más de 500 productos.',

                'productos.*.id_producto.required' =>
                    'Uno de los productos no tiene identificador.',
                'productos.*.id_producto.integer' =>
                    'Uno de los productos seleccionados no es válido.',
                'productos.*.id_producto.distinct' =>
                    'No puede repetir el mismo producto.',
                'productos.*.id_producto.exists' =>
                    'Uno de los productos no existe o está inactivo.',

                'productos.*.codigo_proveedor.string' =>
                    'El código del proveedor debe ser texto.',
                'productos.*.codigo_proveedor.max' =>
                    'El código del proveedor no puede superar 100 caracteres.',
                'productos.*.codigo_proveedor.regex' =>
                    'El código del proveedor contiene caracteres no permitidos.',

                'productos.*.precio_referencia.numeric' =>
                    'El precio de referencia debe ser un número.',
                'productos.*.precio_referencia.min' =>
                    'El precio de referencia no puede ser negativo.',
                'productos.*.precio_referencia.max' =>
                    'El precio de referencia supera el máximo permitido.',
                'productos.*.precio_referencia.decimal' =>
                    'El precio puede tener como máximo 2 decimales.',

                'productos.*.plazo_entrega_dias.integer' =>
                    'El plazo de entrega debe ser un número entero.',
                'productos.*.plazo_entrega_dias.min' =>
                    'El plazo de entrega no puede ser negativo.',
                'productos.*.plazo_entrega_dias.max' =>
                    'El plazo de entrega supera el máximo permitido.',
            ]
        );

        $data['productos'] = array_map(
            static fn (array $producto): array => [
                'id_producto' => (int) $producto['id_producto'],
                'codigo_proveedor' =>
                    $producto['codigo_proveedor'] ?? null,
                'precio_referencia' =>
                    isset($producto['precio_referencia'])
                    && $producto['precio_referencia'] !== null
                        ? round(
                            (float) $producto['precio_referencia'],
                            2
                        )
                        : null,
                'plazo_entrega_dias' =>
                    isset($producto['plazo_entrega_dias'])
                    && $producto['plazo_entrega_dias'] !== null
                        ? (int) $producto['plazo_entrega_dias']
                        : null,
            ],
            $data['productos']
        );

        return $data;
    }

    private function sincronizarProductos(
        Proveedor $proveedor,
        array $productos
    ): void {
        $productoIds = collect($productos)
            ->pluck('id_producto')
            ->map(fn ($id) => (int) $id)
            ->values();

        $consulta = DB::table('proveedor_producto')
            ->where('id_proveedor', $proveedor->id)
            ->where('state', 'a');

        if ($productoIds->isEmpty()) {
            $consulta->update([
                'state' => 'i',
                'updated_at' => now(),
            ]);
        } else {
            $consulta
                ->whereNotIn('id_producto', $productoIds)
                ->update([
                    'state' => 'i',
                    'updated_at' => now(),
                ]);
        }

        foreach ($productos as $producto) {
            DB::table('proveedor_producto')->updateOrInsert(
                [
                    'id_proveedor' => $proveedor->id,
                    'id_producto' => $producto['id_producto'],
                ],
                [
                    'codigo_proveedor' =>
                        $producto['codigo_proveedor'],
                    'precio_referencia' =>
                        $producto['precio_referencia'],
                    'plazo_entrega_dias' =>
                        $producto['plazo_entrega_dias'],
                    'state' => 'a',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    private function normalizarEntrada(Request $request): void
    {
        $productos = $request->input('productos', []);

        if (is_array($productos)) {
            $productos = array_map(
                function (mixed $producto): mixed {
                    if (! is_array($producto)) {
                        return $producto;
                    }

                    return [
                        'id_producto' =>
                            $producto['id_producto'] ?? null,
                        'codigo_proveedor' =>
                            $this->normalizarCodigo(
                                $producto['codigo_proveedor']
                                    ?? null
                            ),
                        'precio_referencia' =>
                            $this->normalizarNullable(
                                $producto['precio_referencia']
                                    ?? null
                            ),
                        'plazo_entrega_dias' =>
                            $this->normalizarNullable(
                                $producto['plazo_entrega_dias']
                                    ?? null
                            ),
                    ];
                },
                $productos
            );
        }

        $request->merge([
            'razon_social' => $this->normalizarTexto(
                $request->input('razon_social')
            ),
            'nombre_comercial' => $this->normalizarTexto(
                $request->input('nombre_comercial')
            ),
            'nit' => $this->normalizarCodigo(
                $request->input('nit')
            ),
            'nombre_contacto' => $this->normalizarTexto(
                $request->input('nombre_contacto')
            ),
            'telefono' => $this->normalizarTexto(
                $request->input('telefono')
            ),
            'email' => $this->normalizarEmail(
                $request->input('email')
            ),
            'direccion' => $this->normalizarTexto(
                $request->input('direccion')
            ),
            'observacion' => $this->normalizarTexto(
                $request->input('observacion')
            ),
            'productos' => $productos,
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

    private function normalizarCodigo(mixed $valor): mixed
    {
        $valor = $this->normalizarTexto($valor);

        return is_string($valor)
            ? mb_strtoupper($valor)
            : $valor;
    }

    private function normalizarEmail(mixed $valor): mixed
    {
        $valor = $this->normalizarTexto($valor);

        return is_string($valor)
            ? mb_strtolower($valor)
            : $valor;
    }

    private function normalizarNullable(mixed $valor): mixed
    {
        return $valor === '' ? null : $valor;
    }
}
