# Corrección de pruebas tras adaptar Composer a PHP 8.4.22

## Qué corrige

1. `UserFactory` deja de asumir que siempre existe `roles.id = 1`.
2. Los tests de autenticación quedan alineados con el diseño actual del sistema:
   - registro público deshabilitado;
   - recuperación pública de contraseña deshabilitada;
   - verificación de correo deshabilitada;
   - confirmación independiente de contraseña deshabilitada;
   - cambio de contraseña disponible desde Perfil.
3. `ProfileTest` usa los campos reales (`nombre`, `apellido`, etc.) y valida la baja lógica (`state = i`).

## Archivos

- `database/factories/UserFactory.php`
- `tests/Feature/Auth/RegistrationTest.php`
- `tests/Feature/Auth/PasswordResetTest.php`
- `tests/Feature/Auth/EmailVerificationTest.php`
- `tests/Feature/Auth/PasswordConfirmationTest.php`
- `tests/Feature/Auth/PasswordUpdateTest.php`
- `tests/Feature/ProfileTest.php`

## Instalación

1. Crear respaldo:

```powershell
git add .
git commit -m "Respaldo antes de corregir pruebas de autenticacion"
```

2. Copiar las carpetas `database` y `tests` del parche sobre la raíz del proyecto.

3. Limpiar y probar:

```powershell
php artisan optimize:clear
php artisan test tests/Feature/Auth/AuthenticationTest.php
php artisan test tests/Feature/Auth/EmailVerificationTest.php tests/Feature/Auth/PasswordConfirmationTest.php tests/Feature/Auth/PasswordResetTest.php tests/Feature/Auth/PasswordUpdateTest.php
php artisan test tests/Feature/ProfileTest.php
php artisan test
```

## Reversión

```powershell
git restore database/factories/UserFactory.php tests/Feature/Auth tests/Feature/ProfileTest.php
```

## Nota

Este parche no activa registro público, recuperación de contraseña ni verificación de correo. Solo corrige la infraestructura de pruebas para reflejar el comportamiento actual del sistema.
