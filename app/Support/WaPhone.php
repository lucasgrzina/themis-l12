<?php

namespace App\Support;

/**
 * Normalizacion de telefonos de WhatsApp (E.164) y clave de matching contra clientes.telefonos.
 * WhatsApp identifica a cada contacto por 'wa_id' = numero internacional sin '+'. Para Argentina
 * suele venir como 549XXXXXXXXXX (incluye el 9 de celular).
 */
class WaPhone
{
    /** Solo digitos. */
    public static function digitos(?string $valor): string
    {
        return preg_replace('/\D+/', '', (string) $valor);
    }

    /** E.164 (agrega '+') a partir de un wa_id o telefono. */
    public static function e164(?string $valor): string
    {
        $d = self::digitos($valor);
        return $d ? '+' . $d : '';
    }

    /**
     * Clave de comparacion: ultimos 10 digitos (numero nacional AR sin pais ni '9' de celular).
     * Permite cruzar un wa_id contra telefonos cargados en formatos variados. Heuristica: puede
     * necesitar ajuste segun como esten cargados los telefonos historicos.
     */
    public static function claveComparacion(?string $valor): string
    {
        $d = self::digitos($valor);
        return strlen($d) > 10 ? substr($d, -10) : $d;
    }

    /**
     * Extrae los numeros de telefono de un valor de texto libre (clientes.telefonos[].val),
     * que puede traer varios numeros, nombres y notas mezclados. Separa por delimitadores de
     * numero distinto (barra, coma, punto y coma, saltos de linea) pero NO por espacios ni
     * guiones (que son separadores INTERNOS de un mismo numero). De cada trozo toma solo los
     * digitos y descarta el ruido corto. Devuelve los numeros solo-digitos, sin repetir.
     */
    public static function extraerNumeros(?string $val): array
    {
        $trozos = preg_split('/[\/,;\r\n]+/', (string) $val) ?: [];
        $numeros = [];
        foreach ($trozos as $trozo) {
            $d = self::digitos($trozo);
            if ($d === '') {
                continue; // solo texto (nombres, notas)
            }
            if (strlen($d) > 15) {
                // Demasiado largo para un solo numero E.164: son varios numeros separados por
                // espacios (no por barra). Reintenta dividiendo por espacios. No afecta a los
                // numeros con espacios internos ("11 2200 3344"), que quedan <=15 y no entran aca.
                foreach (preg_split('/\s+/', trim($trozo)) as $sub) {
                    $ds = self::digitos($sub);
                    if (strlen($ds) >= 7 && strlen($ds) <= 15) {
                        $numeros[$ds] = $ds;
                    }
                }
                continue;
            }
            if (strlen($d) >= 7) {
                $numeros[$d] = $d; // descarta ruido corto (iniciales, internos, "15", etc.)
            }
        }
        return array_values($numeros);
    }

    /**
     * Valida que un valor sea UN telefono cargado correctamente. Objetivo: rechazar las cargas
     * mal hechas mas comunes (el "15" local sin codigo de area, numeros incompletos) sin bloquear
     * numeros validos ni los del exterior.
     *
     * - Si empieza con "+": se trata como internacional (E.164), valido entre 8 y 15 digitos.
     * - Si no: se asume Argentina. Se le quita el 54 de pais, el 9 de celular y el 0 de larga
     *   distancia; el numero nacional resultante debe tener 10 digitos (codigo de area + abonado)
     *   y NO empezar con 15 (el 15 es el prefijo local de celular, no se guarda).
     */
    public static function esValido(?string $valor): bool
    {
        $raw = trim((string) $valor);
        if ($raw === '') {
            return false;
        }

        $internacional = strpos($raw, '+') === 0;
        $d = self::digitos($raw);
        if ($d === '') {
            return false;
        }

        if ($internacional) {
            return strlen($d) >= 8 && strlen($d) <= 15;
        }

        // Argentina: normalizar prefijos.
        if (strpos($d, '54') === 0) {
            $d = substr($d, 2);
        }
        if (strlen($d) === 11 && ($d[0] === '9' || $d[0] === '0')) {
            $d = substr($d, 1);
        }
        if (strpos($d, '15') === 0) {
            return false; // el 15 local no se carga: falta el codigo de area
        }
        return strlen($d) === 10;
    }

    /**
     * Formatea el destino para ENVIAR por la Cloud API. Argentina: el wa_id de un movil llega como
     * 549XXXXXXXXXX (con el 9 de celular), pero Meta exige enviar SIN ese 9 (54XXXXXXXXXX); si no,
     * en sandbox rechaza con 131030 ("not in allowed list") y en produccion no entrega. Para otros
     * paises/formatos se deja igual.
     */
    public static function paraEnvio(?string $waId): string
    {
        $d = self::digitos($waId);
        // Movil AR: 54 + 9 + 10 digitos nacionales (area + numero) = 13 digitos.
        if (strpos($d, '549') === 0 && strlen($d) === 13) {
            $d = '54' . substr($d, 3);
        }
        return $d;
    }
}
