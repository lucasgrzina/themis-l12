# Autocompletado de direcciones (multi-proveedor)

El campo de dirección de la ficha de cliente tiene autocompletado. El proveedor es **intercambiable
por config**: se cambia con una sola variable de entorno, sin tocar código ni el front.

```env
DIRECCIONES_PROVIDER=mock   # mock | georef | photon | google
```

## Proveedores

| Proveedor | Costo | API key | Código postal | Notas |
|-----------|-------|---------|---------------|-------|
| `mock`    | —     | no      | sí (ejemplo)  | Datos de prueba, sin red. Para desarrollo y tests. |
| `georef`  | **gratis** | **no** | **no**    | API oficial del Estado argentino (datos.gob.ar). Normaliza calle+altura → provincia/localidad. Espera altura (número). |
| `photon`  | **gratis** | **no** | **sí**    | OpenStreetMap / Komoot. Typeahead, cobertura internacional (acá sesgado a AR). |
| `google`  | pago (billing) | **sí** | sí   | Google Places (New). Requiere proyecto Cloud con "Places API (New)" + key. |

Recomendado para Themis: **georef** (oficial, gratis, datos argentinos) o **photon** (gratis y trae CP).

## Arquitectura

- Interfaz común `App\Services\Direcciones\DireccionProvider` (métodos `autocomplete()` y `detalle()`).
- Un proveedor por archivo: `MockProvider`, `GeorefProvider`, `PhotonProvider`, `GoogleProvider`
  (todos extienden `AbstractDireccionProvider`, que centraliza el mapeo de provincia por nombre).
- `DireccionProviderFactory::make()` elige según `config('themis.direcciones.provider')`.
- Proxy: `DireccionAPIController` (`POST clientes/direcciones/autocomplete` y `.../detalle`).
  El front (`AutocompleteDireccion.vue`) siempre pega contra estos dos endpoints; no sabe cuál
  proveedor está detrás ni ve ninguna API key.

Todas las respuestas normalizan a los campos de la ficha: `direccion`, `localidad`, `cp`,
`provincia_id`, `pais_id`. Georef y Photon resuelven todo en la llamada de autocomplete (devuelven
`campos` en cada sugerencia, sin segundo paso); Google usa el flujo de dos pasos con `sessionToken`.

## Config

`config/themis.php` → bloque `direcciones`:

```php
'direcciones' => [
    'enabled'  => env('DIRECCIONES_ENABLED', true),
    'provider' => env('DIRECCIONES_PROVIDER', 'mock'),
    'timeout'  => env('DIRECCIONES_TIMEOUT', 15),
    'language' => env('DIRECCIONES_LANGUAGE', 'es-AR'), // google
    'region'   => env('DIRECCIONES_REGION', 'ar'),      // google
    'georef'   => ['base_url' => env('GEOREF_BASE_URL', 'https://apis.datos.gob.ar/georef/api')],
    'photon'   => ['base_url' => env('PHOTON_BASE_URL', 'https://photon.komoot.io')],
    'google'   => ['api_key'  => env('GOOGLE_PLACES_API_KEY')],
],
```

`GEOREF_BASE_URL` y `PHOTON_BASE_URL` solo hacen falta si se **self-hostea** el servicio; por
defecto usan los endpoints públicos. `GOOGLE_PLACES_API_KEY` es un secreto (vive en `.env`,
restringida por IP del servidor en Google Cloud) y solo se usa con `provider=google`.

## Para activar Google (si alguna vez se quisiera)

1. Proyecto en Google Cloud con billing.
2. Habilitar **Places API (New)**.
3. Crear API key restringida (por IP del servidor + solo Places API New).
4. `.env`: `DIRECCIONES_PROVIDER=google` y `GOOGLE_PLACES_API_KEY=...`.

## Tests

`tests/Unit/Direcciones/DireccionProvidersTest.php` cubre el factory y el mapeo de cada proveedor
con `Http::fake` (sin red): Georef (calle MAYÚS→Título, sin CP), Photon (con CP, filtra solo AR),
Google (addressComponents → campos) y Mock.
