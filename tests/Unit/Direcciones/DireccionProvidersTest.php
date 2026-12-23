<?php

namespace Tests\Unit\Direcciones;

use App\Services\Direcciones\DireccionProviderFactory;
use App\Services\Direcciones\GeorefProvider;
use App\Services\Direcciones\GoogleProvider;
use App\Services\Direcciones\MockProvider;
use App\Services\Direcciones\PhotonProvider;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Http;
use Tests\CreatesApplication;

/**
 * Prueba el mapeo de cada proveedor de direcciones a los campos de la ficha, con Http::fake
 * (sin red) y stubeando el mapeo de provincia (sin BD).
 */
class DireccionProvidersTest extends TestCase
{
    use CreatesApplication;

    /** Ids de provincia fijos para no depender de la BD. */
    private function provinciaId(string $nombre): ?int
    {
        $m = ['Buenos Aires' => 7, 'Córdoba' => 3, 'Capital Federal' => 1, 'Ciudad Autónoma de Buenos Aires' => 1];
        return $m[$nombre] ?? null;
    }

    public function test_factory_resuelve_cada_proveedor(): void
    {
        $this->assertInstanceOf(MockProvider::class, DireccionProviderFactory::make('mock'));
        $this->assertInstanceOf(GeorefProvider::class, DireccionProviderFactory::make('georef'));
        $this->assertInstanceOf(PhotonProvider::class, DireccionProviderFactory::make('photon'));
        $this->assertInstanceOf(GoogleProvider::class, DireccionProviderFactory::make('google'));
        // Desconocido -> mock (por defecto, nunca rompe).
        $this->assertInstanceOf(MockProvider::class, DireccionProviderFactory::make('loquesea'));
    }

    public function test_mock_devuelve_sugerencias_y_resuelve_detalle(): void
    {
        $p = new class extends MockProvider {
            protected function mapearProvincia(string $n): ?int { return ['Buenos Aires' => 7, 'Capital Federal' => 1, 'Córdoba' => 3][$n] ?? null; }
        };

        $auto = $p->autocomplete('Calle 50');
        $this->assertTrue($auto['ok']);
        $this->assertCount(3, $auto['sugerencias']);
        $this->assertNull($auto['sugerencias'][0]['campos']); // mock imita a google: resuelve en detalle

        $det = $p->detalle('mock_laplata');
        $this->assertTrue($det['ok']);
        $this->assertSame('Calle 50 123', $det['campos']['direccion']);
        $this->assertSame('La Plata', $det['campos']['localidad']);
        $this->assertSame('1900', $det['campos']['cp']);
        $this->assertSame(7, $det['campos']['provincia_id']);
        $this->assertSame(6, $det['campos']['pais_id']);
    }

    public function test_georef_mapea_direccion_normalizada(): void
    {
        Http::fake(['apis.datos.gob.ar/*' => Http::response([
            'direcciones' => [[
                'calle'            => ['nombre' => 'AV RIVADAVIA', 'categoria' => 'AV'],
                'altura'           => ['valor' => 1000],
                'localidad_censal' => ['nombre' => 'Tres Arroyos'],
                'departamento'     => ['nombre' => 'Tres Arroyos'],
                'provincia'        => ['nombre' => 'Buenos Aires'],
                'nomenclatura'     => 'AV RIVADAVIA 1000, Tres Arroyos, Buenos Aires',
            ]],
        ], 200)]);

        $p = new class extends GeorefProvider {
            protected function mapearProvincia(string $n): ?int { return $n === 'Buenos Aires' ? 7 : null; }
        };

        $r = $p->autocomplete('Rivadavia 1000');
        $this->assertTrue($r['ok']);
        $this->assertCount(1, $r['sugerencias']);
        $s = $r['sugerencias'][0];
        $this->assertSame('AV RIVADAVIA 1000, Tres Arroyos, Buenos Aires', $s['descripcion']);
        $this->assertSame('Av Rivadavia 1000', $s['campos']['direccion']); // MAYUS -> Titulo
        $this->assertSame('Tres Arroyos', $s['campos']['localidad']);
        $this->assertSame(7, $s['campos']['provincia_id']);
        $this->assertSame(6, $s['campos']['pais_id']);
        $this->assertArrayNotHasKey('cp', $s['campos']); // Georef no trae CP
    }

    public function test_photon_mapea_y_filtra_solo_argentina(): void
    {
        Http::fake(['photon.komoot.io/*' => Http::response([
            'features' => [
                ['properties' => ['street' => 'Avenida Rivadavia', 'housenumber' => '1000', 'city' => 'Junín', 'state' => 'Buenos Aires', 'postcode' => 'B6000', 'countrycode' => 'AR']],
                ['properties' => ['name' => 'Rivadavia St', 'city' => 'Miami', 'state' => 'Florida', 'countrycode' => 'US']],
            ],
        ], 200)]);

        $p = new class extends PhotonProvider {
            protected function mapearProvincia(string $n): ?int { return $n === 'Buenos Aires' ? 7 : null; }
        };

        $r = $p->autocomplete('Rivadavia 1000');
        $this->assertTrue($r['ok']);
        $this->assertCount(1, $r['sugerencias']); // filtro: solo AR
        $c = $r['sugerencias'][0]['campos'];
        $this->assertSame('Avenida Rivadavia 1000', $c['direccion']);
        $this->assertSame('Junín', $c['localidad']);
        $this->assertSame('B6000', $c['cp']); // Photon si trae CP
        $this->assertSame(7, $c['provincia_id']);
        $this->assertSame(6, $c['pais_id']);
    }

    public function test_google_mapea_addresscomponents_en_detalle(): void
    {
        Http::fake(['places.googleapis.com/*' => Http::response([
            'addressComponents' => [
                ['longText' => '1234', 'types' => ['street_number']],
                ['longText' => 'Av. Corrientes', 'types' => ['route']],
                ['longText' => 'Ciudad Autónoma de Buenos Aires', 'types' => ['locality']],
                ['longText' => 'Ciudad Autónoma de Buenos Aires', 'types' => ['administrative_area_level_1']],
                ['longText' => 'C1043', 'types' => ['postal_code']],
            ],
            'formattedAddress' => 'Av. Corrientes 1234, CABA',
        ], 200)]);

        $p = new class extends GoogleProvider {
            protected function mapearProvincia(string $n): ?int { return 1; } // CABA
            protected function apiKey(): string { return 'test'; }
        };

        $r = $p->detalle('place_abc');
        $this->assertTrue($r['ok']);
        $this->assertSame('Av. Corrientes 1234', $r['campos']['direccion']);
        $this->assertSame('C1043', $r['campos']['cp']);
        $this->assertSame(1, $r['campos']['provincia_id']);
        $this->assertSame('Av. Corrientes 1234, CABA', $r['formatted']);
    }
}
