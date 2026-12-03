<#
.SYNOPSIS
    Prepara las bases de datos y levanta los 4 microservicios de Restaurante los Araucos con el servidor embebido de PHP.

.DESCRIPTION
    ms-auth :8101 | ms-reservas :8102 | ms-productos :8103 | ms-pedidos :8104
    Primero ejecuta scripts/preparar_bd.php de cada servicio y luego abre una ventana por servicio
    (ciérrela para detenerlo). Requiere "composer install" y un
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

$tokenSecrets = @(
foreach ($servicio in $servicios.GetEnumerator()) {
    $envPath = Join-Path (Join-Path $PSScriptRoot $servicio.Key) '.env'
    if (-not (Test-Path (Join-Path (Join-Path $PSScriptRoot $servicio.Key) 'vendor/autoload.php'))) {
        continue
    }

    $linea = Get-Content $envPath | Where-Object { $_ -match '^\s*TOKEN_SECRET\s*=' } | Select-Object -First 1
    $secreto = if ($null -eq $linea) { '' } else { ($linea -replace '^\s*TOKEN_SECRET\s*=\s*', '').Trim() }
    $secreto = $secreto.Trim([char[]]@(34, 39))

    if ($secreto.Length -lt 32) {
        throw "$($servicio.Key): defina TOKEN_SECRET con al menos 32 caracteres en su .env."
    }

    $secreto
}
)

if (@($tokenSecrets | Select-Object -Unique).Count -ne 1) {
    throw 'Los cuatro microservicios deben tener el mismo TOKEN_SECRET.'
}

$env:TOKEN_SECRET = $tokenSecrets[0]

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
