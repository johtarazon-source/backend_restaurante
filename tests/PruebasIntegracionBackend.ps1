<#
.SYNOPSIS
    Ejecuta pruebas integrales del CRUD de los cuatro microservicios.

.DESCRIPTION
    Crea bases de datos temporales, levanta los servicios en puertos alternativos, verifica
    mesas, reservas, categorias, productos y pedidos, y elimina todo al finalizar.

.EXAMPLE
    .\tests\PruebasIntegracionBackend.ps1
#>
param(
    [string]$Php = 'php'
)

$ErrorActionPreference = 'Stop'
$raiz = Split-Path -Parent $PSScriptRoot
$servicios = @(
    @{ Nombre = 'ms-auth'; Puerto = 18101 },
    @{ Nombre = 'ms-reservas'; Puerto = 18102 },
    @{ Nombre = 'ms-productos'; Puerto = 18103 },
    @{ Nombre = 'ms-pedidos'; Puerto = 18104 }
)

function Leer-Env {
    param(
        [Parameter(Mandatory = $true)][string]$Ruta,
        [Parameter(Mandatory = $true)][string]$Clave,
        [string]$Defecto = ''
    )

    if (-not (Test-Path $Ruta)) {
        return $Defecto
    }

    foreach ($linea in Get-Content $Ruta) {
        $linea = $linea.Trim()

        if ($linea -eq '' -or $linea.StartsWith('#') -or -not $linea.Contains('=')) {
            continue
        }

        $partes = $linea.Split('=', 2)

        if ($partes[0].Trim() -eq $Clave) {
            return $partes[1].Trim()
        }
    }

    return $Defecto
}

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
    }
}

function Assert-Equal {
    param(
        [Parameter(Mandatory = $true)]$Esperado,
        [Parameter(Mandatory = $true)]$Obtenido,
        [Parameter(Mandatory = $true)][string]$Contexto
    )

    if ([string] $Esperado -ne [string] $Obtenido) {
        throw "${Contexto}: se esperaba '$Esperado' y se obtuvo '$Obtenido'."
    }
}

function Assert-Verdadero {
    param(
        [Parameter(Mandatory = $true)][bool]$Condicion,
        [Parameter(Mandatory = $true)][string]$Contexto
    )

    if (-not $Condicion) {
        throw "${Contexto}: la condicion no se cumplio."
    }
}

function Esperar-Salud {
    param([Parameter(Mandatory = $true)][string]$Url)

    for ($intento = 0; $intento -lt 40; $intento++) {
        try {
            $respuesta = Invoke-WebRequest -Uri "$Url/salud" -UseBasicParsing -TimeoutSec 2

            if ([int] $respuesta.StatusCode -eq 200) {
                return
            }
        } catch {
            Start-Sleep -Milliseconds 250
        }
    }

    throw "El servicio $Url no respondio correctamente."
}

$sufijo = (Get-Date -Format 'MMddHHmmss') + (Get-Random -Minimum 100 -Maximum 999)
$baseAuth = "elcuervo_auth_t_$sufijo"
$baseReservas = "elcuervo_res_t_$sufijo"
$baseProductos = "elcuervo_prod_t_$sufijo"
$basePedidos = "elcuervo_ped_t_$sufijo"
$lectorAuth = "elcuervo_auth_t_$sufijo"
$lectorReservas = "elcuervo_res_t_$sufijo"
$lectorProductos = "elcuervo_prod_t_$sufijo"
$raizEnv = Join-Path $raiz 'ms-auth/.env'
$servidorDb = Leer-Env -Ruta $raizEnv -Clave 'DB_HOST' -Defecto '127.0.0.1'
$puertoDb = Leer-Env -Ruta $raizEnv -Clave 'DB_PORT' -Defecto '3306'
$usuarioDb = Leer-Env -Ruta $raizEnv -Clave 'DB_USERNAME' -Defecto 'root'
$contrasenaDb = Leer-Env -Ruta $raizEnv -Clave 'DB_PASSWORD' -Defecto ''
$variables = @(
    'APP_ENV', 'DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD', 'DB_DATABASE',
    'DB_AUTH_DATABASE', 'DB_AUTH_USERNAME', 'DB_AUTH_PASSWORD',
    'DB_RESERVAS_DATABASE', 'DB_RESERVAS_USERNAME', 'DB_RESERVAS_PASSWORD',
    'DB_PRODUCTOS_DATABASE', 'DB_PRODUCTOS_USERNAME', 'DB_PRODUCTOS_PASSWORD',
    'MS_AUTH_DB_DATABASE', 'MS_AUTH_DB_USERNAME', 'MS_AUTH_DB_PASSWORD',
    'MS_RESERVAS_DB_DATABASE', 'MS_RESERVAS_DB_AUTH_DATABASE',
    'MS_RESERVAS_DB_AUTH_USERNAME', 'MS_RESERVAS_DB_AUTH_PASSWORD',
    'MS_PRODUCTOS_DB_DATABASE', 'MS_PRODUCTOS_DB_AUTH_DATABASE',
    'MS_PRODUCTOS_DB_AUTH_USERNAME', 'MS_PRODUCTOS_DB_AUTH_PASSWORD',
    'MS_PEDIDOS_DB_DATABASE', 'MS_PEDIDOS_DB_AUTH_DATABASE',
    'MS_PEDIDOS_DB_AUTH_USERNAME', 'MS_PEDIDOS_DB_AUTH_PASSWORD',
    'MS_PEDIDOS_DB_RESERVAS_DATABASE', 'MS_PEDIDOS_DB_RESERVAS_USERNAME',
    'MS_PEDIDOS_DB_RESERVAS_PASSWORD', 'MS_PEDIDOS_DB_PRODUCTOS_DATABASE',
    'MS_PEDIDOS_DB_PRODUCTOS_USERNAME', 'MS_PEDIDOS_DB_PRODUCTOS_PASSWORD'
)
$valoresOriginales = @{}

foreach ($variable in $variables) {
    $valoresOriginales[$variable] = [Environment]::GetEnvironmentVariable($variable, 'Process')
}

$procesos = @()
$directorioLogs = Join-Path ([IO.Path]::GetTempPath()) ('elcuervo-prueba-' + [Guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $directorioLogs | Out-Null

function Iniciar-Servicio {
    param(
        [Parameter(Mandatory = $true)][string]$Nombre,
        [Parameter(Mandatory = $true)][int]$Puerto,
        [Parameter(Mandatory = $true)][string]$Base
    )

    $env:APP_ENV = 'testing'
    $env:DB_HOST = $servidorDb
    $env:DB_PORT = $puertoDb
    $env:DB_USERNAME = $usuarioDb
    $env:DB_PASSWORD = $contrasenaDb
    $env:DB_DATABASE = $Base
    $env:DB_AUTH_DATABASE = $baseAuth
    $env:DB_AUTH_USERNAME = $lectorAuth
    $env:DB_AUTH_PASSWORD = 'elcuervo_lector'
    $env:DB_RESERVAS_DATABASE = $baseReservas
    $env:DB_RESERVAS_USERNAME = $lectorReservas
    $env:DB_RESERVAS_PASSWORD = 'elcuervo_lector'
    $env:DB_PRODUCTOS_DATABASE = $baseProductos
    $env:DB_PRODUCTOS_USERNAME = $lectorProductos
    $env:DB_PRODUCTOS_PASSWORD = 'elcuervo_lector'

    $carpeta = Join-Path $raiz $Nombre
    $salida = Join-Path $directorioLogs "$Nombre-salida.log"
    $error = Join-Path $directorioLogs "$Nombre-error.log"
    $proceso = Start-Process -FilePath $Php -WorkingDirectory $carpeta `
        -ArgumentList '-S', "127.0.0.1:$Puerto", '-t', 'public' `
        -RedirectStandardOutput $salida -RedirectStandardError $error -PassThru

    return $proceso
}

try {
    foreach ($puerto in @(18101, 18102, 18103, 18104)) {
        if (Get-NetTCPConnection -State Listen -LocalPort $puerto -ErrorAction SilentlyContinue) {
            throw "El puerto $puerto ya esta en uso."
        }
    }

    $env:DB_HOST = $servidorDb
    $env:DB_PORT = $puertoDb
    $env:DB_USERNAME = $usuarioDb
    $env:DB_PASSWORD = $contrasenaDb

    $preparaciones = @(
        @{ Servicio = 'ms-auth'; Base = $baseAuth },
        @{ Servicio = 'ms-reservas'; Base = $baseReservas },
        @{ Servicio = 'ms-productos'; Base = $baseProductos },
        @{ Servicio = 'ms-pedidos'; Base = $basePedidos }
    )

    foreach ($preparacion in $preparaciones) {
        $env:DB_DATABASE = $preparacion.Base
        Push-Location (Join-Path $raiz $preparacion.Servicio)
        & $Php 'scripts/preparar_bd.php'

        if ($LASTEXITCODE -ne 0) {
            Pop-Location
            throw "No se pudo preparar $($preparacion.Servicio)."
        }

        Pop-Location
    }

    $env:MS_AUTH_DB_DATABASE = $baseAuth
    $env:MS_AUTH_DB_USERNAME = $usuarioDb
    $env:MS_AUTH_DB_PASSWORD = $contrasenaDb
    $env:MS_RESERVAS_DB_DATABASE = $baseReservas
    $env:MS_RESERVAS_DB_AUTH_DATABASE = $baseAuth
    $env:MS_RESERVAS_DB_AUTH_USERNAME = $lectorAuth
    $env:MS_RESERVAS_DB_AUTH_PASSWORD = 'elcuervo_lector'
    $env:MS_PRODUCTOS_DB_DATABASE = $baseProductos
    $env:MS_PRODUCTOS_DB_AUTH_DATABASE = $baseAuth
    $env:MS_PRODUCTOS_DB_AUTH_USERNAME = $lectorAuth
    $env:MS_PRODUCTOS_DB_AUTH_PASSWORD = 'elcuervo_lector'
    $env:MS_PEDIDOS_DB_DATABASE = $basePedidos
    $env:MS_PEDIDOS_DB_AUTH_DATABASE = $baseAuth
    $env:MS_PEDIDOS_DB_AUTH_USERNAME = $lectorAuth
    $env:MS_PEDIDOS_DB_AUTH_PASSWORD = 'elcuervo_lector'
    $env:MS_PEDIDOS_DB_RESERVAS_DATABASE = $baseReservas
    $env:MS_PEDIDOS_DB_RESERVAS_USERNAME = $lectorReservas
    $env:MS_PEDIDOS_DB_RESERVAS_PASSWORD = 'elcuervo_lector'
    $env:MS_PEDIDOS_DB_PRODUCTOS_DATABASE = $baseProductos
    $env:MS_PEDIDOS_DB_PRODUCTOS_USERNAME = $lectorProductos
    $env:MS_PEDIDOS_DB_PRODUCTOS_PASSWORD = 'elcuervo_lector'

    & $Php (Join-Path $raiz 'scripts/preparar_lectores.php')

    if ($LASTEXITCODE -ne 0) {
        throw 'No se pudieron preparar los lectores de las bases temporales.'
    }

    $procesos += Iniciar-Servicio -Nombre 'ms-auth' -Puerto 18101 -Base $baseAuth
    $procesos += Iniciar-Servicio -Nombre 'ms-reservas' -Puerto 18102 -Base $baseReservas
    $procesos += Iniciar-Servicio -Nombre 'ms-productos' -Puerto 18103 -Base $baseProductos
    $procesos += Iniciar-Servicio -Nombre 'ms-pedidos' -Puerto 18104 -Base $basePedidos

    Esperar-Salud -Url 'http://127.0.0.1:18101'
    Esperar-Salud -Url 'http://127.0.0.1:18102'
    Esperar-Salud -Url 'http://127.0.0.1:18103'
    Esperar-Salud -Url 'http://127.0.0.1:18104'

    $auth = 'http://127.0.0.1:18101'
    $reservas = 'http://127.0.0.1:18102'
    $productos = 'http://127.0.0.1:18103'
    $pedidos = 'http://127.0.0.1:18104'

    $login = Invoke-Api -Metodo 'POST' -Url "$auth/auth/login" -Cuerpo @{
        usuario = 'admin'
        contrasena = 'admin123'
    } -EstadoEsperado 200
    $token = [string] $login.Datos.data.token
    Assert-Verdadero -Condicion ($token -ne '') -Contexto 'El login debe devolver un token'

    # Mesas: crear, consultar, editar, cambiar estado, duplicados y validaciones.
    $numeroMesa = 'T' + $sufijo.Substring($sufijo.Length - 8)
    $mesa = Invoke-Api -Metodo 'POST' -Url "$reservas/mesas" -Cuerpo @{
        numero = $numeroMesa
        capacidad = 4
    } -Token $token -EstadoEsperado 201
    $mesaId = [int] $mesa.Datos.data.id

    $null = Invoke-Api -Metodo 'GET' -Url "$reservas/mesas/$mesaId" -Token $token -EstadoEsperado 200
    $null = Invoke-Api -Metodo 'POST' -Url "$reservas/mesas" -Cuerpo @{
        numero = $numeroMesa
        capacidad = 4
    } -Token $token -EstadoEsperado 409
    $null = Invoke-Api -Metodo 'POST' -Url "$reservas/mesas" -Cuerpo @{
        numero = 'X' + $sufijo.Substring($sufijo.Length - 8)
        capacidad = 0
    } -Token $token -EstadoEsperado 422

    $mesaEditada = Invoke-Api -Metodo 'PUT' -Url "$reservas/mesas/$mesaId" -Cuerpo @{
        numero = $numeroMesa
        capacidad = 6
    } -Token $token -EstadoEsperado 200
    Assert-Equal -Esperado 6 -Obtenido $mesaEditada.Datos.data.capacidad -Contexto 'Capacidad editada'

    $mesaOcupada = Invoke-Api -Metodo 'PATCH' -Url "$reservas/mesas/$mesaId/estado" -Cuerpo @{
        estado = 'ocupada'
    } -Token $token -EstadoEsperado 200
    Assert-Equal -Esperado 'ocupada' -Obtenido $mesaOcupada.Datos.data.estado -Contexto 'Estado de mesa'

    $mesasFiltradas = Invoke-Api -Metodo 'GET' -Url "$reservas/mesas?estado=ocupada" -Token $token -EstadoEsperado 200
    Assert-Verdadero -Condicion (@($mesasFiltradas.Datos.data | Where-Object { $_.id -eq $mesaId }).Count -eq 1) `
        -Contexto 'El filtro de mesas debe incluir la mesa editada'

    # Reservas: crear, solapamiento, capacidad, disponibilidad, edicion, filtros y estados.
    $null = Invoke-Api -Metodo 'PATCH' -Url "$reservas/mesas/$mesaId/estado" -Cuerpo @{
        estado = 'disponible'
    } -Token $token -EstadoEsperado 200
    $fechaReserva = (Get-Date).Date.AddDays(3).ToString('yyyy-MM-dd')
    $horaReserva = '12:00:00'
    $reserva = Invoke-Api -Metodo 'POST' -Url "$reservas/reservas" -Cuerpo @{
        nombre_cliente = 'Cliente Integracion'
        telefono_cliente = '3000000000'
        cantidad_personas = 4
        fecha = $fechaReserva
        hora = $horaReserva
        mesa_id = $mesaId
        observaciones = 'Reserva de prueba'
    } -Token $token -EstadoEsperado 201
    $reservaId = [int] $reserva.Datos.data.id

    $null = Invoke-Api -Metodo 'POST' -Url "$reservas/reservas" -Cuerpo @{
        nombre_cliente = 'Cliente Integracion'
        telefono_cliente = '3000000000'
        cantidad_personas = 4
        fecha = $fechaReserva
        hora = $horaReserva
        mesa_id = $mesaId
        observaciones = 'Reserva duplicada'
    } -Token $token -EstadoEsperado 409
    $null = Invoke-Api -Metodo 'POST' -Url "$reservas/reservas" -Cuerpo @{
        nombre_cliente = 'Cliente Integracion'
        telefono_cliente = '3000000000'
        cantidad_personas = 99
        fecha = $fechaReserva
        hora = $horaReserva
        mesa_id = $mesaId
    } -Token $token -EstadoEsperado 422

    $disponibles = Invoke-Api -Metodo 'GET' `
        -Url "$reservas/mesas/disponibles?fecha=$fechaReserva&hora=$horaReserva&cantidad_personas=4" `
        -Token $token -EstadoEsperado 200
    Assert-Verdadero -Condicion (@($disponibles.Datos.data | Where-Object { $_.id -eq $mesaId }).Count -eq 0) `
        -Contexto 'Una mesa reservada no debe aparecer como disponible'

    $reservaEditada = Invoke-Api -Metodo 'PUT' -Url "$reservas/reservas/$reservaId" -Cuerpo @{
        nombre_cliente = 'Cliente Integracion Editado'
        telefono_cliente = '3011111111'
        cantidad_personas = 3
        fecha = $fechaReserva
        hora = $horaReserva
        mesa_id = $mesaId
        observaciones = 'Reserva editada'
    } -Token $token -EstadoEsperado 200
    Assert-Equal -Esperado 3 -Obtenido $reservaEditada.Datos.data.cantidad_personas -Contexto 'Personas editadas'

    $null = Invoke-Api -Metodo 'GET' -Url "$reservas/reservas?cliente=Editado&fecha=$fechaReserva" `
        -Token $token -EstadoEsperado 200
    $null = Invoke-Api -Metodo 'PATCH' -Url "$reservas/reservas/$reservaId/estado" -Cuerpo @{
        estado = 'confirmada'
    } -Token $token -EstadoEsperado 200
    $null = Invoke-Api -Metodo 'PATCH' -Url "$reservas/reservas/$reservaId/estado" -Cuerpo @{
        estado = 'cancelada'
    } -Token $token -EstadoEsperado 200

    # Categorias y productos: crear, duplicados, editar, filtros, disponibilidad y eliminar.
    $nombreCategoria = 'Categoria Integracion ' + $sufijo
    $categoria = Invoke-Api -Metodo 'POST' -Url "$productos/categorias" -Cuerpo @{
        nombre = $nombreCategoria
        descripcion = 'Categoria de prueba'
    } -Token $token -EstadoEsperado 201
    $categoriaId = [int] $categoria.Datos.data.id

    $null = Invoke-Api -Metodo 'POST' -Url "$productos/categorias" -Cuerpo @{
        nombre = $nombreCategoria
        descripcion = 'Duplicada'
    } -Token $token -EstadoEsperado 409
    $null = Invoke-Api -Metodo 'PUT' -Url "$productos/categorias/$categoriaId" -Cuerpo @{
        nombre = $nombreCategoria
        descripcion = 'Categoria editada'
    } -Token $token -EstadoEsperado 200

    $nombreProducto = 'Producto Integracion ' + $sufijo
    $producto = Invoke-Api -Metodo 'POST' -Url "$productos/productos" -Cuerpo @{
        nombre = $nombreProducto
        descripcion = 'Producto de prueba'
        precio = '30.00'
        categoria_id = $categoriaId
    } -Token $token -EstadoEsperado 201
    $productoId = [int] $producto.Datos.data.id

    $null = Invoke-Api -Metodo 'POST' -Url "$productos/productos" -Cuerpo @{
        nombre = $nombreProducto
        descripcion = 'Duplicado'
        precio = '30.00'
        categoria_id = $categoriaId
    } -Token $token -EstadoEsperado 409
    $null = Invoke-Api -Metodo 'PUT' -Url "$productos/productos/$productoId" -Cuerpo @{
        nombre = $nombreProducto
        descripcion = 'Producto editado'
        precio = '30.00'
        categoria_id = $categoriaId
    } -Token $token -EstadoEsperado 200
    $null = Invoke-Api -Metodo 'PATCH' -Url "$productos/productos/$productoId/disponibilidad" -Cuerpo @{
        disponible = $false
    } -Token $token -EstadoEsperado 200
    $null = Invoke-Api -Metodo 'GET' -Url "$productos/productos?disponible=false&categoria_id=$categoriaId" `
        -Token $token -EstadoEsperado 200
    $null = Invoke-Api -Metodo 'DELETE' -Url "$productos/categorias/$categoriaId" -Token $token -EstadoEsperado 409

    # Pedidos: crear, listar, agregar, modificar y eliminar items; recalcular totales y estados.
    $null = Invoke-Api -Metodo 'PATCH' -Url "$productos/productos/$productoId/disponibilidad" -Cuerpo @{
        disponible = $true
    } -Token $token -EstadoEsperado 200

    $pedido = Invoke-Api -Metodo 'POST' -Url "$pedidos/pedidos" -Cuerpo @{
        mesa_id = $mesaId
        fecha = $fechaReserva
        hora = '13:00:00'
        items = @(
            @{ producto_id = $productoId; cantidad = 2 }
        )
    } -Token $token -EstadoEsperado 201
    $pedidoId = [int] $pedido.Datos.data.id
    Assert-Equal -Esperado '60.00' -Obtenido $pedido.Datos.data.total -Contexto 'Total inicial del pedido'

    $null = Invoke-Api -Metodo 'GET' -Url "$pedidos/pedidos?mesa_id=$mesaId&estado=pendiente" -Token $token -EstadoEsperado 200
    $pedidoConItems = Invoke-Api -Metodo 'POST' -Url "$pedidos/pedidos/$pedidoId/items" -Cuerpo @{
        producto_id = $productoId
        cantidad = 1
    } -Token $token -EstadoEsperado 201
    Assert-Equal -Esperado '90.00' -Obtenido $pedidoConItems.Datos.data.total -Contexto 'Total despues de agregar item'
    $detalleId = [int] $pedidoConItems.Datos.data.detalles[0].id

    $pedidoEditado = Invoke-Api -Metodo 'PUT' -Url "$pedidos/pedidos/$pedidoId/items/$detalleId" -Cuerpo @{
        cantidad = 4
    } -Token $token -EstadoEsperado 200
    Assert-Equal -Esperado '120.00' -Obtenido $pedidoEditado.Datos.data.total -Contexto 'Total despues de editar item'

    $pedidoSinItems = Invoke-Api -Metodo 'DELETE' -Url "$pedidos/pedidos/$pedidoId/items/$detalleId" `
        -Token $token -EstadoEsperado 200
    Assert-Equal -Esperado '0.00' -Obtenido $pedidoSinItems.Datos.data.total -Contexto 'Total despues de eliminar item'
    $null = Invoke-Api -Metodo 'PATCH' -Url "$pedidos/pedidos/$pedidoId/estado" -Cuerpo @{
        estado = 'en_preparacion'
    } -Token $token -EstadoEsperado 200
    $null = Invoke-Api -Metodo 'POST' -Url "$pedidos/pedidos/$pedidoId/items" -Cuerpo @{
        producto_id = $productoId
        cantidad = 1
    } -Token $token -EstadoEsperado 409

    $null = Invoke-Api -Metodo 'DELETE' -Url "$productos/productos/$productoId" -Token $token -EstadoEsperado 200
    $null = Invoke-Api -Metodo 'DELETE' -Url "$productos/categorias/$categoriaId" -Token $token -EstadoEsperado 200

    Write-Host 'INTEGRACION_OK'
} finally {
    foreach ($proceso in $procesos) {
        if ($null -ne $proceso -and -not $proceso.HasExited) {
            Stop-Process -Id $proceso.Id -Force -ErrorAction SilentlyContinue
        }
    }

    $env:MS_AUTH_DB_USERNAME = $usuarioDb
    $env:MS_AUTH_DB_PASSWORD = $contrasenaDb
    & $Php (Join-Path $raiz 'tests/EliminarBasesPrueba.php') `
        $baseAuth $baseReservas $baseProductos $basePedidos `
        $lectorAuth $lectorReservas $lectorProductos | Out-Null

    foreach ($variable in $variables) {
        [Environment]::SetEnvironmentVariable($variable, $valoresOriginales[$variable], 'Process')
    }

    Remove-Item -Recurse -Force $directorioLogs -ErrorAction SilentlyContinue
}
