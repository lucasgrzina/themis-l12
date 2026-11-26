<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddTipoFacturacionToTimeHorasTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('time_horas', function (Blueprint $table) {
            // Clasificacion obligatoria de la hora al cargarla:
            //   'abono'         => Facturable por abono/presupuesto
            //   'por_hora'      => Facturable por hora
            //   'no_facturable' => No facturable
            // Nullable para no romper filas de timer en curso / pendientes sin vincular.
            $table->string('tipo_facturacion', 20)->nullable()->after('facturar');
        });

        // Backfill de lo ya cargado segun el booleano facturar existente.
        DB::table('time_horas')->where('facturar', 1)->update(['tipo_facturacion' => 'por_hora']);
        DB::table('time_horas')->where('facturar', 0)->update(['tipo_facturacion' => 'no_facturable']);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('time_horas', function (Blueprint $table) {
            $table->dropColumn('tipo_facturacion');
        });
    }
}
