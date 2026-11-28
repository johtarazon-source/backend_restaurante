<#
.SYNOPSIS
    Prepara las bases de datos y levanta los 4 microservicios de El Cuervo con el servidor embebido de PHP.

.DESCRIPTION
    ms-auth :8101 | ms-reservas :8102 | ms-productos :8103 | ms-pedidos :8104
    Primero ejecuta scripts/preparar_bd.php de cada servicio, crea las cuentas MySQL de solo lectura
    y luego abre una ventana por servicio (ciérrela para detenerlo). Requiere "composer install" y un
    .env (copiado de .env.example) en cada carpeta ms-*. Si un puerto ya está en uso, no lanza ese servicio.

.EXAMPLE
    .\iniciar_servicios.ps1
#>
param(
    [string]$Php = 'php',
    [string]$Direccion = '127.0.0.1'
)

$ErrorActionPreference = 'Stop'

$servicios = [ordered]@{
    'ms-auth'      = 8101
    'ms-reservas'  = 8102
    'ms-productos' = 8103
    'ms-pedidos'   = 8104
}

foreach ($servicio in $servicios.GetEnumerator()) {
    $carpeta = Join-Path $PSScriptRoot $servicio.Key
    $puerto = $servicio.Value

    if (-not (Test-Path (Join-Path $carpeta 'vendor/autoload.php'))) {
        Write-Warning "$($servicio.Key): falta vendor/. Ejecute 'composer install' en $carpeta"
        continue
    }

    if (-not (Test-Path (Join-Path $carpeta '.env'))) {
        Copy-Item (Join-Path $carpeta '.env.example') (Join-Path $carpeta '.env')
        Write-Host "$($servicio.Key): se creó .env a partir de .env.example"
    }

    Push-Location $carpeta
    & $Php 'scripts/preparar_bd.php'

    if ($LASTEXITCODE -ne 0) {
        Pop-Location
        throw "$($servicio.Key): no se pudo preparar la base de datos."
    }

    Pop-Location
}

& $Php (Join-Path $PSScriptRoot 'scripts/preparar_lectores.php')

if ($LASTEXITCODE -ne 0) {
    throw 'No se pudieron preparar las cuentas MySQL de solo lectura.'
}

foreach ($servicio in $servicios.GetEnumerator()) {
    $carpeta = Join-Path $PSScriptRoot $servicio.Key
    $puerto = $servicio.Value

    if (-not (Test-Path (Join-Path $carpeta 'vendor/autoload.php'))) {
        continue
    }

    if (Get-NetTCPConnection -State Listen -LocalPort $puerto -ErrorAction SilentlyContinue) {
        Write-Warning "$($servicio.Key): el puerto $puerto ya está en uso; no se lanza."
        continue
    }

    Start-Process -FilePath $Php -WorkingDirectory $carpeta `
        -ArgumentList '-S', "$Direccion`:$puerto", '-t', 'public'
    Write-Host "$($servicio.Key) -> http://$Direccion`:$puerto"
}
