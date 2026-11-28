<?php

namespace App\Support;

use App\Exceptions\AppException;
use Psr\Http\Message\ServerRequestInterface as Request;

class Peticion
{
    /** Token Bearer de la cabecera Authorization ('' si no viene o el esquema no es Bearer). */
    public static function token(Request $peticion): string
    {
        $partes = preg_split('/\s+/', trim($peticion->getHeaderLine('Authorization')), 2);

        if ($partes === false || count($partes) !== 2 || strcasecmp($partes[0], 'Bearer') !== 0) {
            return '';
        }

        return trim($partes[1]);
    }

    /** Cuerpo JSON (o formulario) como arreglo; 400 si no es un JSON válido. */
    public static function cuerpo(Request $peticion): array
    {
        $cuerpo_crudo = (string) $peticion->getBody();
        $tipo_contenido = strtolower(trim(explode(';', $peticion->getHeaderLine('Content-Type'))[0]));
        $cuerpo_interpretado = null;

        if ($tipo_contenido === 'application/json' || str_ends_with($tipo_contenido, '+json')) {
            $datos = json_decode($cuerpo_crudo, true);
            $cuerpo_interpretado = is_array($datos) ? $datos : null;
        } elseif ($tipo_contenido === 'application/x-www-form-urlencoded') {
            parse_str($cuerpo_crudo, $cuerpo_interpretado);
        }

        if ($cuerpo_interpretado === null && trim($cuerpo_crudo) !== '') {
            throw new AppException('El cuerpo de la solicitud no es un JSON válido (UTF-8).', 400);
        }

        return (array) $cuerpo_interpretado;
    }

    /** Parámetro de query como texto (ignora arreglos); null si no viene. */
    public static function consulta(Request $peticion, string $nombre): ?string
    {
        $valor = $peticion->getQueryParams()[$nombre] ?? null;

        return is_string($valor) ? $valor : null;
    }
}
