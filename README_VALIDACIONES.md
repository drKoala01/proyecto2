# Validaciones de Productos y Compras

## Archivos incluidos

- `app/Http/Controllers/ProductoController.php`
- `app/Http/Controllers/CompraController.php`
- `resources/js/Components/CrudIndex.vue`
- `resources/js/Pages/Producto/Index.vue`
- `resources/js/Pages/Compra/Index.vue`

## Instalación

Copie el contenido del paquete sobre la raíz del proyecto y acepte reemplazar
los archivos existentes.

Después ejecute:

```powershell
php artisan optimize:clear
npm run dev
```

No requiere migraciones.

## Pruebas recomendadas

### Productos

1. Intentar guardar sin nombre.
2. Ingresar precio negativo.
3. Ingresar más de dos decimales.
4. Registrar un código QR repetido.
5. Ingresar letras en stock mínimo.
6. Presionar Guardar varias veces rápidamente.

### Compras

1. Intentar guardar sin detalle.
2. Usar una fecha futura.
3. Ingresar cantidad cero o negativa.
4. Ingresar cantidad decimal.
5. Ingresar precio negativo o con más de dos decimales.
6. Intentar repetir un producto.
7. Seleccionar un usuario que no sea Proveedor mediante una solicitud manipulada.
8. Presionar Guardar varias veces rápidamente.

Todos los errores deben mostrarse en español y el formulario debe conservar los
datos ingresados.
