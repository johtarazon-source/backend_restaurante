<?php

declare(strict_types=1);

namespace App\Support;

use App\Config\Env;
use App\Exceptions\AppException;
use JsonException;
use RuntimeException;

final class Token
{
    private const DURACION_SEGUNDOS = 28800;

    public static function emitir(array $usuario): array
    {
        $ahora = time();
        $jti = self::uuid();
        $claims = [
            'iss' => 'ms-auth',
            'sub' => (int) $usuario['id'],
            'iat' => $ahora,
            'exp' => $ahora + self::DURACION_SEGUNDOS,
            'jti' => $jti,
            'usuario' => $usuario,
        ];

        try {
            $contenido = self::base64url(json_encode($claims, JSON_THROW_ON_ERROR));
        } catch (JsonException $excepcion) {
            throw new RuntimeException('No se pudo serializar el token de autenticación.', 0, $excepcion);
        }

        $firma = self::base64url(hash_hmac('sha256', $contenido, self::secreto(), true));

        return ['token' => "v1.{$contenido}.{$firma}", 'jti' => $jti];
    }

    public static function verificar(string $token): ?array
    {
        if (strlen($token) > 4096) {
            return null;
        }

        $partes = explode('.', $token);

        if (count($partes) !== 3 || $partes[0] !== 'v1') {
            return null;
        }

        $firmaEsperada = self::base64url(hash_hmac('sha256', $partes[1], self::secreto(), true));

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
            || ($claims['iss'] ?? null) !== 'ms-auth'
            || !is_int($claims['sub'] ?? null)
            || !is_int($claims['iat'] ?? null)
            || !is_int($claims['exp'] ?? null)
            || $claims['iat'] > time()
            || $claims['exp'] <= time()
            || $claims['exp'] <= $claims['iat']
            || !is_string($claims['jti'] ?? null)
            || !preg_match('/^[0-9a-f-]{36}$/', $claims['jti'])
            || !is_array($claims['usuario'] ?? null)
            || (int) ($claims['usuario']['id'] ?? 0) !== $claims['sub']
        ) {
            return null;
        }

        foreach (['nombre', 'correo', 'usuario', 'rol'] as $campo) {
            if (!is_string($claims['usuario'][$campo] ?? null)) {
                return null;
            }
        }

        return $claims;
    }

    private static function secreto(): string
    {
        $secreto = Env::obtener('TOKEN_SECRET');

        if ($secreto === null || strlen($secreto) < 32) {
            throw new AppException('TOKEN_SECRET debe tener al menos 32 caracteres y ser igual en los cuatro microservicios.', 503);
        }

        return $secreto;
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

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-'
            . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
}
