<?php

declare(strict_types=1);

namespace App\Support;

use App\Config\Env;
use JsonException;

final class PedidoSnapshot
{
    public static function verificar(string $token, string $emisor, string $tipo): ?array
    {
        if (strlen($token) > 4096) {
            return null;
        }

        $partes = explode('.', $token);

        if (count($partes) !== 3 || $partes[0] !== 's1') {
            return null;
        }

        $secreto = Env::obtener('TOKEN_SECRET');

        if ($secreto === null || strlen($secreto) < 32) {
            throw new \RuntimeException('TOKEN_SECRET debe tener al menos 32 caracteres.');
        }

        $firmaEsperada = self::base64url(hash_hmac('sha256', $partes[1], $secreto, true));

        if (!hash_equals($firmaEsperada, $partes[2])) {
            return null;
        }

        $json = self::decodificar_base64url($partes[1]);

        if ($json === false) {
            return null;
        }

        try {
            $claims = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (
            !is_array($claims)
            || ($claims['iss'] ?? null) !== $emisor
            || ($claims['tipo'] ?? null) !== $tipo
            || !is_int($claims['exp'] ?? null)
            || $claims['exp'] <= time()
            || !is_array($claims['datos'] ?? null)
        ) {
            return null;
        }

        return $claims['datos'];
    }

    private static function base64url(string $valor): string
    {
        return rtrim(strtr(base64_encode($valor), '+/', '-_'), '=');
    }

    private static function decodificar_base64url(string $valor): string|false
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $valor)) {
            return false;
        }

        $relleno = (4 - strlen($valor) % 4) % 4;

        return base64_decode(strtr($valor, '-_', '+/') . str_repeat('=', $relleno), true);
    }
}
