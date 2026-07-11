# Cierre del requisito 1 — Diseño y navegación

## Evidencias ya presentes

- Encabezado principal.
- Menú lateral agrupado y dinámico por permisos.
- Indicador visual de sección activa.
- Buscador global.
- Perfil y cierre de sesión.
- Selector de temas.
- Modo automático día/noche.
- Ajuste de tamaño de letra.
- Alto contraste.
- Pantalla completa.
- Mensajes de éxito y error.
- Pie de página con contador.
- Página pública y pantalla de acceso.
- Diseño de reportes con filtros, tarjetas, tablas y gráficos.

## Correcciones incluidas

1. Se importa realmente `resources/css/app.css` desde Vite.
2. `app.blade.php` usa una sola entrada Vite: `resources/js/app.js`.
3. La página pública se adapta a Bootstrap 4.6, que es la versión utilizada
   por AdminLTE 3.
4. Se corrige el menú móvil de la página pública.
5. Se añade enlace para saltar al contenido principal.
6. Se agregan etiquetas ARIA y focos visibles.
7. Se mejora la navegación mediante teclado.
8. Se simplifica el inicio de sesión y se elimina el formulario de registro
   que no estaba disponible para el usuario.
9. Se elimina el retraso artificial del inicio de sesión.
10. Se bloquea correctamente el doble envío del formulario.
11. Se mejora la adaptación para pantallas pequeñas.
12. Se respeta la preferencia del sistema de reducir animaciones.

## Nota arquitectónica

`Navbar.vue` y `Sidebar.vue` no forman parte del diseño actualmente renderizado.
El encabezado y el menú activos están implementados directamente dentro de
`AppLayout.vue`. No deben modificarse para probar este parche.

## Instalación

Copie el contenido sobre la raíz del proyecto y ejecute:

```powershell
php artisan optimize:clear
npm run dev
```

Para comprobar la compilación final:

```powershell
npm run build
```

## Pruebas

### Navegación interna

- Abrir y cerrar los cuatro grupos del menú.
- Confirmar que solo aparecen módulos autorizados.
- Probar búsqueda global.
- Abrir Perfil, Temas y Accesibilidad.
- Probar letra pequeña, normal y grande.
- Activar y desactivar alto contraste.
- Probar pantalla completa.
- Revisar contador del pie.

### Página pública

- Abrir `/`.
- Reducir el navegador a un ancho menor de 992 px.
- Abrir el menú hamburguesa.
- Navegar a Inicio, Productos, Gestión y Contacto.
- Entrar al sistema.

### Inicio de sesión

- Enviar vacío.
- Probar correo inválido.
- Probar contraseña incorrecta.
- Presionar varias veces el botón.
- Activar “Mantener sesión iniciada”.
- Navegar al formulario únicamente con teclado.
