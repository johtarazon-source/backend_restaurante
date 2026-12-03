<?php

declare(strict_types=1);

use App\Config\Env;
use App\Exceptions\AppException;
use App\Middleware\Cors;
use App\Support\ErrorInterno;
use App\Support\Respuesta;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Factory\AppFactory;

require __DIR__ . '/../vendor/autoload.php';

error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '0');

Env::cargar(__DIR__ . '/../.env');
date_default_timezone_set((string) Env::obtener('APP_TIMEZONE', 'America/Bogota'));

$mostrar_detalles_error = Env::obtener('APP_ENV', 'production') !== 'production';

$app = AppFactory::create();

(require __DIR__ . '/../app/Routes/api.php')($app);

// Orden de ejecución (último agregado = más externo): CORS → errores → enrutamiento → ruta.
$app->addRoutingMiddleware();

$errores = $app->addErrorMiddleware($mostrar_detalles_error, false, false);
$errores->setDefaultErrorHandler(function (Request $peticion, Throwable $excepcion) use ($app) {
    $respuesta = $app->getResponseFactory()->createResponse();

    if ($excepcion instanceof AppException) {
        $codigo = $excepcion->get_codigo_estado();

        if ($codigo === 401) {
            $respuesta = $respuesta->withHeader('WWW-Authenticate', 'Bearer realm="Restaurante los Araucos"');
        }

        return Respuesta::json($respuesta, $codigo, $excepcion->getMessage(), $excepcion->get_errores(), false);
    }

    if ($excepcion instanceof HttpMethodNotAllowedException) {
        return Respuesta::json($respuesta, 405, 'Método no permitido.', null, false);
    }

    if ($excepcion instanceof HttpNotFoundException) {
        return Respuesta::json($respuesta, 404, 'La página o recurso solicitado no existe.', null, false);
    }

    ErrorInterno::registrar('http', $excepcion);

    return Respuesta::json($respuesta, 500, 'Error interno del servidor.', null, false);
});

$app->add(new Cors($app->getResponseFactory()));

$app->run();
