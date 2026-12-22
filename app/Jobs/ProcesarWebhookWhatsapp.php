<?php

namespace App\Jobs;

use App\Services\WhatsAppProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Procesa (async, cola database) el payload crudo del webhook de WhatsApp. El controller responde
 * 200 al instante y encola esto: asi no se bloquea a Meta ni se pierden mensajes en picos.
 */
class ProcesarWebhookWhatsapp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $backoff = 10;

    /** @var array */
    public $payload;

    public function __construct(array $payload)
    {
        $this->payload = $payload;
    }

    public function handle(WhatsAppProcessor $processor): void
    {
        foreach ($this->payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                $field = $change['field'] ?? '';
                try {
                    $processor->procesarValue($value, $field);
                } catch (\Exception $e) {
                    Log::error('WhatsApp: error procesando change (' . $field . '): ' . $e->getMessage());
                }
            }
        }
    }
}
