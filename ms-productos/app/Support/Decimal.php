<?php

declare(strict_types=1);

namespace App\Support;

final class Decimal
{
    public static function normalizar(string $valor): ?string
    {
        $valor = str_replace(',', '.', trim($valor));

        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $valor)) {
            return null;
        }

        [$entero, $decimal] = array_pad(explode('.', $valor, 2), 2, '');
        $entero = ltrim($entero, '0');
        $entero = $entero === '' ? '0' : $entero;
        $decimal = rtrim($decimal, '0');

        return $entero . ($decimal === '' ? '' : '.' . $decimal);
    }

    public static function aCentavos(string $valor): int
    {
        $normalizado = self::normalizar($valor);

        if ($normalizado === null) {
            throw new \InvalidArgumentException('El valor decimal no es válido.');
        }

        [$entero, $decimal] = array_pad(explode('.', $normalizado, 2), 2, '');
        $decimal = str_pad($decimal, 2, '0');

        return ((int) $entero * 100) + (int) $decimal;
    }

    public static function desdeCentavos(int $centavos): string
    {
        $signo = $centavos < 0 ? '-' : '';
        $absoluto = abs($centavos);

        return $signo . intdiv($absoluto, 100) . '.' . str_pad((string) ($absoluto % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function esPositivo(string $valor): bool
    {
        $normalizado = self::normalizar($valor);

        return $normalizado !== null && self::aCentavos($normalizado) > 0;
    }
}
