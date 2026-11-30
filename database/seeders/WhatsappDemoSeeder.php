<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\WaContacto;
use App\Models\WaMensaje;
use Illuminate\Database\Seeder;

/**
 * Datos de demo para la bandeja de WhatsApp y la solapa del cliente.
 * Idempotente: marca los contactos con notas='DEMO' y los recrea en cada corrida.
 *
 *   Sembrar:  php artisan db:seed --class="Database\Seeders\WhatsappDemoSeeder"
 *   Limpiar:  WaContacto::where('notas','DEMO')->withTrashed()->get()->each->forceDelete();
 */
class WhatsappDemoSeeder extends Seeder
{
    public function run(): void
    {
        // Limpia demo previa (mensajes + contactos).
        $previos = WaContacto::where('notas', 'DEMO')->withTrashed()->get();
        foreach ($previos as $p) {
            WaMensaje::where('wa_contacto_id', $p->id)->delete();
            $p->forceDelete();
        }

        $clientes = Cliente::whereNull('deleted_at')->orderBy('id')->take(3)->get();

        // --- Lead nuevo (previsional), 3 sin leer, ventana abierta ---
        $a = $this->contacto('5491130000001', 'María González', null, 'nuevo', 3, 20, 5);
        $this->msg($a, 'in', 'text', 'Hola, buenas tardes', 45);
        $this->msg($a, 'in', 'text', 'Quería consultar por el trámite de jubilación de mi papá', 42);
        $this->msg($a, 'in', 'text', '¿Ustedes atienden casos de ANSES?', 5);

        // --- Lead en gestión (laboral), con respuesta desde el celular (echo) ---
        $b = $this->contacto('5491130000002', 'Carlos Pérez', null, 'en_gestion', 0, 18, 60);
        $this->msg($b, 'in', 'text', 'Buen día, me despidieron sin causa la semana pasada', 130);
        $this->msg($b, 'echo', 'text', 'Hola Carlos, lamento la situación. ¿Podés pasarme el telegrama de despido?', 120, 'read');
        $this->msg($b, 'in', 'document', null, 100, null, ['mime' => 'application/pdf', 'nombre' => 'Telegrama_despido.pdf']);
        $this->msg($b, 'echo', 'text', 'Perfecto, lo reviso y te confirmo cómo seguimos', 60, 'read');

        // --- Lead nuevo con adjuntos (imagen + documento), 2 sin leer ---
        $c = $this->contacto('5491130000003', 'Estudio Belgrano', null, 'nuevo', 2, 22, 15);
        $this->msg($c, 'in', 'text', 'Buenas, les enviamos la documentación de la sociedad', 30);
        $this->msg($c, 'in', 'image', null, 20, null, ['mime' => 'image/jpeg']);
        $this->msg($c, 'in', 'document', null, 15, null, ['mime' => 'application/pdf', 'nombre' => 'Estatuto.pdf']);

        // --- Lead descartado (spam) ---
        $d = $this->contacto('5491130000004', 'Promo Ofertas', null, 'descartado', 0, null, 600);
        $this->msg($d, 'in', 'text', '🎁 ¡Felicidades! Ganaste un premio, hacé click acá para reclamarlo', 600);

        // --- Lead con audio, ventana abierta ---
        $g = $this->contacto('5491130000007', 'Laura Fernández', null, 'nuevo', 1, 12, 3);
        $this->msg($g, 'in', 'text', 'Hola! Tengo una duda sobre una pensión por fallecimiento', 25);
        $this->msg($g, 'in', 'audio', null, 3, null, ['mime' => 'audio/ogg']);

        // --- Clientes reales vinculados (para ver la solapa del cliente) ---
        if (isset($clientes[0])) {
            $e = $this->contacto('5491130000005', $clientes[0]->nombre_completo, $clientes[0]->id, 'convertido', 1, 23, 8);
            $this->msg($e, 'in', 'text', 'Doctor, buenas. ¿Hay novedades del expediente?', 180);
            $this->msg($e, 'out', 'text', 'Hola, sí: ayer ingresó la resolución favorable 👍', 175, 'read');
            $this->msg($e, 'in', 'text', '¡Excelente noticia! Muchas gracias', 170);
            $this->msg($e, 'echo', 'audio', null, 20, 'read', ['mime' => 'audio/ogg']);
            $this->msg($e, 'in', 'text', 'Perfecto, quedo atento entonces', 8);
        }

        if (isset($clientes[1])) {
            $f = $this->contacto('5491130000006', $clientes[1]->nombre_completo, $clientes[1]->id, 'convertido', 0, null, 2880);
            $this->msg($f, 'in', 'text', 'Buenas, ¿me recuerdan la fecha de la audiencia?', 3000);
            $this->msg($f, 'out', 'text', 'Hola, es el 15 a las 10:00 hs en el juzgado laboral N°3', 2880, 'delivered');
        }

        if (isset($clientes[2])) {
            $h = $this->contacto('5491130000008', $clientes[2]->nombre_completo, $clientes[2]->id, 'convertido', 2, 10, 2);
            $this->msg($h, 'in', 'text', 'Les paso el comprobante de pago de la tasa', 12);
            $this->msg($h, 'in', 'image', null, 2, null, ['mime' => 'image/png']);
        }

        $total = WaContacto::where('notas', 'DEMO')->count();
        $this->command->info("WhatsApp demo: {$total} conversaciones creadas.");
    }

    private function contacto($wa, $nombre, $clienteId, $leadEstado, $noLeidos, $ventanaHoras, $ultimoHaceMin)
    {
        return WaContacto::create([
            'wa_id'             => $wa,
            'telefono'          => '+' . $wa,
            'profile_name'      => $nombre,
            'cliente_id'        => $clienteId,
            'lead_estado'       => $leadEstado,
            'no_leidos'         => $noLeidos,
            'ventana_expira_at' => $ventanaHoras !== null ? now()->addHours($ventanaHoras) : now()->subHours(5),
            'ultimo_mensaje_at' => now()->subMinutes($ultimoHaceMin),
            'notas'             => 'DEMO',
        ]);
    }

    private function msg($c, $dir, $tipo, $cuerpo, $haceMin, $estado = null, $media = [])
    {
        return WaMensaje::create([
            'wa_contacto_id' => $c->id,
            'wa_message_id'  => 'wamid.DEMO.' . uniqid('', true),
            'direccion'      => $dir,
            'tipo'           => $tipo,
            'cuerpo'         => $cuerpo,
            'media_id'       => isset($media['mime']) ? 'demo-media' : null,
            'media_mime'     => $media['mime'] ?? null,
            'media_nombre'   => $media['nombre'] ?? null,
            'estado'         => $estado,
            'wa_timestamp'   => now()->subMinutes($haceMin),
            'raw'            => ['demo' => true],
        ]);
    }
}
