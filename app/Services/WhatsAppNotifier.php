<?php

namespace App\Services;

use App\Events\WaMensajeRecibido;
use App\Models\Cliente;
use App\Models\WaContacto;
use App\Models\WaMensaje;
use App\Models\WaTemplate;
use App\Support\WaPhone;
use Illuminate\Support\Facades\Log;

/**
 * Motor de avisos automaticos por WhatsApp (Fase 4B). Analogo a TeamsNotifier: dado un cliente y
 * un evento/plantilla, resuelve el numero, envia la plantilla aprobada y registra el mensaje en el
 * hilo. NO lanza excepciones (un fallo de WhatsApp no debe romper la operacion de Themis).
 *
 * Alcance acordado: "cualquier cliente con telefono" -> si el cliente no tiene conversacion, se crea
 * una a partir del primer telefono de su ficha (el envio de plantilla inicia la conversacion).
 * Sin enganche automatico a eventos todavia: se dispara a mano (endpoint) o por codigo.
 */
class WhatsAppNotifier
{
    protected $client;

    public function __construct(WhatsAppClient $client)
    {
        $this->client = $client;
    }

    /** Avisa a un cliente con la plantilla aprobada asociada a un evento de Themis. */
    public function avisarPorEvento($cliente, string $evento, array $valores = [], $user = null): array
    {
        $tpl = WaTemplate::aprobadas()->porEvento($evento)->first();
        if (!$tpl) {
            return ['ok' => false, 'error' => "No hay una plantilla aprobada asociada al evento '{$evento}'."];
        }
        return $this->avisar($cliente, $tpl, $valores, $user);
    }

    /** Avisa a un cliente con una plantilla concreta. */
    public function avisar($cliente, WaTemplate $tpl, array $valores = [], $user = null): array
    {
        $cliente = $cliente instanceof Cliente ? $cliente : Cliente::find($cliente);
        if (!$cliente) {
            return ['ok' => false, 'error' => 'El cliente no existe.'];
        }

        foreach ($tpl->placeholdersCuerpo() as $p) {
            if (!isset($valores[$p]) || trim((string) $valores[$p]) === '') {
                return ['ok' => false, 'error' => 'Faltan variables de la plantilla.'];
            }
        }

        $contacto = $this->resolverContacto($cliente);
        if (!$contacto) {
            return ['ok' => false, 'error' => 'El cliente no tiene un teléfono válido para enviar WhatsApp.'];
        }

        $componentes = $tpl->componentesEnvio($valores);
        $res = $this->client->enviarTemplate($contacto->wa_id, $tpl->meta_name, $tpl->idioma, $componentes);
        if (empty($res['ok'])) {
            Log::warning("WhatsAppNotifier: no se pudo avisar al cliente {$cliente->id}: " . ($res['error'] ?? 'error'));
            return ['ok' => false, 'error' => $res['error'] ?? 'error de WhatsApp', 'contacto_id' => $contacto->id];
        }

        $mensaje = $this->registrarSaliente($contacto, [
            'wa_message_id' => $res['wamid'] ?? null,
            'tipo'          => 'template',
            'cuerpo'        => $tpl->render($valores),
        ], $user);

        return ['ok' => true, 'wamid' => $res['wamid'] ?? null, 'contacto_id' => $contacto->id, 'mensaje_id' => $mensaje->id];
    }

    /**
     * Resuelve (o crea) la conversacion de un cliente para poder enviarle.
     * 1) conversacion ya vinculada al cliente; 2) contacto existente que matchee su telefono
     * (se vincula); 3) crea una conversacion nueva a partir del primer telefono de la ficha.
     */
    public function resolverContacto(Cliente $cliente): ?WaContacto
    {
        $c = WaContacto::where('cliente_id', $cliente->id)
            ->orderByDesc('ultimo_mensaje_at')
            ->first();
        if ($c) {
            return $c;
        }

        $tel = collect((array) $cliente->telefonos)->pluck('val')->filter()->first();
        $digitos = WaPhone::digitos($tel);
        if (strlen($digitos) < 8) {
            return null;
        }

        $clave = WaPhone::claveComparacion($digitos);
        $existente = WaContacto::where('wa_id', 'like', "%{$clave}%")->first();
        if ($existente) {
            if (!$existente->cliente_id) {
                $existente->cliente_id  = $cliente->id;
                $existente->lead_estado = 'convertido';
                $existente->save();
            }
            return $existente;
        }

        return WaContacto::create([
            'wa_id'        => $digitos,
            'telefono'     => WaPhone::e164($digitos),
            'profile_name' => $cliente->nombre_completo,
            'cliente_id'   => $cliente->id,
            'lead_estado'  => 'convertido',
            'notas'        => 'Conversación iniciada por aviso automático.',
        ]);
    }

    /** Registra el saliente en el hilo, actualiza la conversacion y lo emite por Reverb. */
    protected function registrarSaliente(WaContacto $contacto, array $attrs, $user): WaMensaje
    {
        $userId = $user ? (is_object($user) ? $user->id : $user) : null;

        $mensaje = WaMensaje::create(array_merge([
            'wa_contacto_id' => $contacto->id,
            'direccion'      => 'out',
            'estado'         => 'sent',
            'user_id'        => $userId,
            'wa_timestamp'   => now(),
        ], $attrs));

        $contacto->update(['ultimo_mensaje_at' => now()]);

        try {
            broadcast(new WaMensajeRecibido($mensaje->load('contacto')));
        } catch (\Exception $e) {
            Log::warning('WhatsAppNotifier: no se pudo emitir el broadcast: ' . $e->getMessage());
        }

        return $mensaje;
    }
}
