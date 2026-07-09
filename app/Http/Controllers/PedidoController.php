<?php

namespace App\Http\Controllers;

use App\Models\Contador;
use App\Models\DetallePedido;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class PedidoController extends Controller
{
    public function index()
    {
        $num = (new Contador())->contarModel(7);
        $clienteRole = Role::where('nombre', 'Cliente')->first();
        $clientes = Usuario::where('state', 'a')
            ->when($clienteRole, fn($q) => $q->where('id_rol', $clienteRole->id))
            ->orderBy('nombre')
            ->get();

        return Inertia::render('Pedido/Index', [
            'pedidos' => Pedido::with(['cliente', 'detalles.producto', 'pagos', 'planPago.cuotas'])
                ->where('state', 'a')
                ->orderByDesc('id')
                ->get(),
            'clientes' => $clientes,
            'productos' => Producto::where('state', 'a')->orderBy('nombre')->get(),
            'num' => $num,
        ]);
    }

    public function store(Request $request, StockService $stockService)
    {
        $data = $this->validarPedido($request);

        DB::transaction(function () use ($data, $stockService) {
            $pedido = Pedido::create([
                'fecha_pedido' => $data['fecha_pedido'],
                'id_cliente' => $data['id_cliente'] ?? null,
                'total' => 0,
                'estado_pedido' => $data['estado_pedido'],
                'observacion' => $data['observacion'] ?? null,
                'state' => 'a',
            ]);

            $total = $this->guardarDetalles($pedido, $data['detalles'], $stockService);
            $pedido->update(['total' => $total]);
        });

        return to_route('pedido.index')->with('success', 'Pedido agregado exitosamente. El stock fue actualizado como SALIDA de inventario.');
    }

    public function update(Request $request, $id, StockService $stockService)
    {
        $data = $this->validarPedido($request);

        DB::transaction(function () use ($data, $id, $stockService) {
            $pedido = Pedido::findOrFail($id);

            $stockService->desactivarMovimientosOrigen('PEDIDO', $pedido->id);
            DetallePedido::where('id_pedido', $pedido->id)->update(['state' => 'i']);

            $pedido->update([
                'fecha_pedido' => $data['fecha_pedido'],
                'id_cliente' => $data['id_cliente'] ?? null,
                'estado_pedido' => $data['estado_pedido'],
                'observacion' => $data['observacion'] ?? null,
            ]);

            $total = $this->guardarDetalles($pedido, $data['detalles'], $stockService);
            $pedido->update(['total' => $total]);
        });

        return to_route('pedido.index')->with('success', 'Pedido actualizado exitosamente. El stock fue recalculado.');
    }

    public function destroy($id, StockService $stockService)
    {
        DB::transaction(function () use ($id, $stockService) {
            Pedido::findOrFail($id)->update(['state' => 'i']);
            DetallePedido::where('id_pedido', $id)->update(['state' => 'i']);
            $stockService->desactivarMovimientosOrigen('PEDIDO', (int) $id);
        });

        return to_route('pedido.index')->with('success', 'Pedido eliminado exitosamente. El stock fue recalculado.');
    }

    private function validarPedido(Request $request): array
    {
        return $request->validate([
            'fecha_pedido' => 'required|date',
            'id_cliente' => 'nullable|exists:users,id',
            'estado_pedido' => 'required|string|max:100',
            'observacion' => 'nullable|string|max:255',
            'detalles' => 'required|array|min:1',
            'detalles.*.id_producto' => 'required|exists:productos,id',
            'detalles.*.cantidad' => 'required|integer|min:1',
            'detalles.*.precio_venta' => 'required|numeric|min:0',
        ], [
            'fecha_pedido.required' => 'Debe ingresar la fecha del pedido.',
            'fecha_pedido.date' => 'La fecha del pedido no tiene un formato válido.',
            'id_cliente.exists' => 'El cliente seleccionado no existe.',
            'estado_pedido.required' => 'Debe ingresar el estado del pedido.',
            'detalles.required' => 'Debe agregar al menos un producto al pedido.',
            'detalles.min' => 'Debe agregar al menos un producto al pedido.',
            'detalles.*.id_producto.required' => 'Debe seleccionar el producto del detalle.',
            'detalles.*.id_producto.exists' => 'Uno de los productos seleccionados no existe.',
            'detalles.*.cantidad.required' => 'Debe ingresar la cantidad del producto.',
            'detalles.*.cantidad.integer' => 'La cantidad debe ser un número entero.',
            'detalles.*.cantidad.min' => 'La cantidad debe ser mayor o igual a 1.',
            'detalles.*.precio_venta.required' => 'Debe ingresar el precio de venta.',
            'detalles.*.precio_venta.numeric' => 'El precio de venta debe ser numérico.',
            'detalles.*.precio_venta.min' => 'El precio de venta no puede ser negativo.',
        ]);
    }

    private function guardarDetalles(Pedido $pedido, array $detalles, StockService $stockService): float
    {
        $total = 0;
        $descuentaStock = $this->pedidoDescuentaStock($pedido->estado_pedido);

        foreach ($detalles as $detalle) {
            $cantidad = (int) $detalle['cantidad'];
            $precioVenta = (float) $detalle['precio_venta'];
            $subtotal = $cantidad * $precioVenta;
            $total += $subtotal;

            DetallePedido::create([
                'id_pedido' => $pedido->id,
                'id_producto' => $detalle['id_producto'],
                'cantidad' => $cantidad,
                'precio_venta' => $precioVenta,
                'subtotal' => $subtotal,
                'state' => 'a',
            ]);

            if ($descuentaStock) {
                $stockService->registrarMovimiento(
                    (int) $detalle['id_producto'],
                    'SALIDA',
                    $cantidad,
                    "Salida automática por pedido #{$pedido->id}",
                    $pedido->fecha_pedido,
                    'PEDIDO',
                    $pedido->id
                );
            }
        }

        return $total;
    }

    private function pedidoDescuentaStock(?string $estado): bool
    {
        return !in_array(strtolower(trim((string) $estado)), ['cancelado', 'anulado'], true);
    }
}
