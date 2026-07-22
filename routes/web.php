<?php

use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ClienteCuotaController;
use App\Http\Controllers\CompraController;
use App\Http\Controllers\CuotaController;
use App\Http\Controllers\EntregaController;
use App\Http\Controllers\InventarioController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\PagoFacilWebHookController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\PlanPagoController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UsuarioController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Landing'));

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', function (Request $request) {
        $destinos = [
            ['Reportes', 'reportes.index'],
            ['Pedido', 'pedido.index'],
            ['MisCuotas', 'mis-cuotas.index'],
            ['Producto', 'producto.index'],
            ['Compra', 'compra.index'],
            ['Inventario', 'inventario.index'],
            ['Entrega', 'entrega.index'],
            ['Pago', 'pago.index'],
            ['PlanPago', 'planes.index'],
            ['Cuota', 'cuota.index'],
            ['RegistroCliente', 'cliente.index'],
            ['Proveedor', 'proveedor.index'],
            ['Usuario', 'usuario.index'],
            ['Rol', 'rol.index'],
        ];

        foreach ($destinos as [$funcionalidad, $ruta]) {
            if ($request->user()->tienePermiso($funcionalidad, 'leer')) {
                return to_route($ruta);
            }
        }

        abort(403, 'Tu usuario no tiene módulos habilitados.');
    })->name('dashboard');

    Route::get('/notificaciones/resumen', [NotificacionController::class, 'resumen'])
        ->name('notificaciones.resumen');
    Route::post('/notificaciones/{notificacion}/leer', [NotificacionController::class, 'marcarLeida'])
        ->whereUuid('notificacion')
        ->name('notificaciones.leer');
    Route::post('/notificaciones/leer-todas', [NotificacionController::class, 'marcarTodasLeidas'])
        ->name('notificaciones.leerTodas');

    Route::get('/mis-cuotas', [ClienteCuotaController::class, 'index'])
        ->middleware('permiso:MisCuotas,leer')
        ->name('mis-cuotas.index');
    Route::post('/mis-cuotas/{cuota}/pagar-qr', [ClienteCuotaController::class, 'pagarQr'])
        ->middleware('permiso:MisCuotas,agregar')
        ->name('mis-cuotas.pagarQR');

    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');

    Route::get('/rol', [RoleController::class, 'index'])
        ->middleware('permiso:Rol,leer')
        ->name('rol.index');
    Route::post('/rol', [RoleController::class, 'store'])
        ->middleware('permiso:Rol,agregar')
        ->name('rol.store');
    Route::put('/rol/{rol}', [RoleController::class, 'update'])
        ->middleware('permiso:Rol,modificar')
        ->name('rol.update');
    Route::put('/rol/{rol}/permisos', [RoleController::class, 'actualizarPermisos'])
        ->middleware('permiso:Rol,modificar')
        ->name('rol.permisos.update');
    Route::delete('/rol/{rol}', [RoleController::class, 'destroy'])
        ->middleware('permiso:Rol,borrar')
        ->name('rol.destroy');

    Route::get('/usuario', [UsuarioController::class, 'index'])
        ->middleware('permiso:Usuario,leer')
        ->name('usuario.index');
    Route::post('/usuario', [UsuarioController::class, 'store'])
        ->middleware('permiso:Usuario,agregar')
        ->name('usuario.store');
    Route::put('/usuario/{usuario}', [UsuarioController::class, 'update'])
        ->middleware('permiso:Usuario,modificar')
        ->name('usuario.update');
    Route::delete('/usuario/{usuario}', [UsuarioController::class, 'destroy'])
        ->middleware('permiso:Usuario,borrar')
        ->name('usuario.destroy');


    Route::get('/clientes', [ClienteController::class, 'index'])
        ->middleware('permiso:RegistroCliente,leer')
        ->name('cliente.index');
    Route::post('/clientes', [ClienteController::class, 'store'])
        ->middleware('permiso:RegistroCliente,agregar')
        ->name('cliente.store');
    Route::put('/clientes/{cliente}', [ClienteController::class, 'update'])
        ->middleware('permiso:RegistroCliente,modificar')
        ->name('cliente.update');
    Route::delete('/clientes/{cliente}', [ClienteController::class, 'destroy'])
        ->middleware('permiso:RegistroCliente,borrar')
        ->name('cliente.destroy');

    Route::get('/proveedor', [ProveedorController::class, 'index'])
        ->middleware('permiso:Proveedor,leer')
        ->name('proveedor.index');
    Route::post('/proveedor', [ProveedorController::class, 'store'])
        ->middleware('permiso:Proveedor,agregar')
        ->name('proveedor.store');
    Route::put('/proveedor/{proveedor}', [ProveedorController::class, 'update'])
        ->middleware('permiso:Proveedor,modificar')
        ->name('proveedor.update');
    Route::delete('/proveedor/{proveedor}', [ProveedorController::class, 'destroy'])
        ->middleware('permiso:Proveedor,borrar')
        ->name('proveedor.destroy');

    Route::get('/producto', [ProductoController::class, 'index'])
        ->middleware('permiso:Producto,leer')
        ->name('producto.index');
    Route::post('/producto', [ProductoController::class, 'store'])
        ->middleware('permiso:Producto,agregar')
        ->name('producto.store');
    Route::put('/producto/{producto}', [ProductoController::class, 'update'])
        ->middleware('permiso:Producto,modificar')
        ->name('producto.update');
    Route::delete('/producto/{producto}', [ProductoController::class, 'destroy'])
        ->middleware('permiso:Producto,borrar')
        ->name('producto.destroy');

    Route::get('/compra', [CompraController::class, 'index'])
        ->middleware('permiso:Compra,leer')
        ->name('compra.index');
    Route::post('/compra', [CompraController::class, 'store'])
        ->middleware('permiso:Compra,agregar')
        ->name('compra.store');
    Route::put('/compra/{compra}', [CompraController::class, 'update'])
        ->middleware('permiso:Compra,modificar')
        ->name('compra.update');
    Route::delete('/compra/{compra}', [CompraController::class, 'destroy'])
        ->middleware('permiso:Compra,borrar')
        ->name('compra.destroy');

    Route::get('/inventario', [InventarioController::class, 'index'])
        ->middleware('permiso:Inventario,leer')
        ->name('inventario.index');
    Route::post('/inventario', [InventarioController::class, 'store'])
        ->middleware('permiso:Inventario,agregar')
        ->name('inventario.store');
    Route::put('/inventario/{inventario}', [InventarioController::class, 'update'])
        ->middleware('permiso:Inventario,modificar')
        ->name('inventario.update');
    Route::delete('/inventario/{inventario}', [InventarioController::class, 'destroy'])
        ->middleware('permiso:Inventario,borrar')
        ->name('inventario.destroy');

    Route::get('/pedido', [PedidoController::class, 'index'])
        ->middleware('permiso:Pedido,leer')
        ->name('pedido.index');
    Route::post('/pedido', [PedidoController::class, 'store'])
        ->middleware('permiso:Pedido,agregar')
        ->name('pedido.store');
    Route::put('/pedido/{pedido}', [PedidoController::class, 'update'])
        ->middleware('permiso:Pedido,modificar')
        ->name('pedido.update');
    Route::delete('/pedido/{pedido}', [PedidoController::class, 'destroy'])
        ->middleware('permiso:Pedido,borrar')
        ->name('pedido.destroy');

    Route::get('/entrega', [EntregaController::class, 'index'])
        ->middleware('permiso:Entrega,leer')
        ->name('entrega.index');
    Route::post('/entrega', [EntregaController::class, 'store'])
        ->middleware('permiso:Entrega,agregar')
        ->name('entrega.store');
    Route::put('/entrega/{entrega}', [EntregaController::class, 'update'])
        ->middleware('permiso:Entrega,modificar')
        ->name('entrega.update');
    Route::delete('/entrega/{entrega}', [EntregaController::class, 'destroy'])
        ->middleware('permiso:Entrega,borrar')
        ->name('entrega.destroy');

    Route::get('/pago', [PagoController::class, 'index'])
        ->middleware('permiso:Pago,leer')
        ->name('pago.index');
    Route::post('/pago', [PagoController::class, 'store'])
        ->middleware('permiso:Pago,agregar')
        ->name('pago.store');
    Route::put('/pago/{pago}', [PagoController::class, 'update'])
        ->middleware('permiso:Pago,modificar')
        ->name('pago.update');
    Route::delete('/pago/{pago}', [PagoController::class, 'destroy'])
        ->middleware('permiso:Pago,borrar')
        ->name('pago.destroy');

    Route::get('/planes', [PlanPagoController::class, 'index'])
        ->middleware('permiso:PlanPago,leer')
        ->name('planes.index');
    Route::post('/planes', [PlanPagoController::class, 'store'])
        ->middleware('permiso:PlanPago,agregar')
        ->name('planes.store');
    Route::put('/planes/{plane}', [PlanPagoController::class, 'update'])
        ->middleware('permiso:PlanPago,modificar')
        ->name('planes.update');
    Route::delete('/planes/{plane}', [PlanPagoController::class, 'destroy'])
        ->middleware('permiso:PlanPago,borrar')
        ->name('planes.destroy');

    Route::get('/cuota', [CuotaController::class, 'index'])
        ->middleware('permiso:Cuota,leer')
        ->name('cuota.index');
    Route::post('/cuota', [CuotaController::class, 'store'])
        ->middleware('permiso:Cuota,agregar')
        ->name('cuota.store');
    Route::put('/cuota/{cuota}', [CuotaController::class, 'update'])
        ->middleware('permiso:Cuota,modificar')
        ->name('cuota.update');
    Route::delete('/cuota/{cuota}', [CuotaController::class, 'destroy'])
        ->middleware('permiso:Cuota,borrar')
        ->name('cuota.destroy');

    Route::post('/pedidos/{pedido}/pagos', [PagoController::class, 'store'])
        ->middleware('permiso:Pago,agregar')
        ->name('pagos.store');

    Route::post('/pedidos/{pedido}/plan', [PlanPagoController::class, 'guardarPlan'])
        ->middleware('permiso:PlanPago,agregar')
        ->name('planes.pedido.store');

    Route::post('/pedidos/{pedido}/pagar-cuotas', [PlanPagoController::class, 'pagarCuota'])
        ->middleware([
            'permiso:Cuota,modificar',
            'permiso:Pago,agregar',
        ])
        ->name('planes.pedido.pagarCuota');

    Route::post('/pedidos/{pedido}/pagar-qr', [PlanPagoController::class, 'pagarQR'])
        ->middleware('permiso:Pago,agregar')
        ->name('planes.pedido.pagarQR');



    Route::get(

        '/pedidos/{pedido}/estado-pagofacil',

        [PlanPagoController::class, 'estadoPagoFacil']

    )

        ->middleware('permiso:Pago,agregar')

        ->name('planes.pedido.estadoPagoFacil');

    Route::post('/cuotas/{cuota}/pagar-qr', [PlanPagoController::class, 'pagarCuota2'])
        ->middleware([
            'permiso:Cuota,modificar',
            'permiso:Pago,agregar',
        ])
        ->name('planes.cuota.pagarQR');

    Route::get('/reportes', [ReporteController::class, 'index'])
        ->middleware('permiso:Reportes,leer')
        ->name('reportes.index');
    Route::get('/reportes-buscar', [ReporteController::class, 'buscador'])
        ->middleware('permiso:Reportes,leer')
        ->name('reportes.buscar');
    Route::get('/estadisticas', [ReporteController::class, 'estadisticas'])
        ->middleware('permiso:Reportes,leer')
        ->name('estadisticas.index');

    Route::get('/cargar-estilo/{estilo}', [ReporteController::class, 'cargarEstilo'])
        ->name('cargarEstilo');

    Route::get('/unauthorized', function (Request $request) {
        return Inertia::render('Errors/403', [
            'mensaje' => 'No tienes permisos para ver esta página.',
        ])->toResponse($request)->setStatusCode(403);
    })->name('intruso');
});

Route::post('/pagofacil/callback', [PagoFacilWebHookController::class, 'callback'])
    ->name('pagofacil.callback');

require __DIR__ . '/auth.php';
