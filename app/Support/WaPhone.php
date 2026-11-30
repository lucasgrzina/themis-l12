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
