# Integración ARCA / AFIP — padrón (autocompletado de la ficha de cliente)

Botón **"ARCA"** junto al CUIL/CUIT en la ficha de cliente (sirve a la ficha normal y al paso 1 de
Alta rápida, porque viven en el mismo componente `CamposGenerales.vue`). Consulta el padrón de
AFIP/ARCA por CUIT y autocompleta identidad y domicilio. Los campos vacíos se completan directo; si
algún campo ya cargado cambiaría, se pregunta antes de pisar (modal con "Solo completar vacíos" /
"Sobrescribir con ARCA").

## Estado

- **Modo `mock` por defecto**: funciona sin credenciales, con datos de ejemplo (para desarrollar y
  para los tests). El modal avisa que son datos de prueba.
- El código de la consulta real (WSAA + padrón A5) está implementado pero **no se pudo probar sin el
  certificado**. Al cargar las credenciales se pasa a `homo`/`prod`.

## Para activar la consulta real (cuando haya credenciales)

1. Obtener del estudio el **certificado X.509** y la **clave privada** habilitados ante AFIP para el
   web service de padrón (`ws_sr_padron_a5`), y el **CUIT** del estudio habilitado.
2. Copiar el cert y la clave (PEM) fuera del repo, p. ej. en `storage/app/arca/` (no versionar).
3. En `.env`:
   ```
   ARCA_MODE=homo            # luego prod
   ARCA_CUIT=20XXXXXXXXX     # CUIT del estudio habilitado
   ARCA_CERT_PATH=arca/cert.pem
   ARCA_KEY_PATH=arca/key.pem
   ARCA_KEY_PASSPHRASE=      # si la clave la tiene
   # En prod, cargar los WSDL productivos (ver .env.example).
   ```
4. El TA (Ticket de Acceso) de WSAA se cachea (&lt;12h). AFIP rechaza pedir dos TA válidos seguidos para
   el mismo servicio: no borrar el cache de `arca_ta_*` a mano salvo necesidad.

## Piezas

- `config/themis.php` → bloque `arca`.
- `App\Support\Cuit` — validación (dígito verificador módulo 11), personería y DNI derivados del CUIT.
- `App\Services\Arca\ArcaWsaaClient` — autenticación WSAA (firma CMS del TRA, `loginCms`, cache del TA).
- `App\Services\Arca\ArcaPadronClient` — consulta del padrón y mapeo a los campos de la ficha. El
  domicilio que trae AFIP es el **fiscal**; por decisión de producto se vuelca al domicilio de la ficha.
- `PadronArcaAPIController@consultar` → `GET /api/clientes/padron/{cuit}` (11 dígitos).
- Front: `CamposGenerales.vue` (`traerDeArca`, modal de confirmación).

## Tests

- `tests/Unit/CuitTest.php` — helper de CUIT.
- `tests/Unit/Arca/ArcaPadronMapearTest.php` — contrato de `consultar()` y mapeo en modo mock (sin BD).

CUITs de prueba válidos: física `20123456786`, jurídica `30123456781`.
