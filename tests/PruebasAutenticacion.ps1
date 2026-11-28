<#
.SYNOPSIS
    Verifica el flujo de autenticacion con token simple entre los cuatro microservicios.

.DESCRIPTION
    Requiere que los servicios esten ejecutandose en los puertos 8101, 8102, 8103 y 8104.
    Comprueba login, validacion, proteccion de lectura y escritura, logout y revocacion.

.EXAMPLE
    .\tests\PruebasAutenticacion.ps1
#>
param(
    [string]$AuthBaseUrl = 'http://127.0.0.1:8101',
    [string]$ReservasBaseUrl = 'http://127.0.0.1:8102',
    [string]$ProductosBaseUrl = 'http://127.0.0.1:8103',
    [string]$PedidosBaseUrl = 'http://127.0.0.1:8104',
    [string]$Usuario = 'admin',
    [string]$CorreoUsuario = 'admin@restaurante.com',
    [string]$Contrasena = 'admin123'
)

$ErrorActionPreference = 'Stop'

function Invoke-Api {
    param(
        [Parameter(Mandatory = $true)][string]$Metodo,
        [Parameter(Mandatory = $true)][string]$Url,
        [object]$Cuerpo = $null,
        [string]$Token = '',
        [string]$CabeceraAuthorization = '',
        [Parameter(Mandatory = $true)][int]$EstadoEsperado
    )

    $encabezados = @{ Accept = 'application/json' }

    if ($CabeceraAuthorization -ne '') {
        $encabezados.Authorization = $CabeceraAuthorization
    } elseif ($Token -ne '') {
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
    $encabezadosRespuesta = @{}

    try {
        $respuesta = Invoke-WebRequest @parametros
        $estado = [int] $respuesta.StatusCode
        $contenido = $respuesta.Content
        $encabezadosRespuesta = $respuesta.Headers
    } catch {
        if ($null -ne $_.Exception.Response) {
            $estado = [int] $_.Exception.Response.StatusCode
            $encabezadosRespuesta = $_.Exception.Response.Headers
        }

        if ($null -ne $_.ErrorDetails -and $_.ErrorDetails.Message -ne '') {
            $contenido = $_.ErrorDetails.Message
        }
    }

    if ($estado -ne $EstadoEsperado) {
        throw "$Metodo $Url devolvio HTTP $estado; se esperaba HTTP $EstadoEsperado. Respuesta: $contenido"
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
        Encabezados = $encabezadosRespuesta
    }
}

function Assert-ChallengeBearer {
    param(
        [Parameter(Mandatory = $true)]$Respuesta,
        [Parameter(Mandatory = $true)][string]$Contexto
    )

    $challenge = [string] $Respuesta.Encabezados['WWW-Authenticate']

    if ($challenge -notmatch '^Bearer') {
        throw "$Contexto no devolvio el encabezado WWW-Authenticate: Bearer."
    }
}

$saludAuth = Invoke-Api -Metodo 'GET' -Url "$AuthBaseUrl/salud" -EstadoEsperado 200
Write-Host 'OK  ms-auth /salud es publico'

$null = Invoke-Api -Metodo 'POST' -Url "$AuthBaseUrl/auth/login" -Cuerpo @{
    usuario = $Usuario
    contrasena = 'contrasena-incorrecta'
} -EstadoEsperado 401
Write-Host 'OK  credenciales incorrectas responden 401'

$loginCorreo = Invoke-Api -Metodo 'POST' -Url "$AuthBaseUrl/auth/login" -Cuerpo @{
    usuario = $CorreoUsuario
    contrasena = $Contrasena
} -EstadoEsperado 200

$tokenCorreo = [string] $loginCorreo.Datos.data.token

if ($tokenCorreo -eq '') {
    throw 'El login por correo no devolvio un token.'
}

Write-Host 'OK  login por correo devuelve token'

$null = Invoke-Api -Metodo 'GET' -Url "$AuthBaseUrl/auth/validar" -Token $tokenCorreo -EstadoEsperado 200
$null = Invoke-Api -Metodo 'POST' -Url "$AuthBaseUrl/auth/logout" -Token $tokenCorreo -EstadoEsperado 200
Write-Host 'OK  la sesion iniciada por correo se valida y se revoca'

$login = Invoke-Api -Metodo 'POST' -Url "$AuthBaseUrl/auth/login" -Cuerpo @{
    usuario = $Usuario
    contrasena = $Contrasena
} -EstadoEsperado 200

$token = [string] $login.Datos.data.token

if ($token -eq '') {
    throw 'El login no devolvio un token.'
}

Write-Host 'OK  login valido devuelve token'

$null = Invoke-Api -Metodo 'GET' -Url "$AuthBaseUrl/auth/validar" -Token $token -EstadoEsperado 200
Write-Host 'OK  ms-auth valida el token emitido'

$servicios = @(
    @{
        Nombre = 'ms-reservas'
        Base = $ReservasBaseUrl
        Ruta = '/mesas'
        Mutaciones = @(
            @{ Metodo = 'POST'; Ruta = '/mesas' },
            @{ Metodo = 'PUT'; Ruta = '/mesas/1' },
            @{ Metodo = 'PATCH'; Ruta = '/mesas/1/estado' },
            @{ Metodo = 'POST'; Ruta = '/reservas' },
            @{ Metodo = 'PUT'; Ruta = '/reservas/1' },
            @{ Metodo = 'PATCH'; Ruta = '/reservas/1/estado' }
        )
    },
    @{
        Nombre = 'ms-productos'
        Base = $ProductosBaseUrl
        Ruta = '/categorias'
        Mutaciones = @(
            @{ Metodo = 'POST'; Ruta = '/categorias' },
            @{ Metodo = 'PUT'; Ruta = '/categorias/1' },
            @{ Metodo = 'DELETE'; Ruta = '/categorias/1' },
            @{ Metodo = 'POST'; Ruta = '/productos' },
            @{ Metodo = 'PUT'; Ruta = '/productos/1' },
            @{ Metodo = 'PATCH'; Ruta = '/productos/1/disponibilidad' },
            @{ Metodo = 'DELETE'; Ruta = '/productos/1' }
        )
    },
    @{
        Nombre = 'ms-pedidos'
        Base = $PedidosBaseUrl
        Ruta = '/pedidos'
        Mutaciones = @(
            @{ Metodo = 'POST'; Ruta = '/pedidos' },
            @{ Metodo = 'PATCH'; Ruta = '/pedidos/1/estado' },
            @{ Metodo = 'POST'; Ruta = '/pedidos/1/items' },
            @{ Metodo = 'PUT'; Ruta = '/pedidos/1/items/1' },
            @{ Metodo = 'DELETE'; Ruta = '/pedidos/1/items/1' }
        )
    }
)

foreach ($servicio in $servicios) {
    $null = Invoke-Api -Metodo 'GET' -Url "$($servicio.Base)/salud" -EstadoEsperado 200
    Write-Host "OK  $($servicio.Nombre) /salud es publico"

    $sinToken = Invoke-Api -Metodo 'GET' -Url "$($servicio.Base)$($servicio.Ruta)" -EstadoEsperado 401
    Assert-ChallengeBearer -Respuesta $sinToken -Contexto "$($servicio.Nombre) sin token"
    Write-Host "OK  $($servicio.Nombre) rechaza lectura sin token"

    $esquemaIncorrecto = Invoke-Api -Metodo 'GET' -Url "$($servicio.Base)$($servicio.Ruta)" `
        -CabeceraAuthorization "Basic $token" -EstadoEsperado 401
    Assert-ChallengeBearer -Respuesta $esquemaIncorrecto -Contexto "$($servicio.Nombre) con esquema incorrecto"
    Write-Host "OK  $($servicio.Nombre) rechaza un esquema Authorization incorrecto"

    $tokenInvalido = Invoke-Api -Metodo 'GET' -Url "$($servicio.Base)$($servicio.Ruta)" `
        -Token 'token-invalido' -EstadoEsperado 401
    Assert-ChallengeBearer -Respuesta $tokenInvalido -Contexto "$($servicio.Nombre) con token invalido"
    Write-Host "OK  $($servicio.Nombre) rechaza un token invalido"

    $null = Invoke-Api -Metodo 'GET' -Url "$($servicio.Base)$($servicio.Ruta)" -Token $token -EstadoEsperado 200
    Write-Host "OK  $($servicio.Nombre) acepta lectura con token"

    foreach ($mutacion in $servicio.Mutaciones) {
        $respuesta = Invoke-Api -Metodo $mutacion.Metodo -Url "$($servicio.Base)$($mutacion.Ruta)" `
            -Cuerpo @{} -EstadoEsperado 401
        Assert-ChallengeBearer -Respuesta $respuesta -Contexto "$($servicio.Nombre) $($mutacion.Metodo) $($mutacion.Ruta)"
    }

    Write-Host "OK  $($servicio.Nombre) rechaza todas las mutaciones sin token"

    $sesion = Invoke-Api -Metodo 'GET' -Url "$($servicio.Base)/sesion" -Token $token -EstadoEsperado 200

    if ([string] $sesion.Datos.data.usuario.usuario -ne $Usuario) {
        throw "$($servicio.Nombre) /sesion no devolvio el usuario autenticado esperado."
    }

    Write-Host "OK  $($servicio.Nombre) /sesion identifica al usuario"
}

$null = Invoke-Api -Metodo 'GET' -Url "$AuthBaseUrl/auth/validar" -Token 'token-invalido' -EstadoEsperado 401
Write-Host 'OK  ms-auth rechaza un token invalido'

$null = Invoke-Api -Metodo 'POST' -Url "$AuthBaseUrl/auth/logout" -Token $token -EstadoEsperado 200
Write-Host 'OK  logout cierra la sesion'

$null = Invoke-Api -Metodo 'GET' -Url "$AuthBaseUrl/auth/validar" -Token $token -EstadoEsperado 401
Write-Host 'OK  el token queda revocado despues del logout'

$null = Invoke-Api -Metodo 'GET' -Url "$($servicios[0].Base)$($servicios[0].Ruta)" -Token $token -EstadoEsperado 401
Write-Host 'OK  los otros servicios rechazan el token revocado'

Write-Host 'AUTENTICACION_OK'
