<?php

namespace App\Models;

use Eloquent as Model;

/**
 * Class WaTemplate
 * @package App\Models
 *
 * Plantilla aprobada en Meta + mapeo a eventos/variables de Themis. Se usa para iniciar
 * conversacion o enviar fuera de la ventana de 24h (avisos automaticos de tramites/juicios).
 *
 * @property string meta_name
 * @property string idioma
 * @property string estado
 * @property array variables
 * @property string evento
 */
class WaTemplate extends Model
{
    public $table = 'wa_templates';

    /**
     * Catalogo de eventos de Themis que una plantilla puede atender (mapeo evento -> template).
     * El motor WhatsAppNotifier busca la plantilla por su 'evento'. Sin enganche automatico aun:
     * estos eventos se disparan a mano o por codigo. Agregar aca al definir nuevos disparadores.
     */
    const EVENTOS = [
        'bienvenida'    => 'Bienvenida / inicio de gestión',
        'cambio_estado' => 'Cambio de estado de trámite',
        'vencimiento'   => 'Vencimiento / fecha próxima',
        'aviso_general' => 'Aviso general',
    ];

    // Eventos con disparador implementado. Los demas del catalogo (EVENTOS) quedan
    // ocultos del combo hasta que se enganche su disparo (observer/cron). Para activar
    // uno, agregar su clave aca una vez que algo llame a WhatsAppNotifier::avisarPorEvento.
    const EVENTOS_ACTIVOS = ['bienvenida', 'aviso_general'];

    /** Subconjunto de EVENTOS que hoy tiene disparador (para mapear/avisar). */
    public static function eventosDisponibles(): array
    {
        return array_intersect_key(self::EVENTOS, array_flip(self::EVENTOS_ACTIVOS));
    }

    public $fillable = [
        'meta_name',
        'idioma',
        'categoria',
        'estado',
        'cuerpo',
        'variables',
        'evento',
        'activo',
    ];

    protected $casts = [
        'variables' => 'array',
        'activo'    => 'boolean',
    ];

    public function scopeAprobadas($query)
    {
        return $query->where('estado', 'APPROVED')->where('activo', true);
    }

    /** Plantilla asociada a un evento de Themis (para el motor de avisos). */
    public function scopePorEvento($query, string $evento)
    {
        return $query->where('evento', $evento);
    }

    /**
     * Placeholders de un texto de plantilla: {{1}}, {{2}} (posicionales) o {{nombre}} (nombrados).
     * Devuelve la lista en el orden en que aparecen, sin repetir.
     */
    public static function placeholders(?string $texto): array
    {
        preg_match_all('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', (string) $texto, $m);
        return array_values(array_unique($m[1]));
    }

    /**
     * Extrae del arreglo 'components' de Meta el texto del BODY y sus placeholders.
     * @return array{cuerpo: ?string, variables: array}
     */
    public static function parsearComponentes(array $components): array
    {
        $cuerpo = null;
        foreach ($components as $c) {
            if (strtoupper($c['type'] ?? '') === 'BODY') {
                $cuerpo = $c['text'] ?? null;
                break;
            }
        }
        return [
            'cuerpo'    => $cuerpo,
            'variables' => self::placeholders($cuerpo),
        ];
    }

    /** Placeholders de esta plantilla (desde 'variables' o, en su defecto, parseando el cuerpo). */
    public function placeholdersCuerpo(): array
    {
        $vars = (array) $this->variables;
        return $vars ?: self::placeholders($this->cuerpo);
    }

    /**
     * Sustituye los placeholders del cuerpo por sus valores para una previsualizacion legible.
     * $valores: mapa placeholder => texto (ej. ['1' => 'Juan', '2' => 'sucesión']).
     */
    public function render(array $valores): string
    {
        return preg_replace_callback('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', function ($m) use ($valores) {
            $k = $m[1];
            return isset($valores[$k]) && $valores[$k] !== '' ? $valores[$k] : $m[0];
        }, (string) $this->cuerpo);
    }

    /**
     * Arma el 'components' de la Cloud API con los parametros del BODY. Soporta placeholders
     * posicionales ({{1}}) y nombrados ({{nombre}}). Solo se cubren variables de BODY (no header/botones).
     * $valores: mapa placeholder => texto.
     */
    public function componentesEnvio(array $valores): array
    {
        $placeholders = $this->placeholdersCuerpo();
        if (empty($placeholders)) {
            return [];
        }

        $nombrados = false;
        foreach ($placeholders as $p) {
            if (!ctype_digit((string) $p)) {
                $nombrados = true;
                break;
            }
        }

        if (!$nombrados) {
            // Posicionales: ordenados por numero.
            $orden = $placeholders;
            sort($orden, SORT_NUMERIC);
            $parametros = [];
            foreach ($orden as $p) {
                $parametros[] = ['type' => 'text', 'text' => (string) ($valores[$p] ?? '')];
            }
        } else {
            $parametros = [];
            foreach ($placeholders as $p) {
                $parametros[] = ['type' => 'text', 'parameter_name' => $p, 'text' => (string) ($valores[$p] ?? '')];
            }
        }

        return [[
            'type'       => 'body',
            'parameters' => $parametros,
        ]];
    }
}
