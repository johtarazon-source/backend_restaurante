<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\AppException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Models\Categoria;
use App\Models\Producto;
use App\Support\ErrorInterno;
use App\Support\Peticion;
use App\Support\Respuesta;
use App\Support\Validator;
use PDOException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

use function App\Config\configurar_base_de_datos;

class CategoriaController
{
    public function __construct()
    {
        try {
            configurar_base_de_datos();
        } catch (PDOException $excepcion) {
            ErrorInterno::registrar('ms-productos: base de datos no disponible', $excepcion);

            throw new AppException('El servicio de productos no está disponible en este momento.', 503);
        }
    }

    public function listar(Request $peticion, Response $respuesta): Response
    {
        $categorias = Categoria::query()
            ->withCount('productos')
            ->orderBy('nombre')
            ->get()
            ->map(fn (Categoria $categoria) => $categoria->to_array())
            ->all();

        return Respuesta::json($respuesta, 200, 'Categorías consultadas correctamente.', $categorias);
    }

    public function obtener(Request $peticion, Response $respuesta, array $args): Response
    {
        $categoria = Categoria::query()->withCount('productos')->find((int) $args['id']);

        if ($categoria === null) {
            throw new NotFoundException('La categoría solicitada no existe.');
        }

        return Respuesta::json($respuesta, 200, 'Categoría consultada correctamente.', $categoria->to_array());
    }

    public function crear(Request $peticion, Response $respuesta): Response
    {
        $datos = $this->validar_datos(Peticion::cuerpo($peticion));

        try {
            $categoria = Categoria::create($datos);
        } catch (PDOException $excepcion) {
            if ($this->esViolacionUnica($excepcion)) {
                throw new ConflictException('Ya existe una categoría con ese nombre.');
            }

            throw $excepcion;
        }

        return Respuesta::json($respuesta, 201, 'Categoría creada correctamente.', $categoria->to_array());
    }

    public function editar(Request $peticion, Response $respuesta, array $args): Response
    {
        $categoria = $this->buscar((int) $args['id']);
        $datos = $this->validar_datos(Peticion::cuerpo($peticion), (int) $categoria->id);

        try {
            $categoria->nombre = $datos['nombre'];
            $categoria->descripcion = $datos['descripcion'];
            $categoria->save();
        } catch (PDOException $excepcion) {
            if ($this->esViolacionUnica($excepcion)) {
                throw new ConflictException('Ya existe una categoría con ese nombre.');
            }

            throw $excepcion;
        }

        $categoria->loadCount('productos');

        return Respuesta::json($respuesta, 200, 'Categoría actualizada correctamente.', $categoria->to_array());
    }

    public function eliminar(Request $peticion, Response $respuesta, array $args): Response
    {
        $categoria = $this->buscar((int) $args['id']);

        if (Producto::query()->where('categoria_id', $categoria->id)->exists()) {
            throw new ConflictException('No se puede eliminar una categoría que tiene productos.');
        }

        $categoria->delete();

        return Respuesta::json($respuesta, 200, 'Categoría eliminada correctamente.');
    }

    private function validar_datos(array $entrada, ?int $idExcluido = null): array
    {
        $validador = new Validator($entrada);
        $nombre = $validador->texto('nombre', 'El nombre de la categoría', 100, true);
        $descripcion = $validador->texto('descripcion', 'La descripción', 2000);
        $validador->verificar();

        $consulta = Categoria::query()->where('nombre', $nombre);

        if ($idExcluido !== null) {
            $consulta->where('id', '!=', $idExcluido);
        }

        if ($consulta->exists()) {
            throw new ConflictException('Ya existe una categoría con ese nombre.');
        }

        return ['nombre' => $nombre, 'descripcion' => $descripcion];
    }

    private function buscar(int $id): Categoria
    {
        $categoria = Categoria::query()->find($id);

        if ($categoria === null) {
            throw new NotFoundException('La categoría solicitada no existe.');
        }

        return $categoria;
    }

    private function esViolacionUnica(PDOException $excepcion): bool
    {
        return (int) ($excepcion->errorInfo[1] ?? 0) === 1062;
    }
}
