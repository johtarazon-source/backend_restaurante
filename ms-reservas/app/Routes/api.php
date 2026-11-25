<?php

use App\Controllers\MesaController;
use App\Controllers\ReservaController;
use App\Controllers\SaludController;
use Slim\App;

/**
 * Rutas del microservicio. Se amplían día a día (ver docs/PLAN_BACKEND.md).
 */
return function (App $app): void {
    $app->get('/salud', SaludController::class);

    // Mesas (día 4)
    $app->get('/mesas', MesaController::class . ':listar');
    $app->post('/mesas', MesaController::class . ':crear');
    $app->get('/mesas/{id:[0-9]+}', MesaController::class . ':obtener');
    $app->put('/mesas/{id:[0-9]+}', MesaController::class . ':editar');
    $app->patch('/mesas/{id:[0-9]+}/estado', MesaController::class . ':cambiar_estado');
    $app->get('/mesas/disponibles', ReservaController::class . ':listar_mesas_disponibles');

    // Reservas (días 5 y 6)
    $app->get('/reservas', ReservaController::class . ':listar');
    $app->post('/reservas', ReservaController::class . ':crear');
    $app->get('/reservas/{id:[0-9]+}', ReservaController::class . ':obtener');
    $app->put('/reservas/{id:[0-9]+}', ReservaController::class . ':editar');
    $app->patch('/reservas/{id:[0-9]+}/estado', ReservaController::class . ':cambiar_estado');
};
