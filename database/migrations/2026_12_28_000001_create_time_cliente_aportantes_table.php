<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Empresas (clientes) cuyas horas se agregan a las de otro cliente para la
 * liquidacion. Ej.: SAVARY absorbe las horas de RENACA HOLDING, RENACA
 * INMOBILIARIA, RENACA COMERCIAL y COLLAZO. Los aportantes NO se liquidan de
 * forma independiente: sus horas se suman al cliente destino y se valuan con
 * las tarifas/participaciones/parametros del destino.
 *
 * Reglas (se validan tambien en la API):
 * - un aportante pertenece a un solo destino (cliente_aportante_id unico);
 * - sin cadenas: un destino no puede ser aportante, ni un aportante ser destino.
 */
class CreateTimeClienteAportantesTable extends Migration
{
    public function up()
    {
        Schema::create('time_cliente_aportantes', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('cliente_destino_id')->index();
            $table->unsignedInteger('cliente_aportante_id');
            $table->timestamps();
            $table->softDeletes();
            // Un aportante activo apunta a un solo destino.
            $table->unique(['cliente_aportante_id', 'deleted_at'], 'time_cliente_aportantes_aportante_uq');
        });
    }

    public function down()
    {
        Schema::dropIfExists('time_cliente_aportantes');
    }
}
