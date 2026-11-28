<?php

declare(strict_types=1);

require dirname(__DIR__) . '/scripts/preparar_lectores.php';

function recurso_mysql(string $valor): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $valor)) {
        throw new RuntimeException('Nombre de recurso de prueba no valido.');
    }

    return '`' . $valor . '`';
}

function cuenta_mysql(string $usuario, string $host): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $usuario)) {
        throw new RuntimeException('Usuario de prueba no valido.');
    }

    return "'{$usuario}'@'{$host}'";
}

$argumentos = array_slice($argv, 1);
$bases = array_slice($argumentos, 0, 4);
$usuarios = array_slice($argumentos, 4);

if (count($bases) !== 4 || $usuarios === []) {
    fwrite(STDERR, 'Se esperaban cuatro bases y al menos un usuario de lector.' . PHP_EOL);
    exit(1);
}

$host = configuracion_de('ms-auth', 'DB_HOST', '127.0.0.1');
$puerto = (int) configuracion_de('ms-auth', 'DB_PORT', '3306');
$usuarioRaiz = configuracion_de('ms-auth', 'DB_USERNAME', 'root');
$contrasenaRaiz = configuracion_de('ms-auth', 'DB_PASSWORD', '');

$pdo = new PDO(
    "mysql:host={$host};port={$puerto};charset=utf8mb4",
    $usuarioRaiz,
    $contrasenaRaiz,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

foreach ($bases as $base) {
    $pdo->exec('DROP DATABASE IF EXISTS ' . recurso_mysql($base));
}

foreach ($usuarios as $usuario) {
    foreach (['127.0.0.1', 'localhost'] as $hostCuenta) {
        $pdo->exec('DROP USER IF EXISTS ' . cuenta_mysql($usuario, $hostCuenta));
    }
}

echo 'BASES_DE_PRUEBA_ELIMINADAS' . PHP_EOL;
