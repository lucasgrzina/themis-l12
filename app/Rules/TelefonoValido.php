<?php

namespace App\Rules;

use App\Support\WaPhone;
use Illuminate\Contracts\Validation\Rule;

/**
 * Valida un telefono de cliente reutilizando App\Support\WaPhone::esValido().
 * Rechaza las cargas mal hechas mas comunes (el "15" local sin codigo de area,
 * numeros incompletos) y acepta numeros del exterior en formato +E.164.
 */
class TelefonoValido implements Rule
{
    public function passes($attribute, $value)
    {
        return WaPhone::esValido($value);
    }

    public function message()
    {
        return 'El teléfono no es válido: cargá código de área + número (sin el 15), o +código de país para el exterior.';
    }
}
