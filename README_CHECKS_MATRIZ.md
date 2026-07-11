# Corrección definitiva de checks en la matriz de acceso

La base de datos contiene correctamente los permisos del rol Vendedor.

Este ajuste evita depender de `v-model` sobre una estructura anidada de
`useForm`. La pantalla utiliza ahora una matriz reactiva independiente y
establece cada checkbox mediante `:checked`.

## Instalación

Copie el paquete sobre la raíz del proyecto y ejecute:

```powershell
php artisan optimize:clear
Remove-Item -Recurse -Force node_modules\.vite -ErrorAction SilentlyContinue
npm run dev
```

No requiere migraciones.

## Resultado esperado para Vendedor

- Producto: Leer.
- Pedido: Leer, Agregar y Modificar.
- Pago: Leer y Agregar.
- PlanPago: Leer y Agregar.
- Cuota: Leer y Modificar.
- Reportes: Leer.
