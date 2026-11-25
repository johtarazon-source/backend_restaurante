<?php

use App\Controllers\PedidoController;
use App\Controllers\SaludController;
use Slim\App;


return function (App $app): void {
    $app->get('/salud', SaludController::class);

    // Pedidos
    $app->get('/pedidos', PedidoController::class . ':listar');
    $app->post('/pedidos', PedidoController::class . ':crear');
    $app->get('/pedidos/{id:[0-9]+}', PedidoController::class . ':obtener');
    $app->patch('/pedidos/{id:[0-9]+}/estado', PedidoController::class . ':cambiar_estado');

    // Ítems del pedido
    $app->post('/pedidos/{id:[0-9]+}/items', PedidoController::class . ':agregar_item');
    $app->put('/pedidos/{id:[0-9]+}/items/{detalleId:[0-9]+}', PedidoController::class . ':modificar_item');
    $app->delete('/pedidos/{id:[0-9]+}/items/{detalleId:[0-9]+}', PedidoController::class . ':eliminar_item');
};
