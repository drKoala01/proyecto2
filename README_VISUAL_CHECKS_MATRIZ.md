# Corrección visual de permisos marcados

## Qué ocurría

Los permisos ya estaban cargados correctamente. El borde celeste indicaba que
la casilla estaba activa, pero el navegador/tema no dibujaba el símbolo nativo
de verificación.

## Solución

Se reemplazó el checkbox nativo por un control visual accesible:

- Desactivado: cuadro blanco.
- Activado: cuadro verde con símbolo ✓ blanco.
- Compatible con clic, teclado y lectores de pantalla.
- Conserva exactamente la misma lógica de guardado.

## Instalación

Copie el paquete sobre la raíz del proyecto y ejecute:

```powershell
php artisan optimize:clear
Remove-Item -Recurse -Force node_modules\.vite -ErrorAction SilentlyContinue
npm run dev
```

No requiere migraciones.
