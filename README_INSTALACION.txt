PARCHE: CONTROL DE ACCESO Y MATRIZ DE PERMISOS

1. Copiar las carpetas del parche sobre la raíz del proyecto.
2. Ejecutar:

   php artisan migrate
   php artisan optimize:clear
   npm run dev

3. Iniciar sesión como Administrador.
4. Entrar en Administración > Roles y permisos.
5. Abrir el botón de llave de cada rol y configurar la matriz.
6. Probar con un usuario Vendedor, Almacenero o Repartidor.

NO ejecutar migrate:fresh porque elimina los datos existentes.

Pruebas esperadas:
- Un usuario sin Producto.leer recibe HTTP 403 al escribir /producto.
- Un usuario con Producto.leer ve el menú y la pantalla.
- Sin Producto.agregar no puede ejecutar POST /producto.
- Los intentos denegados se registran como acceso_denegado.
- El menú se construye desde auth.privilegios.
