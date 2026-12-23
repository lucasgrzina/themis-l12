<?php

namespace App\Services\Arca;

use App\Models\CondIva;
use App\Models\Provincia;
use App\Models\TipoDocumento;
use App\Support\Cuit;
use Illuminate\Support\Facades\Log;

/**
 * Consulta el padron de AFIP/ARCA (constancia de inscripcion / padron A5) por CUIT y devuelve los
 * datos ya normalizados a los campos de la ficha de Cliente, para autocompletar el alta.
 *
 * Modos (config themis.arca.mode):
 *  - mock: no toca la red; devuelve datos de ejemplo deterministas segun la personeria del CUIT.
 *          Permite desarrollar/probar el front y correr los tests sin credenciales de AFIP.
 *  - homo/prod: usa WSAA (ArcaWsaaClient) + el SOAP personaServiceA5 reales.
 *
 * Nunca lanza excepciones hacia afuera: devuelve ['ok'=>true, ...] o ['ok'=>false,'error'].
 * El domicilio que trae AFIP es el FISCAL; por decision de producto se vuelca al domicilio de la
 * ficha (que el usuario puede ajustar). La respuesta trae SOLO datos; el front decide si pisa o no.
 */
class ArcaPadronClient
{
    /** @var ArcaWsaaClient */
    protected $wsaa;

    public function __construct(ArcaWsaaClient $wsaa = null)
    {
        $this->wsaa = $wsaa ?: new ArcaWsaaClient();
    }

    public function habilitado(): bool
    {
        return (bool) config('themis.arca.enabled');
    }

    public function modo(): string
    {
        return (string) config('themis.arca.mode', 'mock');
    }

    /**
     * Consulta el padron por CUIT.
     * @return array ['ok'=>true,'cuit','personeria','campos'=>[...],'fuente','advertencias'=>[]]
     *               o ['ok'=>false,'error']
     */
    public function consultar(string $cuit): array
    {
        if (!$this->habilitado()) {
            return ['ok' => false, 'error' => 'La integracion con ARCA esta deshabilitada.'];
        }
        if (!Cuit::esValido($cuit)) {
            return ['ok' => false, 'error' => 'El CUIT/CUIL no es valido.'];
        }

        $digitos = Cuit::digitos($cuit);

        try {
            $persona = $this->modo() === 'mock'
                ? $this->personaMock($digitos)
                : $this->personaReal($digitos);

            if (!is_array($persona)) {
                return ['ok' => false, 'error' => is_string($persona) ? $persona : 'No se obtuvieron datos del padron.'];
            }

            return $this->mapear($digitos, $persona);
        } catch (\Throwable $e) {
            Log::error('ARCA padron (' . $digitos . '): ' . $e->getMessage());
            // El padron responde "No existe persona con ese Id" cuando el CUIT no esta en su base:
            // es un caso de negocio esperable, no un error tecnico; se avisa claro al usuario.
            if (stripos($e->getMessage(), 'No existe persona') !== false) {
                return ['ok' => false, 'error' => 'El CUIT/CUIL no figura en el padron de ARCA.'];
            }

            return ['ok' => false, 'error' => 'No se pudo consultar el padron de ARCA.'];
        }
    }

    /**
     * Normaliza la respuesta del padron (array) a los campos del formulario.
     * $p usa claves neutras: nombre, apellido, razonSocial, tipoPersona (FISICA|JURIDICA),
     * domicilio => [direccion, localidad, cp, provincia(nombre)], condicionIva(nombre), actividad.
     */
    public function mapear(string $digitos, array $p): array
    {
        $personeria = $this->personeria($p, $digitos);
        $adv = [];
        $campos = [
            'cuit' => Cuit::formatear($digitos),
        ];

        if ($personeria === 'J') {
            $campos['nombre_completo'] = $this->limpiar($p['razonSocial'] ?? ($p['nombre'] ?? ''));
            if (!empty($p['condicionIva'])) {
                $id = $this->mapearCondIva($p['condicionIva']);
                if ($id) {
                    $campos['cond_iva_id'] = $id;
                } else {
                    $adv[] = 'No se pudo mapear la condicion de IVA "' . $p['condicionIva'] . '".';
                }
            }
            if (!empty($p['actividad'])) {
                $campos['actividad'] = $this->limpiar($p['actividad']);
            }
        } else {
            // "APELLIDO, NOMBRE" como en la ficha; si solo viene nombre completo, se usa tal cual.
            $ape = $this->limpiar($p['apellido'] ?? '');
            $nom = $this->limpiar($p['nombre'] ?? '');
            $campos['nombre_completo'] = $ape && $nom ? ($ape . ', ' . $nom) : ($ape ?: $nom ?: $this->limpiar($p['razonSocial'] ?? ''));
            $dni = Cuit::dni($digitos);
            if ($dni) {
                $campos['nro_doc'] = $dni;
                $idDni = $this->idTipoDocDni();
                if ($idDni) {
                    $campos['tipo_doc_id'] = $idDni;
                }
            }
        }

        // Domicilio FISCAL -> domicilio de la ficha (decision de producto).
        $dom = $p['domicilio'] ?? [];
        if (!empty($dom['direccion'])) {
            $campos['direccion'] = $this->limpiar($dom['direccion']);
        }
        if (!empty($dom['localidad'])) {
            $campos['localidad'] = $this->limpiar($dom['localidad']);
        }
        if (!empty($dom['cp'])) {
            $campos['cp'] = preg_replace('/\s+/', '', (string) $dom['cp']);
        }
        if (!empty($dom['provincia'])) {
            $idProv = $this->mapearProvincia($dom['provincia']);
            if ($idProv) {
                $campos['pais_id'] = 6; // Argentina
                $campos['provincia_id'] = $idProv;
            } else {
                $adv[] = 'No se pudo mapear la provincia "' . $dom['provincia'] . '": eligela a mano.';
            }
        }

        return [
            'ok'           => true,
            'cuit'         => Cuit::formatear($digitos),
            'personeria'   => $personeria,
            'campos'       => $campos,
            'fuente'       => $this->modo() === 'mock' ? 'mock' : 'arca',
            'advertencias' => $adv,
        ];
    }

    /** Personeria: la que informa el padron si viene, si no la deducida del CUIT. */
    protected function personeria(array $p, string $digitos): string
    {
        $tp = strtoupper((string) ($p['tipoPersona'] ?? ''));
        if (strpos($tp, 'JUR') !== false) {
            return 'J';
        }
        if (strpos($tp, 'FIS') !== false) {
            return 'H';
        }

        return Cuit::personeria($digitos) ?: 'H';
    }

    /** Consulta real al padron A5: WSAA -> getPersona. Devuelve el array neutro o un string de error. */
    protected function personaReal(string $digitos)
    {
        $servicio = 'ws_sr_padron_a5';
        $ta = $this->wsaa->obtenerTA($servicio);
        if (!$ta['ok']) {
            return $ta['error'];
        }

        // El servicio personaServiceA5 es SOAP 1.1 (rechaza mensajes 1.2 con VersionMismatch).
        $client = new \SoapClient(config('themis.arca.padron_wsdl'), [
            'soap_version'       => SOAP_1_1,
            'trace'              => true,
            'exceptions'         => true,
            'connection_timeout' => (int) config('themis.arca.timeout', 20),
        ]);

        $resp = $client->getPersona([
            'token'            => $ta['token'],
            'sign'             => $ta['sign'],
            'cuitRepresentada' => config('themis.arca.cuit'),
            'idPersona'        => $digitos,
        ]);

        return $this->normalizarRespuestaA5($resp);
    }

    /** Traduce la respuesta cruda de personaServiceA5 (objeto SOAP) al array neutro que usa mapear(). */
    protected function normalizarRespuestaA5($resp): array
    {
        $persona = $resp->personaReturn->persona ?? null;
        if (!$persona) {
            return [];
        }

        $dom = null;
        $domicilios = $persona->domicilio ?? [];
        if (is_object($domicilios)) {
            $domicilios = [$domicilios];
        }
        foreach ((array) $domicilios as $d) {
            // Prioriza el domicilio FISCAL.
            if (strtoupper((string) ($d->tipoDomicilio ?? '')) === 'FISCAL') {
                $dom = $d;
                break;
            }
            $dom = $dom ?: $d;
        }

        $condIva = null;
        $impuestos = $persona->datosRegimenGeneral->impuesto ?? null;
        // (La condicion de IVA exacta depende del regimen; se mapea por descripcion si viene.)

        return [
            'tipoPersona'  => (string) ($persona->tipoPersona ?? ''),
            'apellido'     => (string) ($persona->apellido ?? ''),
            'nombre'       => (string) ($persona->nombre ?? ''),
            'razonSocial'  => (string) ($persona->razonSocial ?? ''),
            'condicionIva' => $condIva,
            'actividad'    => (string) ($persona->datosRegimenGeneral->actividad[0]->descripcionActividad ?? ''),
            'domicilio'    => $dom ? [
                'direccion' => trim((string) ($dom->direccion ?? '')),
                'localidad' => trim((string) ($dom->localidad ?? '')),
                'cp'        => trim((string) ($dom->codPostal ?? '')),
                'provincia' => trim((string) ($dom->descripcionProvincia ?? '')),
            ] : [],
        ];
    }

    /** Datos de ejemplo deterministas (modo mock), segun la personeria del CUIT. */
    protected function personaMock(string $digitos): array
    {
        if (Cuit::personeria($digitos) === 'J') {
            return [
                'tipoPersona'  => 'JURIDICA',
                'razonSocial'  => 'EJEMPLO SRL (datos de prueba ARCA)',
                'condicionIva' => 'Responsable Inscripto',
                'actividad'    => 'Servicios juridicos',
                'domicilio'    => [
                    'direccion' => 'Av. Corrientes 1234 Piso 5',
                    'localidad' => 'Ciudad Autonoma de Buenos Aires',
                    'cp'        => '1043',
                    'provincia' => 'Capital Federal',
                ],
            ];
        }

        return [
            'tipoPersona' => 'FISICA',
            'apellido'    => 'PEREZ (prueba ARCA)',
            'nombre'      => 'JUAN CARLOS',
            'domicilio'   => [
                'direccion' => 'Calle 50 Nro 123',
                'localidad' => 'La Plata',
                'cp'        => '1900',
                'provincia' => 'Buenos Aires',
            ],
        ];
    }

    /** Mapea una provincia por nombre (sin acentos/mayusculas) contra la tabla provincias. */
    protected function mapearProvincia(string $nombre): ?int
    {
        $objetivo = $this->clave($nombre);
        if ($objetivo === '') {
            return null;
        }
        // Alias frecuentes de AFIP para CABA.
        $alias = [
            'capitalfederal'            => 'ciudadautonomadebuenosaires',
            'ciudaddebuenosaires'       => 'ciudadautonomadebuenosaires',
            'caba'                      => 'ciudadautonomadebuenosaires',
        ];

        foreach (Provincia::all(['id', 'nombre']) as $prov) {
            $clave = $this->clave($prov->nombre);
            if ($clave === $objetivo) {
                return (int) $prov->id;
            }
            if (isset($alias[$objetivo]) && ($alias[$objetivo] === $clave || $this->clave($alias[$objetivo]) === $clave)) {
                return (int) $prov->id;
            }
            if (isset($alias[$clave]) && $alias[$clave] === $objetivo) {
                return (int) $prov->id;
            }
        }

        return null;
    }

    protected function mapearCondIva(string $nombre): ?int
    {
        $objetivo = $this->clave($nombre);
        foreach (CondIva::all(['id', 'nombre']) as $c) {
            if ($this->clave($c->nombre) === $objetivo) {
                return (int) $c->id;
            }
        }

        return null;
    }

    protected function idTipoDocDni(): ?int
    {
        foreach (TipoDocumento::all(['id', 'nombre']) as $t) {
            if ($this->clave($t->nombre) === 'dni') {
                return (int) $t->id;
            }
        }

        return null;
    }

    /** Clave de comparacion: minusculas, sin acentos, solo letras y numeros. */
    protected function clave(string $s): string
    {
        $s = strtr($s, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n', 'Ü' => 'u',
        ]);

        return preg_replace('/[^a-z0-9]/', '', strtolower($s));
    }

    protected function limpiar(string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', $s));
    }
}
