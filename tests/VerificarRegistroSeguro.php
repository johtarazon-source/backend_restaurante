<?php

declare(strict_types=1);

$raiz = dirname(__DIR__);
$servicio = $argv[1] ?? '';

if (!in_array($servicio, ['ms-auth', 'ms-reservas', 'ms-productos', 'ms-pedidos'], true)) {
    fwrite(STDERR, 'Servicio no valido.' . PHP_EOL);
    exit(1);
}

require $raiz . '/' . $servicio . '/vendor/autoload.php';

use App\Support\ErrorInterno;

$archivo = tempnam(sys_get_temp_dir(), 'elcuervo-log-');
$tokenSecreto = 'token-secreto-que-no-debe-aparecer';
$excepcion = new PDOException('SQL con token: ' . $tokenSecreto);

ini_set('error_log', $archivo);
$identificador = ErrorInterno::registrar('prueba', $excepcion);
$contenido = (string) file_get_contents($archivo);
unlink($archivo);

if (str_contains($contenido, $tokenSecreto)) {
    fwrite(STDERR, "El token aparecio en el log.\n");
    exit(1);
}

if (!str_contains($contenido, 'error_id=') || !str_contains($contenido, $identificador)) {
    fwrite(STDERR, "El log no contiene el identificador de error.\n");
    exit(1);
}

echo 'REGISTRO_SEGURO_OK ' . $servicio . PHP_EOL;
