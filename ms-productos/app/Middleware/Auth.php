<?php

namespace App\Middleware;

use App\Exceptions\AppException;
use App\Exceptions\UnauthorizedException;
use App\Models\SesionRevocada;
use App\Support\Token;
use App\Support\ErrorInterno;
use App\Support\Peticion;
use PDOException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;

use function App\Config\configurar_base_de_datos;

/**
 * Verifica localmente la firma del token y su lista de revocación en la base propia del servicio.
 */
class Auth
{
    public function __invoke(Request $peticion, RequestHandler $manejador): Response
    {
        $token = Peticion::token($peticion);

        if ($token === '') {
            throw new UnauthorizedException('Falta el token de autenticación (Authorization: Bearer <token>).');
        }

        $claims = Token::verificar($token);

        if ($claims === null) {
            throw new UnauthorizedException('Token inválido o sesión no activa.');
        }

        try {
            configurar_base_de_datos();
            $revocado = SesionRevocada::query()
                ->where('jti', $claims['jti'])
                ->where('expires_at', '>', date('Y-m-d H:i:s'))
                ->exists();
        } catch (PDOException $excepcion) {
            ErrorInterno::registrar('Auth: base de datos propia no disponible', $excepcion);

            throw new AppException('El servicio no está disponible en este momento.', 503);
        }

        if ($revocado) {
            throw new UnauthorizedException('La sesión fue cerrada en este servicio.');
        }

        return $manejador->handle(
            $peticion
                ->withAttribute('usuario', $claims['usuario'])
                ->withAttribute('token_claims', $claims)
        );
    }
}
