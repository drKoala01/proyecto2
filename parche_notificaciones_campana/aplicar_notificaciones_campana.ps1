$ErrorActionPreference = 'Stop'

$patchRoot = $PSScriptRoot
$projectRoot = Split-Path $patchRoot -Parent
$filesRoot = Join-Path $patchRoot 'files'

if (-not (Test-Path (Join-Path $projectRoot 'artisan'))) {
    throw 'Ejecuta este parche desde la carpeta parche_notificaciones_campana ubicada en la raiz del proyecto Laravel.'
}

$branch = (& git -C $projectRoot branch --show-current).Trim()
if ($LASTEXITCODE -ne 0) {
    throw 'No se pudo consultar la rama Git.'
}

if ($branch -ne 'fix/estabilizacion-inicial') {
    throw "Rama incorrecta: $branch. Cambia primero a fix/estabilizacion-inicial."
}

$head = (& git -C $projectRoot rev-parse --short HEAD).Trim()
if ($LASTEXITCODE -ne 0) {
    throw 'No se pudo consultar el commit actual.'
}

if ($head -ne '41f4f5d') {
    throw "El parche fue preparado para el commit 41f4f5d. Commit actual: $head."
}

$trackedChanges = @(& git -C $projectRoot status --porcelain --untracked-files=no)
if ($LASTEXITCODE -ne 0) {
    throw 'No se pudo comprobar el estado Git.'
}

if ($trackedChanges.Count -gt 0) {
    Write-Host 'Cambios rastreados encontrados:' -ForegroundColor Yellow
    $trackedChanges | ForEach-Object { Write-Host "  $_" }
    throw 'El repositorio debe estar limpio antes de aplicar el parche.'
}

$existingFiles = @(
    'app\Http\Controllers\PedidoController.php',
    'app\Http\Controllers\PlanPagoController.php',
    'app\Http\Middleware\HandleInertiaRequests.php',
    'resources\js\Layouts\AppLayout.vue',
    'resources\js\Pages\Pedido\Index.vue',
    'routes\web.php'
)

foreach ($relativePath in $existingFiles) {
    $source = Join-Path $projectRoot $relativePath
    if (-not (Test-Path $source)) {
        throw "No existe el archivo requerido: $relativePath"
    }
}

$timestamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$backupTemp = Join-Path $projectRoot ".tmp_respaldo_notificaciones_$timestamp"
$backupZip = Join-Path $projectRoot "respaldo_notificaciones_$timestamp.zip"

New-Item -ItemType Directory -Path $backupTemp -Force | Out-Null

try {
    foreach ($relativePath in $existingFiles) {
        $source = Join-Path $projectRoot $relativePath
        $destination = Join-Path $backupTemp $relativePath
        $destinationDirectory = Split-Path $destination -Parent

        New-Item -ItemType Directory -Path $destinationDirectory -Force | Out-Null
        Copy-Item $source $destination -Force
    }

    Compress-Archive -Path (Join-Path $backupTemp '*') -DestinationPath $backupZip -Force
}
finally {
    if (Test-Path $backupTemp) {
        Remove-Item $backupTemp -Recurse -Force
    }
}

Get-ChildItem $filesRoot -Recurse -File | ForEach-Object {
    $relativePath = $_.FullName.Substring($filesRoot.Length).TrimStart([char[]]'\/')
    $destination = Join-Path $projectRoot $relativePath
    $destinationDirectory = Split-Path $destination -Parent

    New-Item -ItemType Directory -Path $destinationDirectory -Force | Out-Null
    Copy-Item $_.FullName $destination -Force
}

$phpFiles = @(
    'app\Http\Controllers\NotificacionController.php',
    'app\Http\Controllers\PedidoController.php',
    'app\Http\Controllers\PlanPagoController.php',
    'app\Http\Middleware\HandleInertiaRequests.php',
    'app\Notifications\NuevoPedidoParaVendedorNotification.php',
    'app\Notifications\PlanPagoHabilitadoNotification.php',
    'app\Services\NotificacionSistemaService.php',
    'database\migrations\2026_07_16_200000_create_notifications_table.php',
    'routes\web.php',
    'tests\Feature\NotificacionesSistemaTest.php'
)

foreach ($relativePath in $phpFiles) {
    $fullPath = Join-Path $projectRoot $relativePath
    & php -l $fullPath
    if ($LASTEXITCODE -ne 0) {
        throw "Fallo la validacion PHP de: $relativePath"
    }
}

Write-Host ''
Write-Host 'Parche de notificaciones aplicado correctamente.' -ForegroundColor Green
Write-Host "Respaldo creado: $backupZip" -ForegroundColor Cyan
Write-Host ''
Write-Host 'La base de datos NO fue modificada automaticamente.' -ForegroundColor Yellow
Write-Host 'Siguientes comandos:'
Write-Host '  php artisan migrate'
Write-Host '  php artisan optimize:clear'
Write-Host '  php artisan test'
Write-Host '  npm run build'
Write-Host '  git diff --check'
Write-Host '  git status --short'
