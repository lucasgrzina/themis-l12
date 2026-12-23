<?php

namespace Tests\Unit\Arca;

use App\Services\Arca\ArcaPadronClient;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\CreatesApplication;

/**
 * Padron de ARCA en modo mock: contrato de consultar() y mapeo a los campos de la ficha.
 *
 * No toca la base: se sobreescribe la resolucion de provincia/tipo-doc/cond-iva (lo unico que
 * consulta tablas) con una subclase, para probar todo el flujo de mapeo de forma determinista.
 * Bootea la app (para que config() funcione) pero sin DatabaseTransactions, asi no abre conexion.
 */
class ArcaPadronMapearTest extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        config(['themis.arca.enabled' => true, 'themis.arca.mode' => 'mock']);
    }

    /** Cliente con la resolucion de catalogos stubeada (sin BD). */
    private function padron(): ArcaPadronClient
    {
        return new class extends ArcaPadronClient {
            protected function mapearProvincia(string $nombre): ?int
            {
                return $this->clave($nombre) === 'buenosaires' ? 99 : null;
            }
            protected function mapearCondIva(string $nombre): ?int
            {
                return $this->clave($nombre) === 'responsableinscripto' ? 7 : null;
            }
            protected function idTipoDocDni(): ?int
            {
                return 3;
            }
        };
    }

    public function test_persona_fisica_mapea_identidad_y_domicilio(): void
    {
        $r = $this->padron()->consultar('20123456786');

        $this->assertTrue($r['ok']);
        $this->assertSame('H', $r['personeria']);
        $this->assertSame('mock', $r['fuente']);

        $c = $r['campos'];
        $this->assertNotEmpty($c['nombre_completo']);
        $this->assertSame('12345678', $c['nro_doc']);   // DNI derivado del CUIT
        $this->assertSame(3, $c['tipo_doc_id']);         // mapeado a DNI
        $this->assertSame('20-12345678-6', $c['cuit']);
        $this->assertNotEmpty($c['direccion']);
        $this->assertNotEmpty($c['localidad']);
        $this->assertNotEmpty($c['cp']);
        $this->assertSame(6, $c['pais_id']);             // Argentina
        $this->assertSame(99, $c['provincia_id']);       // "Buenos Aires" mapeada
        $this->assertEmpty($r['advertencias']);
    }

    public function test_persona_juridica_mapea_razon_social_y_cond_iva(): void
    {
        $r = $this->padron()->consultar('30123456781');

        $this->assertTrue($r['ok']);
        $this->assertSame('J', $r['personeria']);

        $c = $r['campos'];
        $this->assertNotEmpty($c['nombre_completo']);
        $this->assertArrayNotHasKey('nro_doc', $c);      // la juridica no tiene DNI
        $this->assertSame(7, $c['cond_iva_id']);         // condicion de IVA mapeada
    }

    public function test_cuit_invalido_falla_sin_consultar(): void
    {
        $r = $this->padron()->consultar('20123456780'); // verificador incorrecto
        $this->assertFalse($r['ok']);
        $this->assertNotEmpty($r['error']);
    }

    public function test_provincia_no_mapeada_deja_advertencia(): void
    {
        // Subclase que no puede mapear ninguna provincia.
        $padron = new class extends ArcaPadronClient {
            protected function mapearProvincia(string $nombre): ?int { return null; }
            protected function idTipoDocDni(): ?int { return 3; }
        };

        $r = $padron->consultar('20123456786');

        $this->assertTrue($r['ok']);
        $this->assertArrayNotHasKey('provincia_id', $r['campos']);
        $this->assertNotEmpty($r['advertencias']);
    }

    public function test_arca_deshabilitado_no_consulta(): void
    {
        config(['themis.arca.enabled' => false]);
        $r = $this->padron()->consultar('20123456786');
        $this->assertFalse($r['ok']);
    }
}
