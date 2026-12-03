<?php

namespace App\Controllers;

use App\Exceptions\AppException;
use App\Exceptions\UnauthorizedException;
use App\Models\SesionRevocada;
use App\Support\ErrorInterno;
use App\Support\Peticion;
use App\Support\Respuesta;
use App\Support\Token;
use PDOException;

use function App\Config\configurar_base_de_datos;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * GET /sesion — devuelve el usuario autenticado por el middleware Auth (útil para comprobar el token).
 */
class SesionController
{
    public function __invoke(Request $peticion, Response $respuesta): Response
    {
        return Respuesta::json($respuesta, 200, 'Token válido.', ['usuario' => $peticion->getAttribute('usuario')]);
    }

    public function cerrar(Request $peticion, Response $respuesta): Response
    {
        $token = Peticion::token($peticion);
        $claims = $token === '' ? null : Token::verificar($token);

        if ($claims === null) {
            throw new UnauthorizedException('Falta un token Bearer válido para cerrar la sesión.');
        }

        try {
            configurar_base_de_datos();
            SesionRevocada::query()->where('expires_at', '<=', date('Y-m-d H:i:s'))->delete();
            SesionRevocada::query()->insertOrIgnore([
                'jti' => $claims['jti'],
                'expires_at' => date('Y-m-d H:i:s', $claims['exp']),
            ]);
        } catch (PDOException $excepcion) {
            ErrorInterno::registrar('Sesion: no se pudo revocar el token localmente', $excepcion);

            throw new AppException('No se pudo cerrar la sesión en este servicio.', 503);
        }

        return Respuesta::json($respuesta, 200, 'Sesión cerrada en este servicio.');
    }
}
