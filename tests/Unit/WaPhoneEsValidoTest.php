<?php

namespace Tests\Unit;

use App\Support\WaPhone;
use PHPUnit\Framework\TestCase;

class WaPhoneEsValidoTest extends TestCase
{
    /** @dataProvider telefonosValidos */
    public function test_acepta_telefonos_validos(string $valor): void
    {
        $this->assertTrue(WaPhone::esValido($valor), "Deberia aceptar: $valor");
    }

    /** @dataProvider telefonosInvalidos */
    public function test_rechaza_telefonos_invalidos(string $valor): void
    {
        $this->assertFalse(WaPhone::esValido($valor), "Deberia rechazar: $valor");
    }

    public static function telefonosValidos(): array
    {
        return [
            'fijo CABA'            => ['11 4321 1234'],
            'fijo con guiones'     => ['11-4321-1234'],
            'celular sin 15'       => ['1145678901'],
            'con 0 de larga dist.' => ['011 4321 1234'],
            'con pais 54'          => ['54 11 4321 1234'],
            'movil 549 completo'   => ['549 11 4321 1234'],
            'area 4 digitos'       => ['2982 412345'],
            'internacional ES'     => ['+34 600 123 456'],
            'internacional US'     => ['+1 415 555 2671'],
        ];
    }

    public static function telefonosInvalidos(): array
    {
        return [
            'vacio'              => [''],
            'solo espacios'      => ['   '],
            'el 15 mal puesto'   => ['15 1234 5678'],
            'el 15 con guion'    => ['15-1234-5678'],
            'incompleto'         => ['4321 123'],
            'solo texto'         => ['sin numero'],
            'demasiado largo AR' => ['11 4321 1234 5678'],
            'internac. corto'    => ['+34 60'],
        ];
    }
}
