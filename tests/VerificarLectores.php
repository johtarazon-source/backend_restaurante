<?php

declare(strict_types=1);

require dirname(__DIR__) . '/scripts/preparar_lectores.php';

function conexion_lector(string $servicio, string $prefijo, string $base): PDO
{
    $host = configuracion_de($servicio, 'DB_HOST', '127.0.0.1');
    $puerto = (int) configuracion_de($servicio, 'DB_PORT', '3306');
    $usuario = configuracion_de(
        $servicio,
        $prefijo . '_USERNAME',
        LECTORES_POR_DEFECTO[strtolower($prefijo)]['usuario']
    );
    $contrasena = configuracion_de(
        $servicio,
        $prefijo . '_PASSWORD',
        LECTORES_POR_DEFECTO[strtolower($prefijo)]['contrasena']
    );

    return new PDO(
        "mysql:host={$host};port={$puerto};dbname={$base};charset=utf8mb4",
        $usuario,
        $contrasena,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
}

function operacion_debe_fallar(PDO $pdo, string $sql, string $contexto): void
{
    try {
        $pdo->exec($sql);
    } catch (PDOException) {
        return;
    }

    throw new RuntimeException("La operacion de solo lectura no fue rechazada: {$contexto}");
}

$baseAuth = configuracion_de('ms-auth', 'DB_DATABASE', 'elcuervo_auth');
$baseReservas = configuracion_de('ms-reservas', 'DB_DATABASE', 'elcuervo_reservas');
$baseProductos = configuracion_de('ms-productos', 'DB_DATABASE', 'elcuervo_productos');

$auth = conexion_lector('ms-reservas', 'AUTH', $baseAuth);
$auth->query('SELECT id, nombre, correo, usuario, rol, token, sesion_activa, estado FROM usuarios_sesion LIMIT 1');
operacion_debe_fallar($auth, 'SELECT contrasena FROM usuarios_sesion LIMIT 1', 'la vista de autenticacion');
operacion_debe_fallar($auth, 'SELECT id FROM usuarios LIMIT 1', 'la tabla privada de usuarios');
operacion_debe_fallar($auth, 'UPDATE usuarios_sesion SET estado = \'inactivo\' WHERE id = 1', 'la vista de autenticacion');

$reservas = conexion_lector('ms-pedidos', 'RESERVAS', $baseReservas);
$reservas->query('SELECT id FROM mesas LIMIT 1');
operacion_debe_fallar($reservas, 'UPDATE mesas SET numero = numero WHERE id = 1', 'las mesas de reservas');

$productos = conexion_lector('ms-pedidos', 'PRODUCTOS', $baseProductos);
$productos->query('SELECT id FROM productos LIMIT 1');
operacion_debe_fallar($productos, 'UPDATE productos SET nombre = nombre WHERE id = 1', 'los productos del catalogo');

echo 'LECTORES_OK' . PHP_EOL;
