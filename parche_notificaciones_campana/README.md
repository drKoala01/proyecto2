# Campana de notificaciones

Base esperada: commit `41f4f5d` en la rama `fix/estabilizacion-inicial`.

## Flujo implementado

1. Un Cliente crea su pedido: se notifica a todos los vendedores activos que pueden leer Pedidos y agregar PlanPago.
2. Un Promotor crea un pedido para un cliente: se notifica a los mismos vendedores e incluye el nombre del promotor y del cliente.
3. Un usuario interno distinto de Cliente o Promotor crea un pedido: no genera esta alerta.
4. Cuando se crea el plan de pago, se notifica solamente al cliente propietario del pedido.
5. La campana muestra cantidad no leida, diez notificaciones recientes, lectura individual y lectura total.
6. El navegador consulta novedades cada 20 segundos.
7. Los eventos usan UUID deterministico e `insertOrIgnore` para impedir duplicados.

## Aplicacion

```powershell
.\parche_notificaciones_campana\aplicar_notificaciones_campana.ps1
php artisan migrate
php artisan optimize:clear
php artisan test
npm run build
git diff --check
git status --short
```

No usar `migrate:fresh`.

## Reversion

Primero, mientras la migracion siga siendo la ultima aplicada:

```powershell
php artisan migrate:rollback --path=database/migrations/2026_07_16_200000_create_notifications_table.php
```

Despues restaure los archivos:

```powershell
.\parche_notificaciones_campana\revertir_notificaciones_campana.ps1 `
  -BackupZip .\respaldo_notificaciones_FECHA-HORA.zip
```
