<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\AppException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Categoria;
use App\Models\Producto;
use App\Support\ErrorInterno;
use App\Support\Peticion;
use App\Support\PedidoSnapshot;
use App\Support\Respuesta;
use App\Support\Validator;
use PDOException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

use function App\Config\configurar_base_de_datos;

class ProductoController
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
        $consulta = Producto::query()->with('categoria');
        $filtros = $this->validar_filtros($peticion);

        if ($filtros['categoria_id'] !== null) {
            $consulta->where('categoria_id', $filtros['categoria_id']);
        }

        if ($filtros['disponible'] !== null) {
            $consulta->where('disponible', $filtros['disponible']);
        }

        if ($filtros['buscar'] !== null) {
            $consulta->where('nombre', 'LIKE', '%' . $filtros['buscar'] . '%');
        }

        $productos = $consulta->orderBy('nombre')->get()
            ->map(fn (Producto $producto) => $producto->to_array())
            ->all();

        return Respuesta::json($respuesta, 200, 'Productos consultados correctamente.', $productos);
    }

    public function obtener(Request $peticion, Response $respuesta, array $args): Response
    {
        $producto = Producto::query()->with('categoria')->find((int) $args['id']);

        if ($producto === null) {
            throw new NotFoundException('El producto solicitado no existe.');
        }

        return Respuesta::json($respuesta, 200, 'Producto consultado correctamente.', $producto->to_array());
    }

    public function snapshot_pedido(Request $peticion, Response $respuesta, array $args): Response
    {
        $producto = $this->buscar((int) $args['id']);

        if (!$producto->disponible) {
            throw new ValidationException(['disponible' => 'El producto seleccionado no está disponible.']);
        }

        $token = PedidoSnapshot::emitir('producto', [
            'id' => (int) $producto->id,
            'nombre_producto' => $producto->nombre,
            'precio_unitario' => (string) $producto->precio,
            'disponible' => true,
        ]);

        return Respuesta::json($respuesta, 200, 'Instantánea de producto emitida.', [
            'token' => $token,
            'expira_en_segundos' => 60,
        ]);
    }

    public function crear(Request $peticion, Response $respuesta): Response
    {
        $entrada = Peticion::cuerpo($peticion);
        $datos = $this->validar_datos($entrada);
        $disponible = $datos['disponible'] ?? true;
        unset($datos['disponible']);

        $producto = Producto::create($datos + ['disponible' => $disponible]);
        $producto->load('categoria');

        return Respuesta::json($respuesta, 201, 'Producto creado correctamente.', $producto->to_array());
    }

    public function editar(Request $peticion, Response $respuesta, array $args): Response
    {
        $producto = $this->buscar((int) $args['id']);
        $entrada = Peticion::cuerpo($peticion);
        $datos = $this->validar_datos($entrada, (int) $producto->id);

        $producto->nombre = $datos['nombre'];
        $producto->precio = $datos['precio'];
        $producto->categoria_id = $datos['categoria_id'];

        if (array_key_exists('descripcion', $entrada)) {
            $producto->descripcion = $datos['descripcion'];
        }

        if (array_key_exists('disponible', $entrada)) {
            $producto->disponible = $datos['disponible'];
        }

        $producto->save();
        $producto->load('categoria');

        return Respuesta::json($respuesta, 200, 'Producto actualizado correctamente.', $producto->to_array());
    }

    public function cambiar_disponibilidad(Request $peticion, Response $respuesta, array $args): Response
    {
        $producto = $this->buscar((int) $args['id']);
        $producto->disponible = $this->validar_disponibilidad(Peticion::cuerpo($peticion));
        $producto->save();
        $producto->load('categoria');

        return Respuesta::json($respuesta, 200, 'Disponibilidad del producto actualizada correctamente.', $producto->to_array());
    }

    public function eliminar(Request $peticion, Response $respuesta, array $args): Response
    {
        $producto = $this->buscar((int) $args['id']);
        $producto->delete();

        return Respuesta::json($respuesta, 200, 'Producto eliminado correctamente.');
    }

    private function validar_datos(array $entrada, ?int $idExcluido = null): array
    {
        $validador = new Validator($entrada);
        $nombre = $validador->texto('nombre', 'El nombre del producto', 150, true);
        $descripcion = $validador->texto('descripcion', 'La descripción', 5000);
        $precio = $validador->decimal('precio', 'El precio', true);
        $categoriaId = $validador->entero('categoria_id', 'La categoría', 1, 2147483647, true);
        $disponible = array_key_exists('disponible', $entrada)
            ? $validador->booleano('disponible', 'La disponibilidad', true)
            : null;

        if (!Categoria::query()->whereKey($categoriaId)->exists()) {
            $validador->agregar_error('categoria_id', 'La categoría seleccionada no existe.');
        }

        $validador->verificar();

        $consulta = Producto::query()->where('nombre', $nombre);

        if ($idExcluido !== null) {
            $consulta->where('id', '!=', $idExcluido);
        }

        if ($consulta->exists()) {
            throw new ConflictException('Ya existe un producto con ese nombre.');
        }

        return [
            'nombre' => $nombre,
            'descripcion' => $descripcion,
            'precio' => $precio,
            'categoria_id' => $categoriaId,
            'disponible' => $disponible,
        ];
    }

    private function validar_disponibilidad(array $entrada): bool
    {
        $validador = new Validator($entrada);
        $disponible = $validador->booleano('disponible', 'La disponibilidad', true);
        $validador->verificar();

        return $disponible;
    }

    private function validar_filtros(Request $peticion): array
    {
        $entrada = [
            'categoria_id' => Peticion::consulta($peticion, 'categoria_id'),
            'disponible' => Peticion::consulta($peticion, 'disponible'),
            'buscar' => Peticion::consulta($peticion, 'buscar'),
        ];
        $validador = new Validator($entrada);

        $categoriaId = $entrada['categoria_id'] === null || trim($entrada['categoria_id']) === ''
            ? null
            : $validador->entero('categoria_id', 'La categoría', 1, 2147483647);

        $disponible = $entrada['disponible'] === null || trim($entrada['disponible']) === ''
            ? null
            : $validador->booleano('disponible', 'La disponibilidad');

        $buscar = $entrada['buscar'] === null || trim($entrada['buscar']) === ''
            ? null
            : $validador->texto('buscar', 'La búsqueda', 150);

        $validador->verificar();

        return ['categoria_id' => $categoriaId, 'disponible' => $disponible, 'buscar' => $buscar];
    }

    private function buscar(int $id): Producto
    {
        $producto = Producto::query()->find($id);

        if ($producto === null) {
            throw new NotFoundException('El producto solicitado no existe.');
        }

        return $producto;
    }
}
