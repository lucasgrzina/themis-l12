<?php

namespace App\Services\Direcciones;

/**
 * Proveedor de prueba: no toca la red. Sirve para desarrollar y testear el front sin credenciales
 * ni dependencias externas. Devuelve sugerencias sin 'campos' y resuelve el domicilio en detalle(),
 * imitando el flujo en dos pasos de Google.
 */
class MockProvider extends AbstractDireccionProvider
{
    public function nombre(): string
    {
        return 'mock';
    }

    public function autocomplete(string $input, ?string $sessionToken = null): array
    {
        $base = $this->limpiar($input);

        return [
            'ok' => true,
            'sugerencias' => [
                ['id' => 'mock_caba',    'descripcion' => $base . ', CABA, Argentina',                   'campos' => null],
                ['id' => 'mock_laplata', 'descripcion' => $base . ', La Plata, Buenos Aires, Argentina', 'campos' => null],
                ['id' => 'mock_cordoba', 'descripcion' => $base . ', Córdoba, Argentina',                'campos' => null],
            ],
        ];
    }

    public function detalle(string $id, ?string $sessionToken = null): array
    {
        $mapa = [
            'mock_caba'    => ['dir' => 'Av. Corrientes 1234', 'loc' => 'Ciudad Autónoma de Buenos Aires', 'prov' => 'Capital Federal', 'cp' => '1043'],
            'mock_laplata' => ['dir' => 'Calle 50 123',        'loc' => 'La Plata',                        'prov' => 'Buenos Aires',    'cp' => '1900'],
            'mock_cordoba' => ['dir' => 'Av. Colón 500',       'loc' => 'Córdoba',                         'prov' => 'Córdoba',         'cp' => '5000'],
        ];
        $d = $mapa[$id] ?? $mapa['mock_laplata'];

        return [
            'ok'        => true,
            'campos'    => $this->armarCampos($d['dir'], $d['loc'], $d['cp'], $d['prov']),
            'formatted' => $d['dir'] . ', ' . $d['loc'] . ', ' . $d['prov'],
        ];
    }
}
