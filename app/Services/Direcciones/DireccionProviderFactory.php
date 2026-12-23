<?php

namespace App\Services\Direcciones;

/**
 * Devuelve el proveedor de direcciones segun la config (DIRECCIONES_PROVIDER).
 * Cambiar de proveedor es solo cambiar esa env: mock | georef | photon | google.
 */
class DireccionProviderFactory
{
    public static function make(?string $nombre = null): DireccionProvider
    {
        $nombre = $nombre ?: (string) config('themis.direcciones.provider', 'mock');

        switch (strtolower($nombre)) {
            case 'georef':
                return new GeorefProvider();
            case 'photon':
                return new PhotonProvider();
            case 'google':
                return new GoogleProvider();
            case 'mock':
            default:
                return new MockProvider();
        }
    }

    public static function habilitado(): bool
    {
        return (bool) config('themis.direcciones.enabled', true);
    }
}
