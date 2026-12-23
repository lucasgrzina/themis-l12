<?php

namespace App\Services\Arca;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Cliente del WSAA de AFIP/ARCA (Web Service de Autenticacion y Autorizacion).
 *
 * Flujo: se arma un TRA (Ticket de Requerimiento de Acceso) XML, se firma con el certificado
 * X.509 del estudio (CMS/PKCS7 via OpenSSL), se envia por SOAP a loginCms y AFIP devuelve un TA
 * (Ticket de Acceso) con token + sign, valido 12h. El TA se cachea (menos de 12h) para no pedir
 * uno nuevo en cada consulta: AFIP rechaza pedir dos TA validos seguidos para el mismo servicio.
 *
 * No lanza excepciones hacia afuera: devuelve ['ok'=>true,'token','sign'] o ['ok'=>false,'error']
 * (mismo criterio que WhatsAppClient/TeamsNotifier). Las credenciales viven en config/themis.arca.
 */
class ArcaWsaaClient
{
    /** Devuelve el TA (token+sign) para un servicio, usando cache mientras sea valido. */
    public function obtenerTA(string $servicio = 'ws_sr_padron_a5'): array
    {
        $cacheKey = 'arca_ta_' . $servicio;
        $ta = Cache::get($cacheKey);
        if (is_array($ta) && !empty($ta['token']) && !empty($ta['sign'])) {
            return ['ok' => true, 'token' => $ta['token'], 'sign' => $ta['sign']];
        }

        $cert = $this->rutaExistente(config('themis.arca.cert'));
        $key  = $this->rutaExistente(config('themis.arca.key'));
        if (!$cert || !$key) {
            return ['ok' => false, 'error' => 'Faltan el certificado o la clave privada de ARCA (config themis.arca.cert/key).'];
        }

        try {
            $cms = $this->firmarTRA($this->construirTRA($servicio), $cert, $key, config('themis.arca.passphrase'));
            if ($cms === null) {
                return ['ok' => false, 'error' => 'No se pudo firmar el TRA con el certificado (revisar cert/clave/passphrase).'];
            }

            $resp = $this->loginCms($cms);
            if (!$resp['ok']) {
                return $resp;
            }

            $ta = $this->parsearTA($resp['xml']);
            if (!$ta) {
                return ['ok' => false, 'error' => 'La respuesta de WSAA no trajo token/sign.'];
            }

            // Cachea hasta la expiracion informada por AFIP, con un margen, sin pasar del TTL de config.
            $ttl = (int) config('themis.arca.ta_ttl', 36000);
            if (!empty($ta['exp'])) {
                $faltan = max(60, strtotime($ta['exp']) - time() - 300);
                $ttl = min($ttl, $faltan);
            }
            Cache::put($cacheKey, ['token' => $ta['token'], 'sign' => $ta['sign']], $ttl);

            return ['ok' => true, 'token' => $ta['token'], 'sign' => $ta['sign']];
        } catch (\Throwable $e) {
            Log::error('ARCA WSAA: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Error al autenticar contra WSAA: ' . $e->getMessage()];
        }
    }

    /** Arma el XML del TRA para el servicio pedido (ventana de validez 12h hacia atras/adelante). */
    protected function construirTRA(string $servicio): string
    {
        $ahora = time();
        $xml = new \SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><loginTicketRequest version="1.0"></loginTicketRequest>');
        $header = $xml->addChild('header');
        // uniqueId: identificador unico del requerimiento (segundos basta).
        $header->addChild('uniqueId', (string) $ahora);
        $header->addChild('generationTime', date('c', $ahora - 600));
        $header->addChild('expirationTime', date('c', $ahora + 600));
        $xml->addChild('service', $servicio);

        return $xml->asXML();
    }

    /** Firma el TRA en formato CMS/PKCS7 (DER->base64) con el certificado del estudio. */
    protected function firmarTRA(string $tra, string $cert, string $key, ?string $passphrase): ?string
    {
        $tmpIn  = tempnam(sys_get_temp_dir(), 'arca_tra_');
        $tmpOut = tempnam(sys_get_temp_dir(), 'arca_cms_');
        try {
            file_put_contents($tmpIn, $tra);

            $privateKey = $passphrase ? [file_get_contents($key), $passphrase] : file_get_contents($key);

            $ok = openssl_pkcs7_sign(
                $tmpIn,
                $tmpOut,
                'file://' . $cert,
                $privateKey,
                [],
                !PKCS7_DETACHED
            );
            if (!$ok) {
                return null;
            }

            // openssl_pkcs7_sign genera un mensaje MIME: extraemos el cuerpo base64 (CMS).
            $mime = file_get_contents($tmpOut);
            $partes = preg_split('/\n\s*\n/', $mime, 2);
            $cuerpo = isset($partes[1]) ? $partes[1] : $mime;

            return trim(preg_replace('/\n-----.*$/s', '', $cuerpo));
        } finally {
            @unlink($tmpIn);
            @unlink($tmpOut);
        }
    }

    /** Llama al metodo loginCms del WSAA con el CMS firmado. Devuelve ['ok','xml'] o ['ok'=>false,'error']. */
    protected function loginCms(string $cms): array
    {
        $wsdl = config('themis.arca.wsaa_wsdl');
        $client = new \SoapClient($wsdl, [
            'soap_version' => SOAP_1_2,
            'trace'        => true,
            'exceptions'   => true,
            'connection_timeout' => (int) config('themis.arca.timeout', 20),
        ]);
        $resp = $client->loginCms(['in0' => $cms]);
        $xml = $resp->loginCmsReturn ?? null;
        if (!$xml) {
            return ['ok' => false, 'error' => 'WSAA no devolvio loginCmsReturn.'];
        }

        return ['ok' => true, 'xml' => $xml];
    }

    /** Extrae token, sign y expirationTime del loginTicketResponse. */
    protected function parsearTA(string $xml): ?array
    {
        $ta = @simplexml_load_string($xml);
        if ($ta === false || !isset($ta->credentials)) {
            return null;
        }

        return [
            'token' => (string) $ta->credentials->token,
            'sign'  => (string) $ta->credentials->sign,
            'exp'   => isset($ta->header->expirationTime) ? (string) $ta->header->expirationTime : null,
        ];
    }

    /** Resuelve una ruta de cert/clave: absoluta tal cual, o relativa a storage/app. null si no existe. */
    protected function rutaExistente(?string $ruta): ?string
    {
        if (!$ruta) {
            return null;
        }
        if (is_file($ruta)) {
            return $ruta;
        }
        $enStorage = storage_path('app/' . ltrim($ruta, '/'));

        return is_file($enStorage) ? $enStorage : null;
    }
}
