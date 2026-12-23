<?php

namespace Tests\Unit\Google;

use App\Services\Google\GooglePlacesClient;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\CreatesApplication;

/**
 * Google Places (New) en modo mock: contrato de autocomplete()/detalle() y mapeo a los campos.
 * Sin BD: se stubea la resolucion de provincia. Bootea la app (config) pero sin DatabaseTransactions.
 */
class GooglePlacesMockTest extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        config(['themis.google_places.enabled' => true, 'themis.google_places.mode' => 'mock']);
    }

    private function places(): GooglePlacesClient
    {
        return new class extends GooglePlacesClient {
            protected function mapearProvincia(string $nombre): ?int
            {
                return $this->clave($nombre) !== '' ? 55 : null;
            }
        };
    }

    public function test_autocomplete_requiere_al_menos_3_caracteres(): void
    {
        $r = $this->places()->autocomplete('ca');
        $this->assertTrue($r['ok']);
        $this->assertSame([], $r['sugerencias']);
    }

    public function test_autocomplete_devuelve_sugerencias(): void
    {
        $r = $this->places()->autocomplete('Calle 50');
        $this->assertTrue($r['ok']);
        $this->assertNotEmpty($r['sugerencias']);
        $this->assertArrayHasKey('place_id', $r['sugerencias'][0]);
        $this->assertArrayHasKey('descripcion', $r['sugerencias'][0]);
    }

    public function test_detalle_mapea_los_campos_de_la_ficha(): void
    {
        $r = $this->places()->detalle('mock_laplata');

        $this->assertTrue($r['ok']);
        $c = $r['campos'];
        $this->assertSame('Calle 50 123', $c['direccion']);
        $this->assertSame('La Plata', $c['localidad']);
        $this->assertSame('1900', $c['cp']);
        $this->assertSame(6, $c['pais_id']);         // Argentina
        $this->assertSame(55, $c['provincia_id']);   // provincia mapeada (stub)
        $this->assertNotEmpty($r['formatted']);
    }

    public function test_detalle_sin_place_id_falla(): void
    {
        $r = $this->places()->detalle('');
        $this->assertFalse($r['ok']);
    }

    public function test_deshabilitado_no_consulta(): void
    {
        config(['themis.google_places.enabled' => false]);
        $r = $this->places()->autocomplete('Calle 50');
        $this->assertFalse($r['ok']);
    }
}
