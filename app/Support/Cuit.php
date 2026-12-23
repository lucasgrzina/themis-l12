<?php

namespace App\Support;

/**
 * Utilidades para CUIT/CUIL argentino: normalizacion, validacion (digito verificador modulo 11),
 * formato y derivacion de datos que el numero ya contiene (DNI y personeria).
 */
class Cuit
{
    /** Deja solo los 11 digitos del CUIT. */
    public static function digitos(?string $cuit): string
    {
        return preg_replace('/\D+/', '', (string) $cuit);
    }

    /** Valida 11 digitos + digito verificador (modulo 11). */
    public static function esValido(?string $cuit): bool
    {
        $d = self::digitos($cuit);
        if (strlen($d) !== 11) {
            return false;
        }
        $mult = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
        $suma = 0;
        for ($i = 0; $i < 10; $i++) {
            $suma += ((int) $d[$i]) * $mult[$i];
        }
        $resto = $suma % 11;
        $verif = $resto === 0 ? 0 : ($resto === 1 ? 9 : 11 - $resto);

        return $verif === (int) $d[10];
    }

    /** Formatea 11 digitos como NN-NNNNNNNN-N. Si no son 11 digitos, devuelve lo recibido. */
    public static function formatear(?string $cuit): string
    {
        $d = self::digitos($cuit);
        if (strlen($d) !== 11) {
            return (string) $cuit;
        }

        return substr($d, 0, 2) . '-' . substr($d, 2, 8) . '-' . substr($d, 10, 1);
    }

    /**
     * Personeria segun el prefijo del CUIT: 20/23/24/27 (y 25/26) = persona fisica (H);
     * 30/33/34 = persona juridica (J). Devuelve 'H', 'J' o null si no se puede determinar.
     */
    public static function personeria(?string $cuit): ?string
    {
        $d = self::digitos($cuit);
        if (strlen($d) !== 11) {
            return null;
        }
        $pre = substr($d, 0, 2);
        if (in_array($pre, ['20', '23', '24', '25', '26', '27'], true)) {
            return 'H';
        }
        if (in_array($pre, ['30', '33', '34'], true)) {
            return 'J';
        }

        return null;
    }

    /**
     * Para una persona fisica, el DNI son los 8 digitos centrales del CUIT (sin ceros a la izquierda).
     * Devuelve null para personeria juridica o CUIT invalido.
     */
    public static function dni(?string $cuit): ?string
    {
        $d = self::digitos($cuit);
        if (strlen($d) !== 11 || self::personeria($d) !== 'H') {
            return null;
        }

        return (string) (int) substr($d, 2, 8);
    }
}
