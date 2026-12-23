<?php

namespace Tests\Unit;

use App\Support\Cuit;
use PHPUnit\Framework\TestCase;

/**
 * Helper de CUIT/CUIL: validacion (digito verificador modulo 11), personeria, DNI derivado y formato.
 * Es puro (no toca la base): extiende PHPUnit\TestCase directamente.
 */
class CuitTest extends TestCase
{
    public function test_valida_el_digito_verificador(): void
    {
        $this->assertTrue(Cuit::esValido('20-12345678-6'));
        $this->assertTrue(Cuit::esValido('20123456786'));
        $this->assertTrue(Cuit::esValido('30-12345678-1'));

        $this->assertFalse(Cuit::esValido('20123456780')); // verificador incorrecto
        $this->assertFalse(Cuit::esValido('20123456'));     // incompleto
        $this->assertFalse(Cuit::esValido('123'));
        $this->assertFalse(Cuit::esValido(''));
        $this->assertFalse(Cuit::esValido(null));
    }

    public function test_deduce_la_personeria_del_prefijo(): void
    {
        $this->assertSame('H', Cuit::personeria('20123456786'));
        $this->assertSame('H', Cuit::personeria('27123456784'));
        $this->assertSame('J', Cuit::personeria('30123456781'));
        $this->assertNull(Cuit::personeria('123'));
    }

    public function test_deriva_el_dni_de_una_persona_fisica(): void
    {
        $this->assertSame('12345678', Cuit::dni('20123456786'));
        // Juridica: no hay DNI.
        $this->assertNull(Cuit::dni('30123456781'));
        $this->assertNull(Cuit::dni('123'));
    }

    public function test_formatea_los_11_digitos(): void
    {
        $this->assertSame('20-12345678-6', Cuit::formatear('20123456786'));
        $this->assertSame('20-12345678-6', Cuit::formatear('20-12345678-6'));
        // Si no son 11 digitos, devuelve lo recibido sin romper.
        $this->assertSame('123', Cuit::formatear('123'));
    }
}
