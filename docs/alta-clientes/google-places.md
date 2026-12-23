# Google Places (New) — autocompletado de direcciones

En el campo **Dirección** de la ficha de cliente (física y jurídica), al tipear ≥3 caracteres aparece
un desplegable con sugerencias; al elegir una, se completan **Provincia / Localidad / CP / Dirección**.

Arquitectura: **proxy backend**. La API key vive en `.env` (server-side, restringida por IP en Google
Cloud) y el front nunca la ve: pega contra `DireccionGoogleAPIController`, que consulta Google.

## Estado

- **Modo `mock` por defecto**: funciona sin API key, con sugerencias de ejemplo (para desarrollar y
  para los tests). El desplegable avisa "sugerencias de prueba".
- El código de la consulta real (Places API New) está implementado pero no se pudo probar sin la key.

## Para activar la consulta real (cuando haya proyecto de Google Cloud)

1. Crear un proyecto en Google Cloud con **billing**, habilitar **Places API (New)** y generar una
   **API key** restringida (por IP del servidor + solo Places API New).
2. En `.env`:
   ```
   GOOGLE_PLACES_MODE=live
   GOOGLE_PLACES_API_KEY=xxxxx
   # opcional: GOOGLE_PLACES_LANGUAGE=es-AR  GOOGLE_PLACES_REGION=ar
   ```
3. Costos: se usa **session token** (se genera uno por búsqueda en el front y se reusa en autocomplete
   + detalle), así Google factura cada búsqueda como una sola sesión.

## Piezas

- `config/themis.php` → bloque `google_places`.
- `App\Services\Google\GooglePlacesClient` — `autocomplete()` + `detalle()` (mapea addressComponents a
  los campos de la ficha; provincia por nombre → `provincia_id`).
- `DireccionGoogleAPIController` → `POST /api/clientes/direcciones/autocomplete` y `.../detalle`.
- Front: `includes/AutocompleteDireccion.vue` (subcomponente reutilizable), integrado en
  `CamposGenerales.vue` en el campo Dirección de física y jurídica.

## Tests

- `tests/Unit/Google/GooglePlacesMockTest.php` — autocomplete/detalle y mapeo en modo mock (sin BD).
