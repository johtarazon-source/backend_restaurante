<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\AppException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Support\ErrorInterno;
use App\Support\Peticion;
use App\Support\Respuesta;
use App\Support\Validator;
use DateTimeImmutable;
use Illuminate\Database\Capsule\Manager as Capsule;
use PDOException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

use function App\Config\configurar_base_de_datos;

class ReservaController
{
    public function __construct()
    {
        try {
            configurar_base_de_datos();
        } catch (PDOException $excepcion) {
            ErrorInterno::registrar('ms-reservas: base de datos no disponible', $excepcion);

            throw new AppException('El servicio de reservas no está disponible en este momento.', 503);
        }
    }

    public function listar(Request $peticion, Response $respuesta): Response
    {
        $consulta = Reserva::query()->with('mesa')->orderByDesc('fecha')->orderByDesc('hora')->orderByDesc('id');
        $filtros = $this->validar_filtros($peticion);

        if ($filtros['fecha'] !== null) {
            $consulta->where('fecha', $filtros['fecha']);
        }

        if ($filtros['cliente'] !== null) {
            $consulta->where('nombre_cliente', 'LIKE', '%' . $filtros['cliente'] . '%');
        }

        if ($filtros['estado'] !== null) {
            $consulta->where('estado', $filtros['estado']);
        }

        $reservas = $consulta->get()->map(fn (Reserva $reserva) => $this->formatear($reserva))->all();

        return Respuesta::json($respuesta, 200, 'Reservas consultadas correctamente.', $reservas);
    }

    public function obtener(Request $peticion, Response $respuesta, array $args): Response
    {
        $reserva = Reserva::query()->with('mesa')->find((int) $args['id']);

        if ($reserva === null) {
            throw new NotFoundException('La reserva solicitada no existe.');
        }

        return Respuesta::json($respuesta, 200, 'Reserva consultada correctamente.', $this->formatear($reserva));
    }

    public function crear(Request $peticion, Response $respuesta): Response
    {
        $datos = $this->validar_datos(Peticion::cuerpo($peticion));
        $this->validar_momento($datos['fecha'], $datos['hora']);

        $reserva = Capsule::connection()->transaction(function () use ($datos): Reserva {
            $mesa = $this->bloquear_mesa($datos['mesa_id']);
            $this->validar_mesa($mesa, $datos['cantidad_personas']);
            $this->verificar_solapamiento($datos, null);

            return Reserva::create($datos + ['estado' => 'pendiente']);
        });

        $reserva->load('mesa');

        return Respuesta::json($respuesta, 201, 'Reserva creada correctamente.', $this->formatear($reserva));
    }

    public function editar(Request $peticion, Response $respuesta, array $args): Response
    {
        $reserva = $this->buscar((int) $args['id']);
        $datos = $this->validar_datos(Peticion::cuerpo($peticion));
        $this->validar_momento($datos['fecha'], $datos['hora']);

        $reserva = Capsule::connection()->transaction(function () use ($reserva, $datos): Reserva {
            $mesa = $this->bloquear_mesa($datos['mesa_id']);
            $this->validar_mesa($mesa, $datos['cantidad_personas']);

            if (in_array($reserva->estado, ['pendiente', 'confirmada'], true)) {
                $this->verificar_solapamiento($datos, (int) $reserva->id);
            }

            $reserva->nombre_cliente = $datos['nombre_cliente'];
            $reserva->telefono_cliente = $datos['telefono_cliente'];
            $reserva->cantidad_personas = $datos['cantidad_personas'];
            $reserva->fecha = $datos['fecha'];
            $reserva->hora = $datos['hora'];
            $reserva->observaciones = $datos['observaciones'];
            $reserva->mesa_id = $datos['mesa_id'];
            $reserva->save();

            return $reserva;
        });

        $reserva->load('mesa');

        return Respuesta::json($respuesta, 200, 'Reserva actualizada correctamente.', $this->formatear($reserva));
    }

    public function cambiar_estado(Request $peticion, Response $respuesta, array $args): Response
    {
        $reserva = $this->buscar((int) $args['id']);
        $validador = new Validator(Peticion::cuerpo($peticion));
        $estado = $validador->opcion('estado', 'El estado', Reserva::ESTADOS, true);
        $validador->verificar();

        $reserva = Capsule::connection()->transaction(function () use ($reserva, $estado): Reserva {
            if (in_array($estado, ['pendiente', 'confirmada'], true)
                && !in_array($reserva->estado, ['pendiente', 'confirmada'], true)) {
                $mesa = $this->bloquear_mesa((int) $reserva->mesa_id);
                $this->validar_mesa($mesa, (int) $reserva->cantidad_personas);
                $this->verificar_solapamiento([
                    'fecha' => $reserva->fecha,
                    'hora' => $reserva->hora,
                ], (int) $reserva->id);
            }

            $reserva->estado = $estado;
            $reserva->save();

            return $reserva;
        });

        $reserva->load('mesa');

        return Respuesta::json($respuesta, 200, 'Estado de la reserva actualizado correctamente.', $this->formatear($reserva));
    }

    public function listar_mesas_disponibles(Request $peticion, Response $respuesta): Response
    {
        $validador = new Validator([
            'fecha' => Peticion::consulta($peticion, 'fecha'),
            'hora' => Peticion::consulta($peticion, 'hora'),
            'cantidad_personas' => Peticion::consulta($peticion, 'cantidad_personas'),
        ]);
        $fecha = $validador->fecha('fecha', 'La fecha', true);
        $hora = $validador->hora('hora', 'La hora', true);
        $personas = $validador->entero('cantidad_personas', 'La cantidad de personas', 1, 100, true);
        $validador->verificar();

        $this->validar_momento($fecha, $hora);

        $mesas = Mesa::query()
            ->where('estado', '!=', 'fuera_servicio')
            ->where('capacidad', '>=', $personas)
            ->orderBy('numero')
            ->get();

        $disponibles = $mesas->reject(function (Mesa $mesa) use ($fecha, $hora): bool {
            return $this->mesa_tiene_solapamiento((int) $mesa->id, $fecha, $hora);
        })->map(fn (Mesa $mesa) => $mesa->to_array())->values()->all();

        return Respuesta::json($respuesta, 200, 'Mesas disponibles consultadas correctamente.', $disponibles);
    }

    private function validar_datos(array $entrada): array
    {
        $validador = new Validator($entrada);
        $nombre = $validador->texto('nombre_cliente', 'El nombre del cliente', 150, true);
        $telefono = $validador->texto('telefono_cliente', 'El teléfono del cliente', 30, true);
        $personas = $validador->entero('cantidad_personas', 'La cantidad de personas', 1, 100, true);
        $fecha = $validador->fecha('fecha', 'La fecha', true);
        $hora = $validador->hora('hora', 'La hora', true);
        $mesaId = $validador->entero('mesa_id', 'La mesa', 1, 2147483647, true);
        $observaciones = $validador->texto('observaciones', 'Las observaciones', 2000);
        $validador->verificar();

        return [
            'nombre_cliente' => $nombre,
            'telefono_cliente' => $telefono,
            'cantidad_personas' => $personas,
            'fecha' => $fecha,
            'hora' => $hora,
            'observaciones' => $observaciones,
            'mesa_id' => $mesaId,
        ];
    }

    private function validar_filtros(Request $peticion): array
    {
        $entrada = [
            'fecha' => Peticion::consulta($peticion, 'fecha'),
            'cliente' => Peticion::consulta($peticion, 'cliente'),
            'estado' => Peticion::consulta($peticion, 'estado'),
        ];
        $validador = new Validator($entrada);

        $fecha = $entrada['fecha'] === null || trim($entrada['fecha']) === ''
            ? null
            : $validador->fecha('fecha', 'La fecha');

        $cliente = $entrada['cliente'] === null || trim($entrada['cliente']) === ''
            ? null
            : $validador->texto('cliente', 'El cliente', 150);

        $estado = $entrada['estado'] === null || trim($entrada['estado']) === ''
            ? null
            : $validador->opcion('estado', 'El estado', Reserva::ESTADOS);

        $validador->verificar();

        return ['fecha' => $fecha, 'cliente' => $cliente, 'estado' => $estado];
    }

    private function validar_momento(string $fecha, string $hora): void
    {
        $momento = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $fecha . ' ' . $hora);

        if ($momento === false || $momento < new DateTimeImmutable('now')) {
            throw new ValidationException(['fecha' => 'La fecha y hora de la reserva no pueden estar en el pasado.']);
        }
    }

    private function bloquear_mesa(int $mesaId): Mesa
    {
        $mesa = Mesa::query()->whereKey($mesaId)->lockForUpdate()->first();

        if ($mesa === null) {
            throw new ValidationException(['mesa_id' => 'La mesa seleccionada no existe.']);
        }

        return $mesa;
    }

    private function validar_mesa(Mesa $mesa, int $personas): void
    {
        if ($mesa->estado === 'fuera_servicio') {
            throw new ValidationException(['mesa_id' => 'La mesa seleccionada está fuera de servicio.']);
        }

        if ((int) $mesa->capacidad < $personas) {
            throw new ValidationException([
                'cantidad_personas' => "La mesa tiene una capacidad de {$mesa->capacidad} personas.",
            ]);
        }
    }

    private function verificar_solapamiento(array $datos, ?int $reservaExcluida): void
    {
        if ($this->mesa_tiene_solapamiento(
            (int) $datos['mesa_id'],
            $datos['fecha'],
            $datos['hora'],
            $reservaExcluida
        )) {
            throw new ConflictException('La mesa ya tiene una reserva en ese horario.');
        }
    }

    private function mesa_tiene_solapamiento(
        int $mesaId,
        string $fecha,
        string $hora,
        ?int $reservaExcluida = null
    ): bool {
        $inicio = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $fecha . ' ' . $hora);

        if ($inicio === false) {
            return false;
        }

        $fin = $inicio->modify('+' . $this->duracionReserva() . ' minutes');
        $consulta = Reserva::query()
            ->where('mesa_id', $mesaId)
            ->whereIn('estado', ['pendiente', 'confirmada']);

        if ($reservaExcluida !== null) {
            $consulta->where('id', '!=', $reservaExcluida);
        }

        foreach ($consulta->get() as $reserva) {
            $otraInicio = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                $reserva->fecha . ' ' . $reserva->hora
            );

            if ($otraInicio === false) {
                continue;
            }

            $otraFin = $otraInicio->modify('+' . $this->duracionReserva() . ' minutes');

            if ($otraInicio < $fin && $otraFin > $inicio) {
                return true;
            }
        }

        return false;
    }

    private function duracionReserva(): int
    {
        return max(1, (int) \App\Config\Env::obtener('RESERVA_DURACION_MINUTOS', '120'));
    }

    private function buscar(int $id): Reserva
    {
        $reserva = Reserva::query()->find($id);

        if ($reserva === null) {
            throw new NotFoundException('La reserva solicitada no existe.');
        }

        return $reserva;
    }

    private function formatear(Reserva $reserva): array
    {
        $datos = $reserva->to_array();
        $datos['mesa'] = $reserva->mesa?->to_array();

        return $datos;
    }
}
