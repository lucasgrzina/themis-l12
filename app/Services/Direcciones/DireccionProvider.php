<?php

namespace App\Services\Direcciones;

/**
 * Proveedor de autocompletado de direcciones para la ficha de cliente.
 *
 * Todos los proveedores exponen la misma interfaz para que cambiar de uno a otro sea solo tocar
 * la env DIRECCIONES_PROVIDER (mock | georef | photon | google), sin tocar el front ni el controller.
 *
 * Contrato de respuesta (siempre, nunca lanzan excepciones hacia afuera):
 *  - autocomplete(): ['ok'=>true, 'sugerencias'=>[ ['id','descripcion','campos'=>null|array], ... ]]
 *                    'campos' presente  -> el front lo aplica directo al elegir (georef/photon).
 *                    'campos' = null    -> el front pide detalle(id) (google).
 *  - detalle():      ['ok'=>true, 'campos'=>[...], 'formatted'=>'']
 *  - en error:       ['ok'=>false, 'error'=>'...']
 *
 * 'campos' usa las claves de la ficha: direccion, localidad, cp, provincia_id, pais_id.
 */
interface DireccionProvider
{
    /** Identificador corto del proveedor: mock | georef | photon | google. */
    public function nombre(): string;

    /** Sugerencias para el texto tipeado. */
    public function autocomplete(string $input, ?string $sessionToken = null): array;

    /** Detalle del lugar elegido (solo lo usan los proveedores que no devuelven 'campos' en la sugerencia). */
    public function detalle(string $id, ?string $sessionToken = null): array;
}
