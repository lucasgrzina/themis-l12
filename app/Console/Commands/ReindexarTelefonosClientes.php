<?php

namespace App\Console\Commands;

use App\Models\Cliente;
use App\Models\ClienteTelefono;
use Illuminate\Console\Command;

/**
 * Reconstruye por completo el indice cliente_telefonos a partir de clientes.telefonos.
 *
 * Normalmente el indice se mantiene solo (ClienteObserver al guardar un cliente). Este comando
 * es para el backfill inicial y para recalcular todo si cambia la logica de parseo (WaPhone).
 *
 * Uso: php artisan clientes:reindexar-telefonos
 */
class ReindexarTelefonosClientes extends Command
{
    protected $signature = 'clientes:reindexar-telefonos';

    protected $description = 'Reconstruye el indice normalizado cliente_telefonos (match por telefono de WhatsApp)';

    public function handle(): int
    {
        ClienteTelefono::truncate();

        $clientes = 0;
        Cliente::query()->orderBy('id')->chunkById(500, function ($chunk) use (&$clientes) {
            foreach ($chunk as $cliente) {
                $cliente->sincronizarTelefonosNormalizados();
                $clientes++;
            }
        });

        $telefonos = ClienteTelefono::count();
        $this->info("Listo. Clientes procesados: {$clientes}. Telefonos indexados: {$telefonos}.");

        return self::SUCCESS;
    }
}
