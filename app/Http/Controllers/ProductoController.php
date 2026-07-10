<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Producto;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProductoController extends Controller
{
    public function index(): Response
    {
        $num = (new Contador())->contarModel(3);

        return Inertia::render('Producto/Index', [
            'productos' => Producto::query()
                ->where('state', 'a')
                ->orderBy('id')
                ->get(),
            'num' => $num,
        ]);
    }

    public function store(
        Request $request,
        StockService $stockService
    ): RedirectResponse {
        $data = $this->validarProducto($request);

        DB::transaction(function () use ($data, $stockService): void {
            $producto = Producto::query()->create([
                ...$data,
                'stock_actual' => 0,
                'state' => 'a',
            ]);

            $stockService->registrarMovimiento(
                (int) $producto->id,
                'AJUSTE',
                0,
                'Stock inicial al crear producto',
                now()->toDateString(),
                'PRODUCTO',
                (int) $producto->id
            );
        });

        return to_route('producto.index')
            ->with('success', 'Producto agregado exitosamente.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $producto = Producto::query()
            ->where('state', 'a')
            ->findOrFail($id);

        $data = $this->validarProducto($request, $producto->id);

        $producto->update($data);

        return to_route('producto.index')
            ->with('success', 'Producto actualizado exitosamente.');
    }

    public function destroy(int $id): RedirectResponse
    {
        Producto::query()
            ->where('state', 'a')
            ->findOrFail($id)
            ->update(['state' => 'i']);

        return to_route('producto.index')
            ->with('success', 'Producto eliminado exitosamente.');
    }

    private function validarProducto(
        Request $request,
        ?int $productoId = null
    ): array {
        $this->normalizarEntrada($request);

        $codigoQrUnico = Rule::unique('productos', 'codigo_qr')
            ->where(fn ($query) => $query->where('state', 'a'));

        if ($productoId !== null) {
            $codigoQrUnico->ignore($productoId);
        }

        $data = $request->validate(
            [
                'nombre' => [
                    'bail',
                    'required',
                    'string',
                    'min:2',
                    'max:255',
                ],
                'descripcion' => [
                    'nullable',
                    'string',
                    'max:255',
                ],
                'categoria' => [
                    'nullable',
                    'string',
                    'max:100',
                ],
                'marca' => [
                    'nullable',
                    'string',
                    'max:100',
                ],
                'unidad_medida' => [
                    'nullable',
                    'string',
                    'max:100',
                ],
                'precio_compra' => [
                    'bail',
                    'required',
                    'numeric',
                    'min:0',
                    'max:99999999.99',
                    'decimal:0,2',
                ],
                'precio_venta' => [
                    'bail',
                    'required',
                    'numeric',
                    'min:0',
                    'max:99999999.99',
                    'decimal:0,2',
                ],
                'codigo_qr' => [
                    'nullable',
                    'string',
                    'max:255',
                    'regex:/^[A-Z0-9][A-Z0-9._-]*$/',
                    $codigoQrUnico,
                ],
                'stock_minimo' => [
                    'bail',
                    'required',
                    'integer',
                    'min:0',
                    'max:1000000000',
                ],
            ],
            [
                'nombre.required' =>
                    'Debe ingresar el nombre del producto.',
                'nombre.string' =>
                    'El nombre del producto debe ser texto.',
                'nombre.min' =>
                    'El nombre del producto debe tener al menos 2 caracteres.',
                'nombre.max' =>
                    'El nombre del producto no puede superar los 255 caracteres.',

                'descripcion.string' =>
                    'La descripción debe ser texto.',
                'descripcion.max' =>
                    'La descripción no puede superar los 255 caracteres.',

                'categoria.string' =>
                    'La categoría debe ser texto.',
                'categoria.max' =>
                    'La categoría no puede superar los 100 caracteres.',

                'marca.string' =>
                    'La marca debe ser texto.',
                'marca.max' =>
                    'La marca no puede superar los 100 caracteres.',

                'unidad_medida.string' =>
                    'La unidad de medida debe ser texto.',
                'unidad_medida.max' =>
                    'La unidad de medida no puede superar los 100 caracteres.',

                'precio_compra.required' =>
                    'Debe ingresar el precio de compra.',
                'precio_compra.numeric' =>
                    'El precio de compra debe ser un número.',
                'precio_compra.min' =>
                    'El precio de compra no puede ser negativo.',
                'precio_compra.max' =>
                    'El precio de compra supera el máximo permitido.',
                'precio_compra.decimal' =>
                    'El precio de compra puede tener como máximo 2 decimales.',

                'precio_venta.required' =>
                    'Debe ingresar el precio de venta.',
                'precio_venta.numeric' =>
                    'El precio de venta debe ser un número.',
                'precio_venta.min' =>
                    'El precio de venta no puede ser negativo.',
                'precio_venta.max' =>
                    'El precio de venta supera el máximo permitido.',
                'precio_venta.decimal' =>
                    'El precio de venta puede tener como máximo 2 decimales.',

                'codigo_qr.string' =>
                    'El código QR debe ser texto.',
                'codigo_qr.max' =>
                    'El código QR no puede superar los 255 caracteres.',
                'codigo_qr.regex' =>
                    'El código QR solo puede contener letras, números, puntos, guiones y guiones bajos.',
                'codigo_qr.unique' =>
                    'El código QR ya está asignado a otro producto activo.',

                'stock_minimo.required' =>
                    'Debe ingresar el stock mínimo.',
                'stock_minimo.integer' =>
                    'El stock mínimo debe ser un número entero.',
                'stock_minimo.min' =>
                    'El stock mínimo no puede ser negativo.',
                'stock_minimo.max' =>
                    'El stock mínimo supera el máximo permitido.',
            ]
        );

        $data['precio_compra'] = round(
            (float) $data['precio_compra'],
            2
        );
        $data['precio_venta'] = round(
            (float) $data['precio_venta'],
            2
        );
        $data['stock_minimo'] = (int) $data['stock_minimo'];

        return $data;
    }

    private function normalizarEntrada(Request $request): void
    {
        $request->merge([
            'nombre' => $this->normalizarTexto(
                $request->input('nombre')
            ),
            'descripcion' => $this->normalizarTexto(
                $request->input('descripcion')
            ),
            'categoria' => $this->normalizarTexto(
                $request->input('categoria')
            ),
            'marca' => $this->normalizarTexto(
                $request->input('marca')
            ),
            'unidad_medida' => $this->normalizarTexto(
                $request->input('unidad_medida')
            ),
            'codigo_qr' => $this->normalizarCodigo(
                $request->input('codigo_qr')
            ),
        ]);
    }

    private function normalizarTexto(mixed $valor): mixed
    {
        if (! is_string($valor)) {
            return $valor;
        }

        $valor = preg_replace('/\s+/u', ' ', trim($valor)) ?? trim($valor);

        return $valor === '' ? null : $valor;
    }

    private function normalizarCodigo(mixed $valor): mixed
    {
        $valor = $this->normalizarTexto($valor);

        return is_string($valor)
            ? mb_strtoupper($valor)
            : $valor;
    }
}
