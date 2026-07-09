<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\Inventario;
use App\Models\Producto;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class InventarioController extends Controller
{
    public function index()
    {
        $num = (new Contador())->contarModel(6);
        return Inertia::render('Inventario/Index', [
            'inventarios' => Inventario::with('producto')->where('state', 'a')->orderByDesc('id')->get(),
            'productos' => Producto::where('state', 'a')->orderBy('nombre')->get(),
            'tiposMovimiento' => [
                ['id' => 'ENTRADA', 'nombre' => 'ENTRADA'],
                ['id' => 'SALIDA', 'nombre' => 'SALIDA'],
                ['id' => 'AJUSTE', 'nombre' => 'AJUSTE'],
                ['id' => 'DEVOLUCION', 'nombre' => 'DEVOLUCION'],
            ],
            'num' => $num,
        ]);
    }

    public function store(Request $request, StockService $stockService)
    {
        $data = $this->validarInventario($request);

        DB::transaction(function () use ($data, $stockService) {
            $stockService->registrarMovimiento(
                (int) $data['id_producto'],
                $data['tipo_movimiento'],
                (int) $data['cantidad'],
                $data['descripcion'] ?? 'Movimiento manual de inventario',
                $data['fecha_movimiento']
            );
        });

        return to_route('inventario.index')->with('success', 'Movimiento de inventario agregado y stock actualizado exitosamente.');
    }

    public function update(Request $request, $id, StockService $stockService)
    {
        $data = $this->validarInventario($request);

        DB::transaction(function () use ($id, $data, $stockService) {
            $inventario = Inventario::findOrFail($id);
            $stockService->actualizarMovimiento($inventario, $data);
        });

        return to_route('inventario.index')->with('success', 'Movimiento de inventario actualizado y stock recalculado exitosamente.');
    }

    public function destroy($id, StockService $stockService)
    {
        DB::transaction(function () use ($id, $stockService) {
            $stockService->desactivarMovimiento(Inventario::findOrFail($id));
        });

        return to_route('inventario.index')->with('success', 'Movimiento de inventario eliminado y stock recalculado exitosamente.');
    }

    private function validarInventario(Request $request): array
    {
        return $request->validate([
            'id_producto' => 'required|exists:productos,id',
            'tipo_movimiento' => 'required|string|in:ENTRADA,SALIDA,AJUSTE,DEVOLUCION,entrada,salida,ajuste,devolucion',
            'cantidad' => 'required|integer|min:0',
            'fecha_movimiento' => 'required|date',
            'descripcion' => 'nullable|string|max:255',
        ], [
            'id_producto.required' => 'Debe seleccionar un producto.',
            'id_producto.exists' => 'El producto seleccionado no existe.',
            'tipo_movimiento.required' => 'Debe seleccionar el tipo de movimiento.',
            'tipo_movimiento.in' => 'El tipo de movimiento debe ser ENTRADA, SALIDA, AJUSTE o DEVOLUCION.',
            'cantidad.required' => 'Debe ingresar la cantidad.',
            'cantidad.integer' => 'La cantidad debe ser un número entero.',
            'cantidad.min' => 'La cantidad no puede ser negativa.',
            'fecha_movimiento.required' => 'Debe ingresar la fecha del movimiento.',
            'fecha_movimiento.date' => 'La fecha del movimiento no tiene un formato válido.',
        ]);
    }
}
