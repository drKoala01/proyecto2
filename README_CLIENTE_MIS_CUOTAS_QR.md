# Fase 3 — Mis cuotas y pago QR para el Cliente

## Funcionalidad incorporada

El Cliente dispone de un espacio personal:

```text
Mi cuenta → Mis cuotas
```

También aparece en:

```text
Operaciones → Mis cuotas
```

El módulo:

- muestra únicamente planes pertenecientes al cliente autenticado;
- muestra cuotas pendientes, vencidas y pagadas;
- presenta saldo pendiente y resumen de cuotas;
- permite pagar únicamente mediante QR PagoFácil;
- conserva el modo académico configurado;
- reemplaza códigos QR anteriores no confirmados;
- impide acceder o pagar cuotas de otros clientes;
- vuelve a validar propiedad, estado de cuota, plan y pedido en backend.

## Archivos nuevos

- `app/Http/Controllers/ClienteCuotaController.php`
- `resources/js/Pages/Cliente/MisCuotas.vue`
- `resources/js/Pages/Cliente/ShowQrCuota.vue`

## Archivos reemplazados

- `app/Models/Privilegio.php`
- `app/Models/Contador.php`
- `database/seeders/PrivilegioSeeder.php`
- `database/seeders/ContadorSeeder.php`
- `resources/js/Layouts/AppLayout.vue`
- `routes/web.php`

## Instalación

```powershell
git add .
git commit -m "Respaldo antes de Mis cuotas para clientes"
```

Descomprima el ZIP en la raíz del proyecto y acepte reemplazar archivos.

```powershell
php artisan optimize:clear
php artisan db:seed --class=PrivilegioSeeder
php artisan db:seed --class=ContadorSeeder
npm run build
```

No necesita migraciones nuevas.

## Validación de permisos

```powershell
php artisan tinker
```

```php
App\Models\Privilegio::query()
    ->with('rol:id,nombre')
    ->where('funcionalidad', 'MisCuotas')
    ->get([
        'id_rol',
        'funcionalidad',
        'leer',
        'agregar',
        'modificar',
        'borrar',
        'state',
    ]);
```

Resultado esperado:

- Cliente: leer = true, agregar = true.
- Los demás roles: sin acceso.
- MisCuotas no permite modificar ni borrar cuotas.

## Prueba funcional

1. Cree o utilice un pedido perteneciente a un Cliente.
2. Cree un plan de pago para ese pedido.
3. Inicie sesión con la cuenta de ese Cliente.
4. Abra **Mis cuotas**.
5. Confirme que solo aparecen cuotas de sus pedidos.
6. Pulse **Pagar con QR**.
7. Confirme el monto comercial y el monto QR académico.
8. Realice la prueba PagoFácil.
9. Vuelva a **Mis cuotas** y compruebe el estado actualizado.

## Prueba de aislamiento

Con dos clientes diferentes, intente pagar manualmente una cuota ajena:

```text
POST /mis-cuotas/{ID_CUOTA_AJENA}/pagar-qr
```

El sistema debe responder 404 o 403 y no crear una transacción.

## Reversión

```powershell
git restore .
php artisan optimize:clear
npm run build
```
