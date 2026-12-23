<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * cliente_telefonos: indice normalizado (solo digitos) de los telefonos de cada cliente.
 *
 * El campo clientes.telefonos es un JSON de texto libre y sucio (numeros con espacios,
 * guiones, barras, nombres mezclados y varios numeros por entrada). Para poder cruzar un
 * wa_id de WhatsApp contra esos telefonos de forma confiable e indexada, se derivan aca:
 *   - digitos: el numero completo solo-digitos (ej. "1122003344", "5491122003344").
 *   - clave:   los ultimos 10 digitos (numero nacional AR sin pais ni 9 de celular),
 *              que es la llave de match contra WaPhone::claveComparacion(wa_id).
 *   - raw:     el texto original del numero (trazabilidad).
 *   - desc:    el descriptor del JSON del telefono (prop "desc" historica o "tipo" nueva).
 *
 * La tabla es un indice DERIVADO: la reconstruye ClienteObserver al guardar un cliente y el
 * comando `clientes:reindexar-telefonos`. No es fuente de verdad; clientes.telefonos lo sigue
 * siendo. Sin timestamps a proposito (filas efimeras, se regeneran por cliente).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cliente_telefonos', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('cliente_id');
            $table->string('digitos', 32);           // numero completo solo-digitos
            $table->string('clave', 10);             // ultimos 10 digitos (match con el wa_id)
            $table->string('raw', 190)->nullable();  // texto original del numero
            $table->string('desc', 100)->nullable(); // descriptor del JSON (desc|tipo)

            $table->index('cliente_id');
            $table->index('clave');                  // match por igualdad (sugeridos + intake)
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cliente_telefonos');
    }
};
