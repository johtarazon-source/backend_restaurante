<?php

use App\Controllers\CategoriaController;
use App\Controllers\ProductoController;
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

        // Categorías
        $protegidas->get('/categorias', CategoriaController::class . ':listar');
        $protegidas->post('/categorias', CategoriaController::class . ':crear');
        $protegidas->get('/categorias/{id:[0-9]+}', CategoriaController::class . ':obtener');
        $protegidas->put('/categorias/{id:[0-9]+}', CategoriaController::class . ':editar');
        $protegidas->delete('/categorias/{id:[0-9]+}', CategoriaController::class . ':eliminar');

        // Productos
        $protegidas->get('/productos', ProductoController::class . ':listar');
        $protegidas->post('/productos', ProductoController::class . ':crear');
        $protegidas->get('/productos/{id:[0-9]+}/snapshot-pedido', ProductoController::class . ':snapshot_pedido');
        $protegidas->get('/productos/{id:[0-9]+}', ProductoController::class . ':obtener');
        $protegidas->put('/productos/{id:[0-9]+}', ProductoController::class . ':editar');
        $protegidas->patch('/productos/{id:[0-9]+}/disponibilidad', ProductoController::class . ':cambiar_disponibilidad');
        $protegidas->delete('/productos/{id:[0-9]+}', ProductoController::class . ':eliminar');
    })->add(new Auth());
};
