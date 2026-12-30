<?php
Route::post('upload/docs', 'UploadsApiController@docs');

Route::post('authenticate', 'AuthenticateController@authenticate');
Route::post('authenticate/refresh', 'AuthenticateController@refresh');
Route::post('forgot-password', 'ForgotPasswordAPIController@forgot');

// Webhook de WhatsApp Cloud API (sin jwt.auth: Meta no envia token).
Route::get('webhooks/whatsapp', 'WebhookWhatsappController@verify');
Route::post('webhooks/whatsapp', 'WebhookWhatsappController@handle');

Route::get('general-data','GeneralDataAPIController@index');
Route::post('general-datas',function() {
    return response()->json([]);
});


Route::group(['middleware' => ['jwt.auth']], function()
{
    // Autorizacion de canales privados de broadcasting (Reverb). Se registra ACA, en el mismo
    // pipeline que el resto de la API (api + jwt.auth, SIN CSRF y con respuestas JSON), porque el
    // endpoint que arma withBroadcasting queda sujeto a CSRF/sesion web y devuelve 419/HTML al SPA.
    // Al registrarse antes que withBroadcasting, esta ruta gana el match de api/broadcasting/auth.
    Route::post('broadcasting/auth', function (\Illuminate\Http\Request $request) {
        return \Illuminate\Support\Facades\Broadcast::auth($request);
    });

    Route::group(['prefix' => 'combos'],function() {
        Route::get('usuarios','CombosAPIController@usuarios');
        Route::get('roles','CombosAPIController@roles');
        Route::get('acciones','CombosAPIController@acciones');
        Route::get('cond-iva','CombosAPIController@condIva');
        Route::get('areas','CombosAPIController@areas');
        Route::get('doc-requerida','CombosAPIController@docRequerida');
        Route::get('paises','CombosAPIController@paises');
        Route::get('provincias','CombosAPIController@provincias');
        Route::get('tipo-doc','CombosAPIController@tipoDoc');
        Route::get('colegas','CombosAPIController@colegas');
        Route::get('tipo-tramites','CombosAPIController@tipoTramites');
        Route::get('responsables/{areaId}','CombosAPIController@responsables');
        Route::get('doc-requerida-tt/{ttId}','CombosAPIController@docRequeridaTT');
        Route::get('doc-requerida-ta/{ttId}','CombosAPIController@docRequeridaTA');
        Route::get('am-cliente','CombosAPIController@amCliente');
        Route::get('alta-rapida','AltaRapidaClienteAPIController@combos');
        Route::get('solapa-requerimientos/{areaId}','CombosAPIController@solapaRequerimientos');
        Route::get('solapa-tramites/{areaId}','CombosAPIController@solapaTramites');
        Route::get('solapa-avisos','CombosAPIController@solapaAvisos');
        Route::get('exp-judicial/{areaId}','CombosAPIController@expJudicial');
        Route::group(['prefix' => 'informes'],function() {
            Route::get('ucadep/{areaId}','CombosAPIController@infUcadep');
            Route::get('beneficios/{areaId}','CombosAPIController@infBeneficios');
            Route::get('tramites/{areaId}','CombosAPIController@infBeneficios');
            Route::get('requerimientos-empresas/{areaId}','CombosAPIController@infReqEmpresas');
            Route::get('tramites-historicos/{areaId}','CombosAPIController@infTramitesHistoricos');
        });
        Route::group(['prefix' => 'time'],function() {
            Route::get('abogados','CombosAPIController@timeAbogados');
            Route::get('categorias-abogado','CombosAPIController@timeCategoriasAbogado');
            Route::get('clientes-liquidables','CombosAPIController@timeClientesLiquidables');
            Route::get('clientes/{con_horas?}','CombosAPIController@timeClientes');
            Route::get('am-horas','CombosAPIController@timeAMHoras');
            Route::get('referencias/{cliente_id}','CombosAPIController@timeReferencias');
        });        
        //Route::get('solapa-time-horas','CombosAPIController@solapaTimeHoras');
    });

    Route::get('avisos-clientes/vencimientos', 'AvisoClienteAPIController@vencimientos');
    Route::get('avisos-clientes/pendientes/cant', 'AvisoClienteAPIController@cantPendientes');
    Route::get('avisos-clientes/pendientes', 'AvisoClienteAPIController@pendientes');
    Route::put('avisos-clientes/descartar/{id}', 'AvisoClienteAPIController@descartar');
    Route::put('avisos-clientes/posponer/{id}', 'AvisoClienteAPIController@posponer');
    //Route::resource('avisos-clientes', 'AvisoClienteAPIController');

    // WhatsApp: bandeja (recepcionistas) + solapa del cliente. Lectura (Fase 1).
    Route::get('whatsapp/no-leidos', 'WhatsappAPIController@noLeidos');
    Route::get('whatsapp/conversaciones', 'WhatsappAPIController@conversaciones');
    Route::get('whatsapp/conversaciones/{id}/mensajes', 'WhatsappAPIController@mensajes');
    Route::put('whatsapp/conversaciones/{id}/leido', 'WhatsappAPIController@marcarLeido');
    Route::get('whatsapp/cliente/{clienteId}', 'WhatsappAPIController@porCliente');
    // Fase 3: busqueda de clientes y candidatos para vincular leads (lectura).
    Route::get('whatsapp/clientes/buscar', 'WhatsappAPIController@buscarClientes');
    Route::get('whatsapp/conversaciones/{id}/candidatos', 'WhatsappAPIController@candidatos');
    // Fase 4: plantillas aprobadas (lectura).
    Route::get('whatsapp/templates', 'WhatsappAPIController@templates');

    // WhatsApp: envio (ventana 24h) + guardar adjunto en Docs (Fase 2) + gestion de leads (Fase 3).
    // Requiere permiso de escritura.
    Route::group(['middleware' => 'can:whatsapp:U'], function () {
        Route::post('whatsapp/conversaciones/{id}/enviar', 'WhatsappAPIController@enviar');
        Route::post('whatsapp/conversaciones/{id}/enviar-media', 'WhatsappAPIController@enviarMedia');
        Route::post('whatsapp/conversaciones/{id}/enviar-template', 'WhatsappAPIController@enviarTemplate');
        Route::post('whatsapp/mensajes/{id}/guardar-doc', 'WhatsappAPIController@guardarEnDocs');
        // Fase 4B: administracion de plantillas (mapeo evento) + motor de avisos.
        Route::get('whatsapp/templates/admin', 'WhatsappAPIController@templatesAdmin');
        Route::put('whatsapp/templates/{id}', 'WhatsappAPIController@actualizarTemplate');
        Route::post('whatsapp/templates/sync', 'WhatsappAPIController@sincronizarTemplates');
        Route::get('whatsapp/eventos', 'WhatsappAPIController@eventos');
        Route::post('whatsapp/clientes/{clienteId}/avisar', 'WhatsappAPIController@avisarCliente');
        Route::post('whatsapp/clientes/{clienteId}/avisar-evento', 'WhatsappAPIController@avisarClientePorEvento');
        // Fase 3: leads.
        Route::post('whatsapp/conversaciones/{id}/vincular', 'WhatsappAPIController@vincular');
        Route::post('whatsapp/conversaciones/{id}/desvincular', 'WhatsappAPIController@desvincular');
        Route::post('whatsapp/conversaciones/{id}/descartar', 'WhatsappAPIController@descartar');
        Route::post('whatsapp/conversaciones/{id}/reactivar', 'WhatsappAPIController@reactivar');
    });

    Route::get('dashboard', 'DashboardAPIController@index');
    Route::get('user', 'UserController@user');

    Route::post('user/password/update', 'UserController@updatePassword');

    Route::delete('areas/eliminar-seleccion', 'AreaAPIController@removeSelected');
    Route::resource('areas', 'AreaAPIController');
    
    /*Route::delete('clientes/requerimientos/{id}', 'ClienteAPIController@destroyRequerimientos');
    Route::put('clientes/requerimientos/{id}', 'ClienteAPIController@updateRequerimientos');
    Route::post('clientes/requerimientos', 'ClienteAPIController@storeRequerimientos');*/

    /*Route::delete('clientes/observaciones/{id}', 'ClienteAPIController@destroyObservaciones');
    Route::put('clientes/observaciones/{id}', 'ClienteAPIController@updateObservaciones');
    Route::post('clientes/observaciones', 'ClienteAPIController@storeObservaciones');*/
    /*Route::delete('clientes/documentos/{id}', 'ClienteAPIController@destroyDocumentos');
    Route::put('clientes/documentos/{id}', 'ClienteAPIController@updateDocumentos');
    Route::post('clientes/documentos', 'ClienteAPIController@storeDocumentos');*/
    Route::delete('clientes/{id}/eliminar-seleccion', 'ClienteAPIController@removeSelected');

    Route::delete('clientes/{id}/documentos/{oid}', 'ClienteAPIController@destroyDocumentos');
    Route::put('clientes/{id}/documentos/{oid}', 'ClienteAPIController@updateDocumentos');
    Route::post('clientes/{id}/documentos', 'ClienteAPIController@storeDocumentos');    
    Route::get('clientes/{id}/documentos', 'ClienteAPIController@getDocumentos');


    Route::delete('clientes/{id}/observaciones/{oid}', 'ClienteAPIController@destroyObservaciones');
    Route::put('clientes/{id}/observaciones/{oid}', 'ClienteAPIController@updateObservaciones');
    Route::post('clientes/{id}/observaciones', 'ClienteAPIController@storeObservaciones');    
    Route::get('clientes/{id}/observaciones', 'ClienteAPIController@getObservaciones');

    Route::delete('clientes/{id}/avisos/{oid}', 'ClienteAPIController@destroyAvisos');
    Route::put('clientes/{id}/avisos/descartar/{aid}', 'ClienteAPIController@descartarAvisos');
    Route::put('clientes/{id}/avisos/{oid}', 'ClienteAPIController@updateAvisos');
    Route::post('clientes/{id}/avisos', 'ClienteAPIController@storeAvisos');    
    Route::get('clientes/{id}/avisos', 'ClienteAPIController@getAvisos');

    
    Route::delete('clientes/{id}/requerimientos/{rid}', 'ClienteAPIController@destroyRequerimientos');
    Route::put('clientes/{id}/requerimientos/asignar-tramite/{rid}', 'ClienteAPIController@asignarTramiteRequerimientos');
    Route::put('clientes/{id}/requerimientos/{rid}', 'ClienteAPIController@updateRequerimientos');
    Route::post('clientes/{id}/requerimientos', 'ClienteAPIController@storeRequerimientos');    
    Route::get('clientes/{id}/requerimientos/{rid}/enviar-doc-email', 'ClienteAPIController@enviarDocRequerimiento');
    Route::get('clientes/{id}/requerimientos', 'ClienteAPIController@getRequerimientos');

    Route::delete('clientes/{id}/tramites/{tid}/beneficios/{benid}', 'TramiteClienteAPIController@destroyBeneficios');
    Route::get('clientes/{id}/tramites/{tid}/beneficios', 'TramiteClienteAPIController@getBeneficios');
    Route::post('clientes/{id}/tramites/{tid}/beneficios', 'TramiteClienteAPIController@storeBeneficios');    
    Route::put('clientes/{id}/tramites/{tid}/beneficios/{benid}', 'TramiteClienteAPIController@updateBeneficios');    

    Route::delete('clientes/{id}/tramites/{tid}/conciliacion/{benid}', 'TramiteClienteAPIController@destroyConciliacion');
    Route::get('clientes/{id}/tramites/{tid}/conciliacion', 'TramiteClienteAPIController@getConciliacion');
    Route::post('clientes/{id}/tramites/{tid}/conciliacion', 'TramiteClienteAPIController@storeConciliacion');    
    Route::put('clientes/{id}/tramites/{tid}/conciliacion/{benid}', 'TramiteClienteAPIController@updateConciliacion');

    Route::delete('clientes/{id}/tramites/{tid}', 'ClienteAPIController@destroyTramites');
    Route::put('clientes/{id}/tramites/{tid}', 'ClienteAPIController@updateTramites');
    Route::post('clientes/{id}/tramites', 'ClienteAPIController@storeTramites');    
    Route::get('clientes/{id}/tramites/{tipo?}', 'ClienteAPIController@getTramites');



    
    
    Route::post('clientes/alta-rapida', 'AltaRapidaClienteAPIController@store');
    // Autocompletado desde el padron de ARCA/AFIP (boton "Traer de ARCA" en la ficha).
    Route::get('clientes/padron/{cuit}', 'PadronArcaAPIController@consultar')->where('cuit', '[0-9]{11}');
    // Autocompletado de direcciones via proxy. El proveedor (mock|georef|photon|google) lo decide
    // la config DIRECCIONES_PROVIDER; el front siempre pega contra estos dos endpoints.
    Route::post('clientes/direcciones/autocomplete', 'DireccionAPIController@autocomplete');
    Route::post('clientes/direcciones/detalle', 'DireccionAPIController@detalle');
    Route::resource('clientes', 'ClienteAPIController');
    Route::resource('tramites', 'TramiteClienteAPIController');

    Route::delete('catalogo-opciones/eliminar-seleccion', 'CatalogoOpcionAPIController@removeSelected');
    Route::resource('catalogo-opciones', 'CatalogoOpcionAPIController');

    Route::delete('provincias/eliminar-seleccion', 'ProvinciaAPIController@removeSelected');
    Route::resource('provincias', 'ProvinciaAPIController');   

    Route::delete('paises/eliminar-seleccion', 'PaisAPIController@removeSelected');
    Route::resource('paises', 'PaisAPIController');

    //Route::resource('acciones-controladas', 'AccionesControladasAPIController');

    Route::delete('tipo-documentos/eliminar-seleccion', 'TipoDocumentoAPIController@removeSelected');
    Route::resource('tipo-documentos', 'TipoDocumentoAPIController');

    Route::delete('tipo-aportes/eliminar-seleccion', 'TipoAporteAPIController@removeSelected');
    Route::resource('tipo-aportes', 'TipoAporteAPIController');    

    Route::delete('tipo-tramites/eliminar-seleccion', 'TipoTramiteAPIController@removeSelected');
    Route::resource('tipo-tramites', 'TipoTramiteAPIController');

    Route::delete('tipo-clientes/eliminar-seleccion', 'TipoClienteAPIController@removeSelected');
    Route::resource('tipo-clientes', 'TipoClienteAPIController');

    Route::delete('estado-requerimientos/eliminar-seleccion', 'EstadoRequerimientoAPIController@removeSelected');
    Route::resource('estado-requerimientos', 'EstadoRequerimientoAPIController');   

    Route::delete('estado-anses/eliminar-seleccion', 'EstadoAnsesAPIController@removeSelected');
    Route::resource('estado-anses', 'EstadoAnsesAPIController');

    Route::delete('estado-tramites/eliminar-seleccion', 'EstadoTramiteAPIController@removeSelected');
    Route::resource('estado-tramites', 'EstadoTramiteAPIController');

    Route::delete('tipo-sociedades/eliminar-seleccion', 'TipoSociedadAPIController@removeSelected');
    Route::resource('tipo-sociedades', 'TipoSociedadAPIController');

    Route::delete('cond-iva/eliminar-seleccion', 'CondIvaAPIController@removeSelected');
    Route::resource('cond-iva', 'CondIvaAPIController');

    Route::delete('colegas/eliminar-seleccion', 'ColegaAPIController@removeSelected');
    Route::resource('colegas', 'ColegaAPIController');

    Route::delete('empresas-referencia/eliminar-seleccion', 'EmpresaReferenciaAPIController@removeSelected');
    Route::resource('empresas-referencia', 'EmpresaReferenciaAPIController');   

    Route::delete('reparticiones-origen/eliminar-seleccion', 'ReparticionOrigenAPIController@removeSelected');
    Route::resource('reparticiones-origen', 'ReparticionOrigenAPIController');

    Route::delete('juzgados/eliminar-seleccion', 'JuzgadoAPIController@removeSelected');
    Route::resource('juzgados', 'JuzgadoAPIController');

    Route::delete('estados-expediente/eliminar-seleccion', 'EstadoExpedienteAPIController@removeSelected');
    Route::resource('estados-expediente', 'EstadoExpedienteAPIController');

    Route::delete('doc-requerida/eliminar-seleccion', 'DocRequeridaAPIController@removeSelected');
    Route::resource('doc-requerida', 'DocRequeridaAPIController');

    Route::delete('usuarios/roles/eliminar-seleccion', 'RolesAPIController@removeSelected');
    Route::resource('usuarios/roles', 'RolesAPIController');

    Route::resource('documento-clientes', 'DocumentoClienteAPIController');

    Route::delete('time-gestion/eliminar-seleccion', 'TimeGestionAPIController@removeSelected');
    Route::resource('time-gestion', 'TimeGestionAPIController');    

    Route::delete('time-referencias/eliminar-seleccion', 'TimeReferenciaAPIController@removeSelected');
    Route::resource('time-referencias', 'TimeReferenciaAPIController');

    Route::get('time-horas/pendientes-resumen', 'TimeHoraAPIController@pendientesResumen');
    Route::get('time-horas/timer', 'TimeHoraAPIController@timerActual');
    Route::post('time-horas/timer/iniciar', 'TimeHoraAPIController@timerIniciar');
    Route::post('time-horas/timer/terminar', 'TimeHoraAPIController@timerTerminar');
    Route::post('time-horas/timer/reanudar', 'TimeHoraAPIController@timerReanudar');
    Route::post('time-horas/timer/descartar', 'TimeHoraAPIController@timerDescartar');
    Route::post('time-horas/{id}/vincular', 'TimeHoraAPIController@vincular');
    Route::delete('time-horas/eliminar-seleccion', 'TimeHoraAPIController@removeSelected');
    Route::post('time-horas/facturar', 'TimeHoraAPIController@facturar');
    Route::post('time-horas/filtrar', 'TimeHoraAPIController@index');
    Route::resource('time-horas', 'TimeHoraAPIController');
    Route::post('time-impresiones/cliente-abogado', 'TimeImpresionesAPIController@clienteAbogado');
    Route::post('time-impresiones/abogado-cliente', 'TimeImpresionesAPIController@abogadoCliente');
    Route::post('time-impresiones/abogado-resumen', 'TimeImpresionesAPIController@abogadoResumen');
    Route::post('time-impresiones/liquidacion', 'TimeImpresionesAPIController@liquidacion');
    Route::post('time-impresiones/analisis', 'TimeImpresionesAPIController@analisis');
    Route::post('time-impresiones/url-firmada', 'TimeImpresionesAPIController@urlFirmada');
    Route::get('time-impresiones/analisis/gestiones', 'TimeImpresionesAPIController@gestiones');

    // Parametros de Time: permiso time-parametros:C/R/U/D segun el verbo (middleware permiso.crud)
    Route::middleware('permiso.crud:time-parametros')->group(function () {
        Route::delete('time-tarifas/eliminar-seleccion', 'TimeTarifaAPIController@removeSelected');
        Route::resource('time-tarifas', 'TimeTarifaAPIController');

        Route::delete('time-tipos-cambio/eliminar-seleccion', 'TimeTipoCambioAPIController@removeSelected');
        Route::resource('time-tipos-cambio', 'TimeTipoCambioAPIController');

        Route::delete('time-participaciones/eliminar-seleccion', 'TimeParticipacionAPIController@removeSelected');
        Route::resource('time-participaciones', 'TimeParticipacionAPIController');

        Route::delete('time-participaciones-externas/eliminar-seleccion', 'TimeParticipacionExternaAPIController@removeSelected');
        Route::resource('time-participaciones-externas', 'TimeParticipacionExternaAPIController');

        Route::delete('time-cliente-parametros/eliminar-seleccion', 'TimeClienteParametroAPIController@removeSelected');
        Route::resource('time-cliente-parametros', 'TimeClienteParametroAPIController');

        Route::resource('time-cliente-aportantes', 'TimeClienteAportanteAPIController')->only(['index', 'store', 'destroy']);

        Route::delete('time-presupuestos/eliminar-seleccion', 'TimePresupuestoAPIController@removeSelected');
        Route::resource('time-presupuestos', 'TimePresupuestoAPIController');

        Route::delete('time-categorias-abogado/eliminar-seleccion', 'TimeCategoriaAbogadoAPIController@removeSelected');
        Route::resource('time-categorias-abogado', 'TimeCategoriaAbogadoAPIController');

        Route::delete('time-retenciones/eliminar-seleccion', 'TimeRetencionAPIController@removeSelected');
        Route::resource('time-retenciones', 'TimeRetencionAPIController');

        // Marcas livianas usadas por el panel de parametrizacion del Time
        Route::put('clientes/{id}/facturacion', 'ClienteAPIController@updateFacturacion');
        Route::put('usuarios/{id}/categoria-abogado', 'UserController@updateCategoriaAbogado');
    });


    Route::delete('usuarios/eliminar-seleccion', 'UserController@removeSelected');
    Route::put('usuarios/password/reset/{id}', 'UserController@resetPassword');
    Route::put('usuarios/{id}/activo', 'UserController@setActivo');
    Route::put('usuarios/update-profile/{id}', 'UserController@updateProfile');

    Route::resource('usuarios', 'UserController');

    Route::get('roles/full','RolesAPIController@full');

    Route::group(['prefix' => 'informes'],function() {
        Route::post('exp-jud','InformesAPIController@expedientesJudiciales');   
        Route::post('beneficios','InformesAPIController@beneficios');    
        Route::post('tramites','InformesAPIController@tramites');    
        Route::post('pensiones','InformesAPIController@pensiones');  
        Route::post('tramites-historicos','InformesAPIController@tramitesHistoricos');
        Route::post('tramites-historicos/{id}/destruir','InformesAPIController@destruirCarpeta');
        Route::get('archivado-config/{areaId}','ArchivadoConfiguracionAPIController@show');
        Route::put('archivado-config/{areaId}','ArchivadoConfiguracionAPIController@update');
        Route::post('requerimientos-empresas','InformesAPIController@requerimientosEmpresas');      
        Route::post('ucadep','InformesAPIController@ucadep');      
    });
});


/*Route::delete('requerimiento_clientes/eliminar-seleccion', 'RequerimientoClienteAPIController@removeSelected');
Route::resource('requerimiento_clientes', 'RequerimientoClienteAPIController');

Route::delete('responsable_requerimientos/eliminar-seleccion', 'ResponsableRequerimientoAPIController@removeSelected');
Route::resource('responsable_requerimientos', 'ResponsableRequerimientoAPIController');*/

/*Route::delete('tramite_beneficios/eliminar-seleccion', 'TramiteBeneficioAPIController@removeSelected');
Route::resource('tramite_beneficios', 'TramiteBeneficioAPIController');*/



Route::delete('tramite_expedientes/eliminar-seleccion', 'TramiteExpedienteAPIController@removeSelected');
Route::resource('tramite_expedientes', 'TramiteExpedienteAPIController');



Route::delete('aviso_clientes/eliminar-seleccion', 'AvisoClienteAPIController@removeSelected');
Route::resource('aviso_clientes', 'AvisoClienteAPIController');

Route::delete('vencimientos/eliminar-seleccion', 'VencimientoAPIController@removeSelected');
Route::resource('vencimientos', 'VencimientoAPIController');

Route::delete('time_gestions/eliminar-seleccion', 'TimeGestionAPIController@removeSelected');
Route::resource('time_gestions', 'TimeGestionAPIController');