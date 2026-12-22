<?php

namespace App\Console\Commands;

use App\Models\WaTemplate;
use App\Services\WhatsAppClient;
use Illuminate\Console\Command;

/**
 * Sincroniza las plantillas (message templates) de la WABA de Meta a la tabla wa_templates.
 *
 * Trae name, language, status, category y components por Graph API, extrae el texto del BODY y
 * sus placeholders, y hace upsert por (meta_name, idioma). Las plantillas que ya no existen en
 * Meta se marcan inactivas (no se borran, para no romper historial/mapeos a eventos).
 *
 * Uso: php artisan whatsapp:sync-templates
 */
class WhatsappSyncTemplates extends Command
{
    protected $signature = 'whatsapp:sync-templates {--prune : Marca inactivas las plantillas que ya no están en Meta}';

    protected $description = 'Sincroniza las plantillas aprobadas de WhatsApp (Meta) a wa_templates';

    public function handle(WhatsAppClient $client): int
    {
        $res = $client->listarTemplates();
        if (empty($res['ok'])) {
            $this->error('No se pudieron listar las plantillas: ' . ($res['error'] ?? 'error desconocido'));
            return self::FAILURE;
        }

        $vistas = [];
        $creadas = 0;
        $actualizadas = 0;

        foreach ($res['templates'] as $t) {
            $name   = $t['name'] ?? null;
            $idioma = $t['language'] ?? null;
            if (!$name || !$idioma) {
                continue;
            }

            $parsed = WaTemplate::parsearComponentes($t['components'] ?? []);

            $tpl = WaTemplate::firstOrNew(['meta_name' => $name, 'idioma' => $idioma]);
            $existia = $tpl->exists;

            $tpl->categoria = $t['category'] ?? null;
            $tpl->estado    = $t['status'] ?? null;
            $tpl->cuerpo    = $parsed['cuerpo'];
            $tpl->variables = $parsed['variables'];
            $tpl->activo    = true;
            $tpl->save();

            $vistas[] = $tpl->id;
            $existia ? $actualizadas++ : $creadas++;

            $this->line(sprintf('  %-8s %-28s %-8s %s', $tpl->estado, $name, $idioma, '{{' . count($parsed['variables']) . ' var}}'));
        }

        $podadas = 0;
        if ($this->option('prune') && $vistas) {
            $podadas = WaTemplate::whereNotIn('id', $vistas)->where('activo', true)->update(['activo' => false]);
        }

        $this->info(sprintf('Listas %d plantillas: %d nuevas, %d actualizadas%s.',
            count($res['templates']), $creadas, $actualizadas,
            $podadas ? ", {$podadas} marcadas inactivas" : ''));

        return self::SUCCESS;
    }
}
