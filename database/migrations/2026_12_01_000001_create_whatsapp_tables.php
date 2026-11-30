<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modulo WhatsApp (Cloud API + Coexistence).
 *
 *  - wa_contactos: un registro por numero de WhatsApp (lead o cliente). Es la llave de
 *    vinculacion contra clientes.telefonos (normalizado a E.164). Tambien guarda el estado
 *    de la conversacion (ventana de 24h, no leidos) porque con un unico numero la relacion
 *    contacto<->conversacion es 1:1. Si en el futuro hay varios numeros, separar en wa_conversaciones.
 *  - wa_mensajes: bitacora inmutable de mensajes (entrantes, salientes y echoes de la app Business).
 *  - wa_templates: cache de plantillas aprobadas en Meta + mapeo a eventos/variables de Themis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_contactos', function (Blueprint $table) {
            $table->increments('id');
            $table->string('wa_id')->unique();               // id de WhatsApp (telefono sin +, ej 54911...)
            $table->string('telefono')->nullable();          // E.164 normalizado (+54911...)
            $table->string('profile_name')->nullable();      // nombre de perfil de WhatsApp
            $table->integer('cliente_id')->nullable();       // clientes.id (null = lead sin vincular)
            $table->string('lead_estado')->default('nuevo'); // nuevo|en_gestion|descartado|convertido
            $table->integer('user_id')->nullable();          // usuario que lo gestiona (opcional)
            $table->timestamp('ventana_expira_at')->nullable(); // fin de la ventana de 24h de servicio
            $table->unsignedInteger('no_leidos')->default(0);
            $table->boolean('archivada')->default(false);
            $table->timestamp('ultimo_mensaje_at')->nullable();
            $table->text('notas')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('cliente_id');
            $table->index('telefono');
            $table->index('lead_estado');
        });

        Schema::create('wa_mensajes', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('wa_contacto_id');
            $table->string('wa_message_id')->nullable()->unique(); // wamid de Meta
            $table->string('direccion', 8);                        // in|out|echo
            $table->string('tipo', 24)->default('text');           // text|image|audio|video|document|sticker|location|template|interactive|system
            $table->text('cuerpo')->nullable();                    // texto o caption
            $table->string('media_id')->nullable();                // id de media en Meta (para descargar)
            $table->string('media_mime')->nullable();
            $table->string('media_nombre')->nullable();
            $table->integer('documento_cliente_id')->nullable();   // si se guardo en la solapa Docs del cliente
            $table->string('estado')->nullable();                  // sent|delivered|read|failed (solo out)
            $table->text('error')->nullable();
            $table->integer('user_id')->nullable();                // quien lo envio desde Themis
            $table->timestamp('wa_timestamp')->nullable();         // timestamp del evento en WhatsApp
            $table->json('raw')->nullable();                       // payload crudo del evento
            $table->timestamps();

            $table->index('wa_contacto_id');
            $table->index('documento_cliente_id');
            $table->foreign('wa_contacto_id')
                ->references('id')->on('wa_contactos')
                ->onDelete('cascade');
        });

        Schema::create('wa_templates', function (Blueprint $table) {
            $table->increments('id');
            $table->string('meta_name');                 // nombre de la plantilla en Meta
            $table->string('idioma')->default('es_AR');  // locale de la plantilla
            $table->string('categoria')->nullable();     // MARKETING|UTILITY|AUTHENTICATION
            $table->string('estado')->nullable();        // APPROVED|PENDING|REJECTED
            $table->text('cuerpo')->nullable();          // texto con {{1}}, {{2}}... para preview
            $table->json('variables')->nullable();       // mapeo {{n}} -> campo de Themis
            $table->string('evento')->nullable();        // disparador de Themis asociado (opcional)
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['meta_name', 'idioma'], 'wa_templates_name_idioma_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_mensajes');
        Schema::dropIfExists('wa_templates');
        Schema::dropIfExists('wa_contactos');
    }
};
