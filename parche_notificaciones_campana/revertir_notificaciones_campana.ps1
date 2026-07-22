param(
    [Parameter(Mandatory = $true)]
    [string] $BackupZip
)

$ErrorActionPreference = 'Stop'

$patchRoot = $PSScriptRoot
$projectRoot = Split-Path $patchRoot -Parent
$resolvedBackup = (Resolve-Path $BackupZip).Path

if (-not (Test-Path (Join-Path $projectRoot 'artisan'))) {
    throw 'No se encontro la raiz del proyecto Laravel.'
}

$newFiles = @(
    'app\Http\Controllers\NotificacionController.php',
    'app\Notifications\NuevoPedidoParaVendedorNotification.php',
    'app\Notifications\PlanPagoHabilitadoNotification.php',
    'app\Services\NotificacionSistemaService.php',
    'database\migrations\2026_07_16_200000_create_notifications_table.php',
    'tests\Feature\NotificacionesSistemaTest.php'
)

foreach ($relativePath in $newFiles) {
    $fullPath = Join-Path $projectRoot $relativePath
    if (Test-Path $fullPath) {
        Remove-Item $fullPath -Force
    }
}

Expand-Archive -Path $resolvedBackup -DestinationPath $projectRoot -Force

Write-Host 'Archivos restaurados desde el respaldo.' -ForegroundColor Green
Write-Host 'La base de datos no fue modificada por este script.' -ForegroundColor Yellow
Write-Host 'Antes de restaurar archivos, la migracion puede revertirse con:'
Write-Host '  php artisan migrate:rollback --path=database/migrations/2026_07_16_200000_create_notifications_table.php'
