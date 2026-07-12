# Corrección: aislamiento de pedidos para el rol Cliente

## Problema corregido

Antes, un usuario con rol Cliente:

- recibía todos los pedidos activos;
- recibía la lista completa de clientes;
- podía seleccionar otro cliente al crear un pedido;
- podía alterar `id_cliente`, `estado_pedido` y `precio_venta` desde el navegador;
- podía ver pagos asociados a pedidos de otros clientes desde el módulo Pagos.

## Comportamiento nuevo

### Cliente

- ve únicamente pedidos cuyo `id_cliente` coincide con su usuario autenticado;
- al crear un pedido, el servidor fuerza `id_cliente = auth()->id()`;
- el formulario muestra su identidad y no presenta selector de clientes;
- el servidor fuerza el estado inicial `pendiente`;
- el servidor obtiene el precio de venta desde `productos.precio_venta`;
- no puede modificar ni eliminar pedidos;
- en el módulo Pagos solo recibe pagos y pedidos propios.

### Usuarios internos

Administrador, Vendedor y demás roles autorizados conservan la vista global
y el selector de clientes.

## Archivos

- `app/Http/Controllers/PedidoController.php`
- `app/Http/Controllers/PagoController.php`
- `resources/js/Pages/Pedido/Index.vue`

## Instalación

Copie el contenido del ZIP sobre la raíz del proyecto y reemplace los archivos.

Después ejecute:

```powershell
php artisan optimize:clear
npm run build
```

Si está usando ngrok, reinicie `php artisan serve` y recargue con `Ctrl + F5`.

## Verificación manual

1. Inicie sesión como Cliente.
2. Abra `/pedido`.
3. Confirme que solo se muestran sus pedidos.
4. Pulse `Agregar`.
5. Confirme que no aparece un selector de clientes.
6. Cree un pedido.
7. Revise en Tinker:

```php
App\Models\Pedido::latest('id')->first(['id', 'id_cliente', 'estado_pedido']);
```

`id_cliente` debe ser el ID del cliente autenticado y `estado_pedido` debe ser
`pendiente`.

8. Inicie sesión como Administrador o Vendedor y confirme que conserva la
vista global y el selector de clientes.
