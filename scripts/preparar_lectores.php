<?php

declare(strict_types=1);

/**
 * Prepara las cuentas MySQL que usan los microservicios para consultar bases ajenas.
 *
 * - La vista usuarios_sesion no expone contrasena.
 * - Cada cuenta recibe solamente permisos SELECT sobre los recursos que necesita.
 * - Los tokens siguen almacenados y comparados en texto plano, sin hash ni cifrado.
 */

const LECTORES_POR_DEFECTO = [
    'auth' => ['usuario' => 'elcuervo_lector_auth', 'contrasena' => 'elcuervo_lector'],
    'reservas' => ['usuario' => 'elcuervo_lector_reservas', 'contrasena' => 'elcuervo_lector'],
    'productos' => ['usuario' => 'elcuervo_lector_productos', 'contrasena' => 'elcuervo_lector'],
];

function leer_archivo_env(string $ruta): array
{
    if (!is_file($ruta)) {
        return [];
    }

    $valores = [];
    $lineas = file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    foreach ($lineas as $linea) {
        $linea = trim($linea);

        if ($linea === '' || str_starts_with($linea, '#') || !str_contains($linea, '=')) {
            continue;
        }

        [$clave, $valor] = explode('=', $linea, 2);
        $clave = trim($clave);
        $valor = trim(preg_replace('/\s+#.*$/', '', trim($valor)) ?? '');

        if (strlen($valor) >= 2) {
            $primerCaracter = $valor[0];
            $ultimoCaracter = $valor[strlen($valor) - 1];

            if (($primerCaracter === '"' && $ultimoCaracter === '"')
                || ($primerCaracter === "'" && $ultimoCaracter === "'")) {
                $valor = substr($valor, 1, -1);
            }
        }

        if ($clave !== '') {
            $valores[$clave] = $valor;
        }
    }

    return $valores;
}

function configuracion_de(string $servicio, string $clave, string $valor_por_defecto = ''): string
{
    $prefijo = strtoupper(str_replace('-', '_', $servicio)) . '_' . $clave;
    $valorEspecifico = getenv($prefijo);

    if ($valorEspecifico !== false && $valorEspecifico !== '') {
        return $valorEspecifico;
    }

    $raiz = dirname(__DIR__);
    $directorio = $raiz . '/' . $servicio;
    $archivos = [$directorio . '/.env', $directorio . '/.env.example'];

    foreach ($archivos as $archivo) {
        $valores = leer_archivo_env($archivo);

        if (array_key_exists($clave, $valores) && $valores[$clave] !== '') {
            return $valores[$clave];
        }
    }

    return $valor_por_defecto;
}

function identificador_sql(string $valor): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $valor)) {
        throw new RuntimeException("Identificador de base de datos no valido: {$valor}");
    }

    return '`' . $valor . '`';
}

function cuenta_sql(string $usuario, string $host): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $usuario)) {
        throw new RuntimeException("Usuario MySQL no valido: {$usuario}");
    }

    if (!preg_match('/^[A-Za-z0-9_.%:-]+$/', $host)) {
        throw new RuntimeException("Host MySQL no valido: {$host}");
    }

    return "'{$usuario}'@'{$host}'";
}

function agregar_lector(array &$lectores, string $usuario, string $contrasena, string $recurso): void
{
    if (!isset($lectores[$usuario])) {
        $lectores[$usuario] = ['contrasena' => $contrasena, 'recursos' => []];
    }

    if ($lectores[$usuario]['contrasena'] !== $contrasena) {
        throw new RuntimeException("El usuario MySQL {$usuario} tiene contraseñas incompatibles entre servicios.");
    }

    $lectores[$usuario]['recursos'][$recurso] = true;
}

function preparar_lectores(): void
{
    $host = configuracion_de('ms-auth', 'DB_HOST', '127.0.0.1');
    $puerto = (int) configuracion_de('ms-auth', 'DB_PORT', '3306');
    $usuarioRaiz = configuracion_de('ms-auth', 'DB_USERNAME', 'root');
    $contrasenaRaiz = configuracion_de('ms-auth', 'DB_PASSWORD', '');
    $baseAuth = configuracion_de('ms-auth', 'DB_DATABASE', 'elcuervo_auth');
    $baseReservas = configuracion_de('ms-reservas', 'DB_DATABASE', 'elcuervo_reservas');
    $baseProductos = configuracion_de('ms-productos', 'DB_DATABASE', 'elcuervo_productos');

    $pdo = new PDO(
        "mysql:host={$host};port={$puerto};charset=utf8mb4",
        $usuarioRaiz,
        $contrasenaRaiz,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $vistaAuth = identificador_sql($baseAuth) . '.`usuarios_sesion`';
    $pdo->exec(
        'CREATE OR REPLACE SQL SECURITY DEFINER VIEW ' . $vistaAuth . ' AS ' .
        'SELECT id, nombre, correo, usuario, rol, token, sesion_activa, estado ' .
        'FROM ' . identificador_sql($baseAuth) . '.`usuarios`'
    );

    $lectores = [];

    foreach (['ms-reservas', 'ms-productos', 'ms-pedidos'] as $servicio) {
        $usuario = configuracion_de(
            $servicio,
            'DB_AUTH_USERNAME',
            LECTORES_POR_DEFECTO['auth']['usuario']
        );
        $contrasena = configuracion_de(
            $servicio,
            'DB_AUTH_PASSWORD',
            LECTORES_POR_DEFECTO['auth']['contrasena']
        );

        agregar_lector($lectores, $usuario, $contrasena, $vistaAuth);
    }

    $usuarioReservas = configuracion_de(
        'ms-pedidos',
        'DB_RESERVAS_USERNAME',
        LECTORES_POR_DEFECTO['reservas']['usuario']
    );
    $contrasenaReservas = configuracion_de(
        'ms-pedidos',
        'DB_RESERVAS_PASSWORD',
        LECTORES_POR_DEFECTO['reservas']['contrasena']
    );
    agregar_lector(
        $lectores,
        $usuarioReservas,
        $contrasenaReservas,
        identificador_sql($baseReservas) . '.`mesas`'
    );

    $usuarioProductos = configuracion_de(
        'ms-pedidos',
        'DB_PRODUCTOS_USERNAME',
        LECTORES_POR_DEFECTO['productos']['usuario']
    );
    $contrasenaProductos = configuracion_de(
        'ms-pedidos',
        'DB_PRODUCTOS_PASSWORD',
        LECTORES_POR_DEFECTO['productos']['contrasena']
    );
    agregar_lector(
        $lectores,
        $usuarioProductos,
        $contrasenaProductos,
        identificador_sql($baseProductos) . '.`productos`'
    );

    $hosts = [$host];
    if ($host !== 'localhost') {
        $hosts[] = 'localhost';
    }

    foreach ($lectores as $usuario => $configuracion) {
        foreach ($hosts as $hostCuenta) {
            $cuenta = cuenta_sql($usuario, $hostCuenta);
            $contrasenaSql = $pdo->quote($configuracion['contrasena']);

            $pdo->exec("CREATE USER IF NOT EXISTS {$cuenta} IDENTIFIED BY {$contrasenaSql}");
            $pdo->exec("ALTER USER {$cuenta} IDENTIFIED BY {$contrasenaSql}");
            $pdo->exec("REVOKE ALL PRIVILEGES, GRANT OPTION FROM {$cuenta}");

            foreach (array_keys($configuracion['recursos']) as $recurso) {
                $pdo->exec("GRANT SELECT ON {$recurso} TO {$cuenta}");
            }
        }
    }

    echo 'LECTORES_OK ' . implode(', ', array_keys($lectores)) . PHP_EOL;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        preparar_lectores();
    } catch (Throwable $excepcion) {
        error_log(sprintf(
            'preparar_lectores tipo=%s codigo=%s',
            get_class($excepcion),
            (string) $excepcion->getCode()
        ));
        fwrite(STDERR, 'No se pudieron preparar los lectores MySQL.' . PHP_EOL);
        exit(1);
    }
}
