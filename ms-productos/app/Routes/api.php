<?php

use App\Controllers\CategoriaController;
use App\Controllers\ProductoController;
use App\Controllers\SaludController;
use Slim\App;

/**
 * Rutas del microservicio. Se amplían día a día (ver docs/PLAN_BACKEND.md).
 */
return function (App $app): void {
    $app->get('/salud', SaludController::class);

    // Categorías
    $app->get('/categorias', CategoriaController::class . ':listar');
    $app->post('/categorias', CategoriaController::class . ':crear');
    $app->get('/categorias/{id:[0-9]+}', CategoriaController::class . ':obtener');
    $app->put('/categorias/{id:[0-9]+}', CategoriaController::class . ':editar');
    $app->delete('/categorias/{id:[0-9]+}', CategoriaController::class . ':eliminar');

    // Productos
    $app->get('/productos', ProductoController::class . ':listar');
    $app->post('/productos', ProductoController::class . ':crear');
    $app->get('/productos/{id:[0-9]+}', ProductoController::class . ':obtener');
    $app->put('/productos/{id:[0-9]+}', ProductoController::class . ':editar');
    $app->patch('/productos/{id:[0-9]+}/disponibilidad', ProductoController::class . ':cambiar_disponibilidad');
    $app->delete('/productos/{id:[0-9]+}', ProductoController::class . ':eliminar');
};
