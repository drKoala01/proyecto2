# Requisito 10 — PagoFácil en modo académico por Bs 0,01

## Comportamiento solicitado

La integración ejecuta una transacción real en PagoFácil por:

```text
Bs 0,01
```

Al mismo tiempo, el sistema conserva y muestra el monto comercial real del
pedido o de la cuota para demostrar el flujo completo del negocio.

Ejemplo:

```text
Monto comercial de la cuota: Bs 250,00
Monto realmente cobrado por PagoFácil: Bs 0,01
Monto aplicado en el sistema académico: Bs 250,00
```

Ambos importes quedan registrados por separado:

- `monto_objetivo`: monto comercial.
- `monto_solicitado`: Bs 0,01 enviado a PagoFácil.
- `monto_reportado`: importe confirmado por el callback.
- `modo`: `academico`.

## Configuración del `.env`

```dotenv
PAGOFACIL_MODE=academico
PAGOFACIL_TEST_AMOUNT=0.01

PAGOFACIL_CALLBACK_URL="https://SU-DOMINIO-PUBLICO/pagofacil/callback"
PAGOFACIL_CALLBACK_TOKEN="TOKEN_LARGO_GENERADO"

PAGOFACIL_REQUIRE_CALLBACK_AMOUNT=true
PAGOFACIL_REQUIRE_TRANSACTION_ID=true
PAGOFACIL_PAID_STATUS=2
PAGOFACIL_TIMEOUT=20
PAGOFACIL_TOKEN_CACHE_SECONDS=600
```

Mantenga sus credenciales actuales:

```dotenv
PAGOFACIL_SERVICE_TOKEN="..."
PAGOFACIL_SECRET_TOKEN="..."
PAGOFACIL_BASE_URL="https://masterqr.pagofacil.com.bo/api/services/v2"
```

## Instalación

Copie el contenido del paquete sobre la raíz del proyecto y ejecute:

```powershell
php artisan optimize:clear
php artisan migrate
npm run dev
```

No ejecute `migrate:fresh`.

## Pedido sin plan

- Efectivo, transferencia y tarjeta continúan disponibles.
- QR genera un cobro real de Bs 0,01.
- El sistema muestra el saldo comercial real.
- El callback aplica académicamente el saldo comercial al pedido.

## Pedido con plan

- Las cuotas solo admiten QR.
- QR genera un cobro real de Bs 0,01.
- El sistema muestra el monto comercial de la cuota.
- El callback aplica académicamente ese monto a la cuota y recalcula el plan.

## Evidencia para la exposición

La pantalla QR muestra claramente:

```text
Modo académico
Monto comercial
Monto del QR: Bs 0,01
Referencia de transacción
```

La tabla `pagofacil_transacciones` conserva la evidencia técnica de ambos
importes.

## Verificación en Tinker

```powershell
php artisan tinker
```

```php
DB::table('pagofacil_transacciones')->latest('id')->first();
```

Debe observar:

```text
monto_objetivo: monto comercial
monto_solicitado: 0.01
monto_reportado: 0.01 después del callback
modo: academico
estado: pagado_academico
```

También puede consultar el pago aplicado:

```php
DB::table('pagos')->whereNotNull('id_pagofacil_transaccion')->latest('id')->first();
```

El campo `monto` contiene el monto comercial aplicado, mientras la transacción
PagoFácil conserva el importe real cobrado de Bs 0,01.
