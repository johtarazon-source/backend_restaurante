<?php

use App\Controllers\PedidoController;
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

        // Pedidos
        $protegidas->get('/pedidos', PedidoController::class . ':listar');
        $protegidas->post('/pedidos', PedidoController::class . ':crear');
        $protegidas->get('/pedidos/{id:[0-9]+}', PedidoController::class . ':obtener');
        $protegidas->patch('/pedidos/{id:[0-9]+}/estado', PedidoController::class . ':cambiar_estado');

        // Ítems del pedido
        $protegidas->post('/pedidos/{id:[0-9]+}/items', PedidoController::class . ':agregar_item');
        $protegidas->put('/pedidos/{id:[0-9]+}/items/{detalleId:[0-9]+}', PedidoController::class . ':modificar_item');
        $protegidas->delete('/pedidos/{id:[0-9]+}/items/{detalleId:[0-9]+}', PedidoController::class . ':eliminar_item');
    })->add(new Auth());
};
