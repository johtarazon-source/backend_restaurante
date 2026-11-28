<?php

declare(strict_types=1);

namespace App\Support;

use PDOException;
use Throwable;

/**
 * Registra errores inesperados sin incluir mensajes SQL, bindings ni datos de la peticion.
 */
final class ErrorInterno
{
    public static function registrar(string $contexto, Throwable $excepcion): string
    {
        $identificador = bin2hex(random_bytes(8));
        $sqlstate = $excepcion instanceof PDOException ? (string) $excepcion->getCode() : '';
        $codigoDriver = $excepcion instanceof PDOException ? (string) ($excepcion->errorInfo[1] ?? '') : '';
        $codigo = (string) $excepcion->getCode();

        error_log(sprintf(
            '%s error_id=%s tipo=%s sqlstate=%s driver=%s codigo=%s',
            $contexto,
            $identificador,
            get_class($excepcion),
            $sqlstate,
            $codigoDriver,
            $codigo
        ));

        return $identificador;
    }
}
