<?php

use App\Controllers\MesaController;
use App\Controllers\ReservaController;
use App\Controllers\SaludController;
use App\Controllers\SesionController;
use App\Middleware\Auth;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

/**
 * Rutas del microservicio. Las operaciones de negocio requieren un token Bearer válido.
 */
return function (App $app): void {
    $app->get('/salud', SaludController::class);
    $app->post('/sesion/logout', SesionController::class . ':cerrar');

    $app->group('', function (RouteCollectorProxy $protegidas): void {
        $protegidas->get('/sesion', SesionController::class);

        // Mesas
        $protegidas->get('/mesas', MesaController::class . ':listar');
        $protegidas->post('/mesas', MesaController::class . ':crear');
        $protegidas->get('/mesas/{id:[0-9]+}/snapshot-pedido', MesaController::class . ':snapshot_pedido');
        $protegidas->get('/mesas/{id:[0-9]+}', MesaController::class . ':obtener');
        $protegidas->put('/mesas/{id:[0-9]+}', MesaController::class . ':editar');
        $protegidas->patch('/mesas/{id:[0-9]+}/estado', MesaController::class . ':cambiar_estado');
        $protegidas->get('/mesas/disponibles', ReservaController::class . ':listar_mesas_disponibles');

        // Reservas
        $protegidas->get('/reservas', ReservaController::class . ':listar');
        $protegidas->post('/reservas', ReservaController::class . ':crear');
        $protegidas->get('/reservas/{id:[0-9]+}', ReservaController::class . ':obtener');
        $protegidas->put('/reservas/{id:[0-9]+}', ReservaController::class . ':editar');
        $protegidas->patch('/reservas/{id:[0-9]+}/estado', ReservaController::class . ':cambiar_estado');
    })->add(new Auth());
};
