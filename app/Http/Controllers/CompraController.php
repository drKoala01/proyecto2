<?php

namespace App\Http\Controllers;

use App\Models\Compra;
use App\Models\Contador;
use App\Models\DetalleCompra;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class CompraController extends Controller
{
    public function index()
    {
        $num = (new Contador())->contarModel(4);
        $proveedorRole = Role::where('nombre', 'Proveedor')->first();
        $proveedores = Usuario::where('state', 'a')
            ->when($proveedorRole, fn($q) => $q->where('id_rol', $proveedorRole->id))
            ->orderBy('nombre')
            ->get();

        return Inertia::render('Compra/Index', [
            'compras' => Compra::with(['proveedor', 'detalles.producto'])
                ->where('state', 'a')
                ->orderByDesc('id')
                ->get(),
            'proveedores' => $proveedores,
            'productos' => Producto::where('state', 'a')->orderBy('nombre')->get(),
            'num' => $num,
        ]);
    }

    public function store(Request $request, StockService $stockService)
    {
        $data = $this->validarCompra($request);

        DB::transaction(function () use ($data, $stockService) {
            $compra = Compra::create([
                'fecha_compra' => $data['fecha_compra'],
                'id_proveedor' => $data['id_proveedor'] ?? null,
                'total' => 0,
                'estado_compra' => $data['estado_compra'],
                'observacion' => $data['observacion'] ?? null,
                'state' => 'a',
            ]);

            $total = $this->guardarDetalles($compra, $data['detalles'], $stockService);
            $compra->update(['total' => $total]);
        });

        return to_route('compra.index')->with('success', 'Compra agregada exitosamente. El stock fue actualizado como ENTRADA de inventario.');
    }

    public function update(Request $request, $id, StockService $stockService)
    {
        $data = $this->validarCompra($request);

        DB::transaction(function () use ($data, $id, $stockService) {
            $compra = Compra::findOrFail($id);

            $stockService->desactivarMovimientosOrigen('COMPRA', $compra->id);
            DetalleCompra::where('id_compra', $compra->id)->update(['state' => 'i']);

            $compra->update([
                'fecha_compra' => $data['fecha_compra'],
                'id_proveedor' => $data['id_proveedor'] ?? null,
                'estado_compra' => $data['estado_compra'],
                'observacion' => $data['observacion'] ?? null,
            ]);

            $total = $this->guardarDetalles($compra, $data['detalles'], $stockService);
            $compra->update(['total' => $total]);
        });

        return to_route('compra.index')->with('success', 'Compra actualizada exitosamente. El stock fue recalculado.');
    }

    public function destroy($id, StockService $stockService)
    {
        DB::transaction(function () use ($id, $stockService) {
            Compra::findOrFail($id)->update(['state' => 'i']);
            DetalleCompra::where('id_compra', $id)->update(['state' => 'i']);
            $stockService->desactivarMovimientosOrigen('COMPRA', (int) $id);
        });

        return to_route('compra.index')->with('success', 'Compra eliminada exitosamente. El stock fue recalculado.');
    }

    private function validarCompra(Request $request): array
    {
        return $request->validate([
            'fecha_compra' => 'required|date',
            'id_proveedor' => 'nullable|exists:users,id',
            'estado_compra' => 'required|string|max:100',
            'observacion' => 'nullable|string|max:255',
            'detalles' => 'required|array|min:1',
            'detalles.*.id_producto' => 'required|exists:productos,id',
            'detalles.*.cantidad' => 'required|integer|min:1',
            'detalles.*.precio_compra' => 'required|numeric|min:0',
        ], [
            'fecha_compra.required' => 'Debe ingresar la fecha de compra.',
            'fecha_compra.date' => 'La fecha de compra no tiene un formato válido.',
            'id_proveedor.exists' => 'El proveedor seleccionado no existe.',
            'estado_compra.required' => 'Debe ingresar el estado de la compra.',
            'detalles.required' => 'Debe agregar al menos un producto a la compra.',
            'detalles.min' => 'Debe agregar al menos un producto a la compra.',
            'detalles.*.id_producto.required' => 'Debe seleccionar el producto del detalle.',
            'detalles.*.id_producto.exists' => 'Uno de los productos seleccionados no existe.',
            'detalles.*.cantidad.required' => 'Debe ingresar la cantidad del producto.',
            'detalles.*.cantidad.integer' => 'La cantidad debe ser un número entero.',
            'detalles.*.cantidad.min' => 'La cantidad debe ser mayor o igual a 1.',
            'detalles.*.precio_compra.required' => 'Debe ingresar el precio de compra.',
            'detalles.*.precio_compra.numeric' => 'El precio de compra debe ser numérico.',
            'detalles.*.precio_compra.min' => 'El precio de compra no puede ser negativo.',
        ]);
    }

    private function guardarDetalles(Compra $compra, array $detalles, StockService $stockService): float
    {
        $total = 0;

        foreach ($detalles as $detalle) {
            $cantidad = (int) $detalle['cantidad'];
            $precioCompra = (float) $detalle['precio_compra'];
            $subtotal = $cantidad * $precioCompra;
            $total += $subtotal;

            DetalleCompra::create([
                'id_compra' => $compra->id,
                'id_producto' => $detalle['id_producto'],
                'cantidad' => $cantidad,
                'precio_compra' => $precioCompra,
                'subtotal' => $subtotal,
                'state' => 'a',
            ]);

            $stockService->registrarMovimiento(
                (int) $detalle['id_producto'],
                'ENTRADA',
                $cantidad,
                "Entrada automática por compra #{$compra->id}",
                $compra->fecha_compra,
                'COMPRA',
                $compra->id
            );
        }

        return $total;
    }
}
