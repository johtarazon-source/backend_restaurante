<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\AppException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\DetallePedido;
use App\Models\Pedido;
use App\Support\Decimal;
use App\Support\ErrorInterno;
use App\Support\Peticion;
use App\Support\PedidoSnapshot;
use App\Support\Respuesta;
use App\Support\Validator;
use DateTimeImmutable;
use PDOException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

use function App\Config\configurar_base_de_datos;

class PedidoController
{
    public function __construct()
    {
        try {
            configurar_base_de_datos();
        } catch (PDOException $excepcion) {
            ErrorInterno::registrar('ms-pedidos: base de datos no disponible', $excepcion);

            throw new AppException('El servicio de pedidos no está disponible en este momento.', 503);
        }
    }

    public function listar(Request $peticion, Response $respuesta): Response
    {
        $consulta = Pedido::query()->with('detalles');
        $filtros = $this->validar_filtros($peticion);

        if ($filtros['fecha'] !== null) {
            $consulta->where('fecha', $filtros['fecha']);
        }

        if ($filtros['mesa_id'] !== null) {
            $consulta->where('mesa_id', $filtros['mesa_id']);
        }

        if ($filtros['estado'] !== null) {
            $consulta->where('estado', $filtros['estado']);
        }

        $pedidos = $consulta->orderByDesc('fecha')->orderByDesc('hora')->orderByDesc('id')->get()
            ->map(fn (Pedido $pedido) => $pedido->to_array())
            ->all();

        return Respuesta::json($respuesta, 200, 'Pedidos consultados correctamente.', $pedidos);
    }

    public function obtener(Request $peticion, Response $respuesta, array $args): Response
    {
        $pedido = Pedido::query()->with('detalles')->find((int) $args['id']);

        if ($pedido === null) {
            throw new NotFoundException('El pedido solicitado no existe.');
        }

        return Respuesta::json($respuesta, 200, 'Pedido consultado correctamente.', $pedido->to_array());
    }

    public function crear(Request $peticion, Response $respuesta): Response
    {
        $entrada = Peticion::cuerpo($peticion);
        $validador = new Validator($entrada);
        $mesaId = $validador->entero('mesa_id', 'La mesa', 1, 2147483647, true);
        $mesaSnapshot = $validador->texto('mesa_snapshot', 'La instantánea de la mesa', 4096, true);
        $fecha = $validador->fecha('fecha', 'La fecha', true);
        $hora = $validador->hora('hora', 'La hora', true);
        $validador->verificar();

        $this->validar_snapshot_mesa($mesaId, $mesaSnapshot);
        $this->validar_momento($fecha, $hora);
        $items = $this->validar_items($entrada['items'] ?? null);

        try {
            $pedido = Pedido::query()->getConnection()->transaction(function () use (
                $mesaId,
                $fecha,
                $hora,
                $items
            ): Pedido {
                $pedido = Pedido::create([
                    'mesa_id' => $mesaId,
                    'fecha' => $fecha,
                    'hora' => $hora,
                    'subtotal' => '0.00',
                    'total' => '0.00',
                    'estado' => 'pendiente',
                ]);

                $totalCentavos = 0;

                foreach ($items as $productoId => $item) {
                    $cantidad = $item['cantidad'];
                    $subtotalCentavos = Decimal::aCentavos($item['precio_unitario']) * $cantidad;
                    $totalCentavos += $subtotalCentavos;

                    DetallePedido::create([
                        'pedido_id' => $pedido->id,
                        'producto_id' => $productoId,
                        'nombre_producto' => $item['nombre_producto'],
                        'cantidad' => $cantidad,
                        'precio_unitario' => $item['precio_unitario'],
                        'subtotal' => Decimal::desdeCentavos($subtotalCentavos),
                    ]);
                }

                $this->validar_total($totalCentavos);
                $pedido->subtotal = Decimal::desdeCentavos($totalCentavos);
                $pedido->total = Decimal::desdeCentavos($totalCentavos);
                $pedido->save();

                return $pedido;
            });
        } catch (PDOException $excepcion) {
            ErrorInterno::registrar('ms-pedidos: no se pudo crear el pedido', $excepcion);

            throw new AppException('El servicio de pedidos no está disponible en este momento.', 503);
        }

        $pedido->load('detalles');

        return Respuesta::json($respuesta, 201, 'Pedido creado correctamente.', $pedido->to_array());
    }

    public function agregar_item(Request $peticion, Response $respuesta, array $args): Response
    {
        $pedido = $this->buscar((int) $args['id']);
        $this->validar_pedido_pendiente($pedido);

        $entrada = Peticion::cuerpo($peticion);
        $validador = new Validator($entrada);
        $productoId = $validador->entero('producto_id', 'El producto', 1, 2147483647, true);
        $cantidad = $validador->entero('cantidad', 'La cantidad', 1, 100, true);
        $validador->verificar();
        $producto = $this->validar_producto_snapshot($entrada, $productoId);

        $pedido = Pedido::query()->getConnection()->transaction(function () use (
            $pedido,
            $producto,
            $productoId,
            $cantidad
        ): Pedido {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $this->validar_pedido_pendiente($pedido);

            $detalle = DetallePedido::query()
                ->where('pedido_id', $pedido->id)
                ->where('producto_id', $productoId)
                ->first();

            if ($detalle === null) {
                $subtotalCentavos = Decimal::aCentavos($producto['precio_unitario']) * $cantidad;
                DetallePedido::create([
                    'pedido_id' => $pedido->id,
                    'producto_id' => $productoId,
                    'nombre_producto' => $producto['nombre_producto'],
                    'cantidad' => $cantidad,
                    'precio_unitario' => $producto['precio_unitario'],
                    'subtotal' => Decimal::desdeCentavos($subtotalCentavos),
                ]);
            } else {
                $nuevaCantidad = (int) $detalle->cantidad + $cantidad;

                if ($nuevaCantidad > 100) {
                    throw new ValidationException(['cantidad' => 'La cantidad total del producto no puede superar 100.']);
                }

                $detalle->cantidad = $nuevaCantidad;
                $detalle->subtotal = Decimal::desdeCentavos(
                    Decimal::aCentavos((string) $detalle->precio_unitario) * $nuevaCantidad
                );
                $detalle->save();
            }

            $this->recalcular($pedido);

            return $pedido;
        });

        $pedido->load('detalles');

        return Respuesta::json($respuesta, 201, 'Ítem agregado correctamente.', $pedido->to_array());
    }

    public function modificar_item(Request $peticion, Response $respuesta, array $args): Response
    {
        $pedido = $this->buscar((int) $args['id']);
        $this->validar_pedido_pendiente($pedido);

        $validador = new Validator(Peticion::cuerpo($peticion));
        $cantidad = $validador->entero('cantidad', 'La cantidad', 1, 100, true);
        $validador->verificar();

        $pedido = Pedido::query()->getConnection()->transaction(function () use ($pedido, $args, $cantidad): Pedido {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $this->validar_pedido_pendiente($pedido);

            $detalle = DetallePedido::query()
                ->where('pedido_id', $pedido->id)
                ->whereKey((int) $args['detalleId'])
                ->first();

            if ($detalle === null) {
                throw new NotFoundException('El ítem solicitado no existe.');
            }

            $detalle->cantidad = $cantidad;
            $detalle->subtotal = Decimal::desdeCentavos(
                Decimal::aCentavos((string) $detalle->precio_unitario) * $cantidad
            );
            $detalle->save();
            $this->recalcular($pedido);

            return $pedido;
        });

        $pedido->load('detalles');

        return Respuesta::json($respuesta, 200, 'Ítem actualizado correctamente.', $pedido->to_array());
    }

    public function eliminar_item(Request $peticion, Response $respuesta, array $args): Response
    {
        $pedido = $this->buscar((int) $args['id']);
        $this->validar_pedido_pendiente($pedido);

        $pedido = Pedido::query()->getConnection()->transaction(function () use ($pedido, $args): Pedido {
            $pedido = Pedido::query()->whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $this->validar_pedido_pendiente($pedido);

            $detalle = DetallePedido::query()
                ->where('pedido_id', $pedido->id)
                ->whereKey((int) $args['detalleId'])
                ->first();

            if ($detalle === null) {
                throw new NotFoundException('El ítem solicitado no existe.');
            }

            $detalle->delete();
            $this->recalcular($pedido);

            return $pedido;
        });

        $pedido->load('detalles');

        return Respuesta::json($respuesta, 200, 'Ítem eliminado correctamente.', $pedido->to_array());
    }

    public function cambiar_estado(Request $peticion, Response $respuesta, array $args): Response
    {
        $pedido = $this->buscar((int) $args['id']);
        $validador = new Validator(Peticion::cuerpo($peticion));
        $estado = $validador->opcion('estado', 'El estado', Pedido::ESTADOS, true);
        $validador->verificar();

        $pedido->estado = $estado;
        $pedido->save();
        $pedido->load('detalles');

        return Respuesta::json($respuesta, 200, 'Estado del pedido actualizado correctamente.', $pedido->to_array());
    }

    private function validar_items(mixed $items): array
    {
        if (!is_array($items) || !array_is_list($items) || $items === []) {
            throw new ValidationException(['items' => 'Debe incluir al menos un producto.']);
        }

        if (count($items) > 100) {
            throw new ValidationException(['items' => 'Un pedido no puede incluir más de 100 productos.']);
        }

        $errores = [];
        $normalizados = [];

        foreach ($items as $indice => $item) {
            if (!is_array($item)) {
                $errores["items.{$indice}"] = 'Cada ítem debe ser un objeto.';
                continue;
            }

            $validador = new Validator($item);
            $productoId = $validador->entero('producto_id', 'El producto', 1, 2147483647, true);
            $cantidad = $validador->entero('cantidad', 'La cantidad', 1, 100, true);

            try {
                $validador->verificar();
                $producto = $this->validar_producto_snapshot($item, $productoId);
            } catch (ValidationException $excepcion) {
                foreach (($excepcion->get_errores() ?? []) as $campo => $mensaje) {
                    $errores["items.{$indice}.{$campo}"] = $mensaje;
                }

                continue;
            }

            if (isset($normalizados[$productoId])) {
                if (
                    $normalizados[$productoId]['nombre_producto'] !== $producto['nombre_producto']
                    || $normalizados[$productoId]['precio_unitario'] !== $producto['precio_unitario']
                ) {
                    $errores["items.{$indice}"] = 'Los datos del mismo producto deben coincidir en todo el pedido.';
                    continue;
                }

                $normalizados[$productoId]['cantidad'] += $cantidad;
            } else {
                $normalizados[$productoId] = $producto + ['cantidad' => $cantidad];
            }
        }

        foreach ($normalizados as $producto) {
            if ($producto['cantidad'] > 100) {
                $errores['items'] = 'La cantidad total de un producto no puede superar 100.';
            }
        }

        if ($errores !== []) {
            throw new ValidationException($errores);
        }

        return $normalizados;
    }

    private function validar_momento(string $fecha, string $hora): void
    {
        $momento = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $fecha . ' ' . $hora);

        if ($momento === false || $momento < new DateTimeImmutable('now')) {
            throw new ValidationException(['fecha' => 'La fecha y hora del pedido no pueden estar en el pasado.']);
        }
    }

    private function validar_total(int $centavos): void
    {
        if ($centavos > Decimal::aCentavos('99999999.99')) {
            throw new ValidationException(['items' => 'El total del pedido no puede superar 99999999.99.']);
        }
    }

    private function validar_snapshot_mesa(int $mesaId, string $token): void
    {
        $datos = PedidoSnapshot::verificar($token, 'ms-reservas', 'mesa');

        if (
            $datos === null
            || !is_int($datos['id'] ?? null)
            || $datos['id'] !== $mesaId
            || !in_array($datos['estado'] ?? null, ['disponible', 'reservada', 'ocupada'], true)
        ) {
            throw new ValidationException(['mesa_snapshot' => 'La instantánea de la mesa es inválida, venció o no corresponde a la mesa.']);
        }
    }

    private function validar_producto_snapshot(array $entrada, int $productoId): array
    {
        $validador = new Validator($entrada);
        $token = $validador->texto('producto_snapshot', 'La instantánea del producto', 4096, true);
        $validador->verificar();
        $datos = PedidoSnapshot::verificar((string) $token, 'ms-productos', 'producto');

        if (
            $datos === null
            || !is_int($datos['id'] ?? null)
            || $datos['id'] !== $productoId
            || ($datos['disponible'] ?? null) !== true
            || !is_string($datos['nombre_producto'] ?? null)
            || mb_strlen($datos['nombre_producto']) > 150
            || !is_string($datos['precio_unitario'] ?? null)
        ) {
            throw new ValidationException(['producto_snapshot' => 'La instantánea del producto es inválida, venció o no corresponde al producto.']);
        }

        $precio = Decimal::normalizar($datos['precio_unitario']);

        if ($precio === null || Decimal::aCentavos($precio) <= 0) {
            throw new ValidationException(['producto_snapshot' => 'La instantánea contiene un precio inválido.']);
        }

        return ['nombre_producto' => $datos['nombre_producto'], 'precio_unitario' => $precio];
    }

    private function validar_filtros(Request $peticion): array
    {
        $entrada = [
            'fecha' => Peticion::consulta($peticion, 'fecha'),
            'mesa_id' => Peticion::consulta($peticion, 'mesa_id'),
            'estado' => Peticion::consulta($peticion, 'estado'),
        ];
        $validador = new Validator($entrada);

        $fecha = $entrada['fecha'] === null || trim($entrada['fecha']) === ''
            ? null
            : $validador->fecha('fecha', 'La fecha');

        $mesaId = $entrada['mesa_id'] === null || trim($entrada['mesa_id']) === ''
            ? null
            : $validador->entero('mesa_id', 'La mesa', 1, 2147483647);

        $estado = $entrada['estado'] === null || trim($entrada['estado']) === ''
            ? null
            : $validador->opcion('estado', 'El estado', Pedido::ESTADOS);

        $validador->verificar();

        return ['fecha' => $fecha, 'mesa_id' => $mesaId, 'estado' => $estado];
    }

    private function validar_pedido_pendiente(Pedido $pedido): void
    {
        if ($pedido->estado !== 'pendiente') {
            throw new ConflictException('Solo se pueden modificar los ítems de un pedido pendiente.');
        }
    }

    private function recalcular(Pedido $pedido): void
    {
        $totalCentavos = 0;

        foreach (DetallePedido::query()->where('pedido_id', $pedido->id)->get() as $detalle) {
            $totalCentavos += Decimal::aCentavos((string) $detalle->subtotal);
        }

        $this->validar_total($totalCentavos);
        $pedido->subtotal = Decimal::desdeCentavos($totalCentavos);
        $pedido->total = Decimal::desdeCentavos($totalCentavos);
        $pedido->save();
    }

    private function buscar(int $id): Pedido
    {
        $pedido = Pedido::query()->find($id);

        if ($pedido === null) {
            throw new NotFoundException('El pedido solicitado no existe.');
        }

        return $pedido;
    }
}
