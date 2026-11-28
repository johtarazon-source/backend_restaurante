<#
.SYNOPSIS
    Verifica el flujo de autenticación con token simple entre los cuatro microservicios.

.DESCRIPTION
    Requiere que los servicios estén ejecutándose en los puertos 8101, 8102, 8103 y 8104.
    Comprueba login, validación, protección de los CRUD, logout y revocación del token.

.EXAMPLE
    .\tests\PruebasAutenticacion.ps1
#>
param(
    [string]$AuthBaseUrl = 'http://127.0.0.1:8101',
    [string]$ReservasBaseUrl = 'http://127.0.0.1:8102',
    [string]$ProductosBaseUrl = 'http://127.0.0.1:8103',
    [string]$PedidosBaseUrl = 'http://127.0.0.1:8104',
    [string]$Usuario = 'admin',
    [string]$Contrasena = 'admin123'
)

$ErrorActionPreference = 'Stop'

function Invoke-Api {
    param(
        [Parameter(Mandatory = $true)][string]$Metodo,
        [Parameter(Mandatory = $true)][string]$Url,
        [object]$Cuerpo = $null,
        [string]$Token = '',
        [Parameter(Mandatory = $true)][int]$EstadoEsperado
    )

    $encabezados = @{ Accept = 'application/json' }

    if ($Token -ne '') {
        $encabezados.Authorization = "Bearer $Token"
    }

    $parametros = @{
        Method = $Metodo
        Uri = $Url
        Headers = $encabezados
        UseBasicParsing = $true
        TimeoutSec = 15
    }

    if ($null -ne $Cuerpo) {
        $parametros.ContentType = 'application/json'
        $parametros.Body = ($Cuerpo | ConvertTo-Json -Depth 10 -Compress)
    }

    $estado = 0
    $contenido = ''

    try {
        $respuesta = Invoke-WebRequest @parametros
        $estado = [int] $respuesta.StatusCode
        $contenido = $respuesta.Content
    } catch {
        if ($null -ne $_.Exception.Response) {
            $estado = [int] $_.Exception.Response.StatusCode
        }

        if ($null -ne $_.ErrorDetails -and $_.ErrorDetails.Message -ne '') {
            $contenido = $_.ErrorDetails.Message
        }
    }

    if ($estado -ne $EstadoEsperado) {
        throw "$Metodo $Url devolvió HTTP $estado; se esperaba HTTP $EstadoEsperado. Respuesta: $contenido"
    }

    $datos = $null

    if ($contenido -ne '') {
        try {
            $datos = $contenido | ConvertFrom-Json
        } catch {
            $datos = $contenido
        }
    }

    return [pscustomobject]@{
        Estado = $estado
        Datos = $datos
        Contenido = $contenido
    }
}

$saludAuth = Invoke-Api -Metodo 'GET' -Url "$AuthBaseUrl/salud" -EstadoEsperado 200
Write-Host 'OK  ms-auth /salud es público'

$null = Invoke-Api -Metodo 'POST' -Url "$AuthBaseUrl/auth/login" -Cuerpo @{
    usuario = $Usuario
    contrasena = 'contrasena-incorrecta'
} -EstadoEsperado 401
Write-Host 'OK  credenciales incorrectas responden 401'

$login = Invoke-Api -Metodo 'POST' -Url "$AuthBaseUrl/auth/login" -Cuerpo @{
    usuario = $Usuario
    contrasena = $Contrasena
} -EstadoEsperado 200

$token = [string] $login.Datos.data.token

if ($token -eq '') {
    throw 'El login no devolvió un token.'
}

Write-Host 'OK  login válido devuelve token'

$null = Invoke-Api -Metodo 'GET' -Url "$AuthBaseUrl/auth/validar" -Token $token -EstadoEsperado 200
Write-Host 'OK  ms-auth valida el token emitido'

$servicios = @(
    @{ Nombre = 'ms-reservas'; Base = $ReservasBaseUrl; Ruta = '/mesas' },
    @{ Nombre = 'ms-productos'; Base = $ProductosBaseUrl; Ruta = '/categorias' },
    @{ Nombre = 'ms-pedidos'; Base = $PedidosBaseUrl; Ruta = '/pedidos' }
)

foreach ($servicio in $servicios) {
    $null = Invoke-Api -Metodo 'GET' -Url "$($servicio.Base)/salud" -EstadoEsperado 200
    Write-Host "OK  $($servicio.Nombre) /salud es público"

    $null = Invoke-Api -Metodo 'GET' -Url "$($servicio.Base)$($servicio.Ruta)" -EstadoEsperado 401
    Write-Host "OK  $($servicio.Nombre) rechaza el CRUD sin token"

    $null = Invoke-Api -Metodo 'GET' -Url "$($servicio.Base)$($servicio.Ruta)" -Token $token -EstadoEsperado 200
    Write-Host "OK  $($servicio.Nombre) acepta el CRUD con token"

    $sesion = Invoke-Api -Metodo 'GET' -Url "$($servicio.Base)/sesion" -Token $token -EstadoEsperado 200

    if ([string] $sesion.Datos.data.usuario.usuario -ne $Usuario) {
        throw "$($servicio.Nombre) /sesion no devolvió el usuario autenticado esperado."
    }

    Write-Host "OK  $($servicio.Nombre) /sesion identifica al usuario"
}

$null = Invoke-Api -Metodo 'GET' -Url "$AuthBaseUrl/auth/validar" -Token 'token-invalido' -EstadoEsperado 401
Write-Host 'OK  token inválido responde 401'

$null = Invoke-Api -Metodo 'POST' -Url "$AuthBaseUrl/auth/logout" -Token $token -EstadoEsperado 200
Write-Host 'OK  logout cierra la sesión'

$null = Invoke-Api -Metodo 'GET' -Url "$AuthBaseUrl/auth/validar" -Token $token -EstadoEsperado 401
Write-Host 'OK  el token queda revocado después del logout'

$null = Invoke-Api -Metodo 'GET' -Url "$($servicios[0].Base)$($servicios[0].Ruta)" -Token $token -EstadoEsperado 401
Write-Host 'OK  los otros servicios rechazan el token revocado'

Write-Host 'AUTENTICACION_OK'
