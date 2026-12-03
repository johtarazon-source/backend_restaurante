<?php

declare(strict_types=1);

namespace App\Support;

use App\Config\Env;
use JsonException;
use RuntimeException;

final class PedidoSnapshot
{
    private const DURACION_SEGUNDOS = 60;

    public static function emitir(string $tipo, array $datos): string
    {
        $claims = [
            'iss' => 'ms-productos',
            'tipo' => $tipo,
            'exp' => time() + self::DURACION_SEGUNDOS,
            'datos' => $datos,
        ];

        try {
            $contenido = self::base64url(json_encode($claims, JSON_THROW_ON_ERROR));
        } catch (JsonException $excepcion) {
            throw new RuntimeException('No se pudo serializar la instantánea del pedido.', 0, $excepcion);
        }

        return 's1.' . $contenido . '.' . self::base64url(hash_hmac('sha256', $contenido, self::secreto(), true));
    }

    private static function secreto(): string
    {
        $secreto = Env::obtener('TOKEN_SECRET');

        if ($secreto === null || strlen($secreto) < 32) {
            throw new RuntimeException('TOKEN_SECRET debe tener al menos 32 caracteres.');
        }

        return $secreto;
    }

    private static function base64url(string $valor): string
    {
        return rtrim(strtr(base64_encode($valor), '+/', '-_'), '=');
    }
}
