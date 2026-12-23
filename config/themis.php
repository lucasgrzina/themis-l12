<?php
return [

    'avisos' => [
        'dias_previos'  => 30,
        'dias_vencidos' => 365,
    ],

    'vencimientos' => [
    ],

    // Archivado automatico de tramites con beneficio acordado (job diario 00:00).
    'archivado' => [
        // Estados considerados "Beneficio Acordado": 515 = AFJP, 516 = ANSES.
        'estados_beneficio_acordado' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('ARCHIVADO_ESTADOS', '515,516'))
        ))),

        // [SEMILLA] Antiguedad minima (en anios) de fecha_inicio para archivar automaticamente.
        // 2 anios reproduce aprox. el corte "inicio hasta 31/12/2024".
        'antiguedad_anios' => (int) env('ARCHIVADO_ANTIGUEDAD_ANIOS', 2),

        // [SEMILLA] Usuario del sistema que queda registrado como quien archivo (null = sin usuario).
        'usuario_sistema_id' => env('ARCHIVADO_USUARIO_SISTEMA_ID') !== null
            ? (int) env('ARCHIVADO_USUARIO_SISTEMA_ID')
            : null,

        // Tamanio de lote para procesar en chunks.
        'chunk' => (int) env('ARCHIVADO_CHUNK', 500),

        // Carpeta (relativa a storage/app) donde se guarda el informe.
        'informe_dir' => env('ARCHIVADO_INFORME_DIR', 'informes/archivado'),

        // [SEMILLA] Emails (coma-separados): se convierten en usuarios a avisar si coinciden con un usuario.
        'informe_emails' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('ARCHIVADO_INFORME_EMAILS', ''))
        ))),
    ],

    // En APP_ENV=local TODOS los mails de la aplicacion se redirigen a esta direccion
    // (Mail::alwaysTo en AppServiceProvider); en otros entornos no se toca nada.
    'mail_local_redirect' => env('MAIL_LOCAL_REDIRECT', 'lucasgrzina@gmail.com'),

    // Wizard de alta rapida de clientes.
    'alta_rapida' => [
        // Muestra/oculta el boton "Alta rapida" en el listado de clientes.
        'habilitada'        => (bool) env('ALTA_RAPIDA_HABILITADA', true),
        // Limites de los adjuntos (se envian por mail y quedan en la solapa Docs).
        'max_adjuntos'      => (int) env('ALTA_RAPIDA_MAX_ADJUNTOS', 10),
        'max_adjuntos_mb'   => (int) env('ALTA_RAPIDA_MAX_ADJUNTOS_MB', 20),
        // Id del pais Argentina (default del domicilio).
        'pais_default_id'   => 6,
    ],

    'time' => [
        'gestion_default' => env('TIME_GESTION_DEFAULT', 'Actividades a clientes'),
        // Horas de timer corriendo a partir de las cuales se avisa / se cierra solo
        'timer_aviso_horas' => (float) env('TIME_TIMER_AVISO_HORAS', 4),
        'timer_max_horas' => (float) env('TIME_TIMER_MAX_HORAS', 10),
        // Zona horaria local en la que el usuario ingresa las horas desde/hasta.
        // Se usa para convertir la hora tipeada (local) al instante UTC que se guarda,
        // de modo que al mostrarla vuelva a verse igual. app.timezone sigue en UTC.
        'tz' => env('TIME_TZ', 'America/Argentina/Buenos_Aires'),
    ],

    // Notificaciones por Teams (flujo de Power Automate con trigger HTTP; la URL lleva la firma sig=).
    'teams' => [
        'enabled'     => (bool) env('TEAMS_ENABLED', false),
        'webhook_url' => env('TEAMS_WEBHOOK_URL'),
    ],

    // ARCA / AFIP - padron (constancia de inscripcion) para autocompletar la ficha del cliente.
    // Sin credenciales arranca en modo 'mock' (datos de ejemplo, sin red): permite usar el boton
    // "Traer de ARCA" y correr los tests. Al cargar el certificado y el CUIT del estudio habilitado
    // en .env se pasa a 'homo' o 'prod'. El cert X.509 y la clave privada son secretos: no van al repo.
    'arca' => [
        'enabled'      => (bool) env('ARCA_ENABLED', true),
        // mock | homo | prod. mock no toca la red; homo/prod usan WSAA + padron reales.
        'mode'         => env('ARCA_MODE', 'mock'),
        // CUIT del estudio habilitado ante AFIP para consumir el web service (solo digitos).
        'cuit'         => preg_replace('/\D+/', '', (string) env('ARCA_CUIT', '')),
        // Rutas (absolutas o relativas a storage/app) del certificado y la clave privada en PEM.
        'cert'         => env('ARCA_CERT_PATH'),
        'key'          => env('ARCA_KEY_PATH'),
        'passphrase'   => env('ARCA_KEY_PASSPHRASE'),
        // El Ticket de Acceso (TA) de WSAA dura 12h; se cachea algo menos para renovarlo a tiempo.
        'ta_ttl'       => (int) env('ARCA_TA_TTL', 36000), // 10h
        // Endpoints SOAP. homologacion por defecto; en prod se cargan los productivos por .env.
        'wsaa_wsdl'    => env('ARCA_WSAA_WSDL', 'https://wsaahomo.afip.gov.ar/ws/services/LoginCms?wsdl'),
        'padron_wsdl'  => env('ARCA_PADRON_WSDL', 'https://awshomo.afip.gov.ar/sr-padron/webservices/personaServiceA5?wsdl'),
        'timeout'      => (int) env('ARCA_TIMEOUT', 20),
    ],

    // Autocompletado de direcciones. Un solo switch (DIRECCIONES_PROVIDER) elige el proveedor:
    //  - mock:   datos de prueba, sin red (desarrollo/tests).
    //  - georef: API oficial del Estado argentino. Gratis, sin key. No trae codigo postal.
    //  - photon: OpenStreetMap/Komoot. Gratis, sin key. Suele traer codigo postal.
    //  - google: Google Places (New). Requiere API key + billing.
    'direcciones' => [
        'enabled'  => (bool) env('DIRECCIONES_ENABLED', true),
        'provider' => env('DIRECCIONES_PROVIDER', 'mock'), // mock | georef | photon | google
        'timeout'  => (int) env('DIRECCIONES_TIMEOUT', 15),
        'language' => env('DIRECCIONES_LANGUAGE', 'es-AR'), // usado por google
        'region'   => env('DIRECCIONES_REGION', 'ar'),      // usado por google
        'georef'   => [
            'base_url' => env('GEOREF_BASE_URL', 'https://apis.datos.gob.ar/georef/api'),
        ],
        'photon'   => [
            'base_url' => env('PHOTON_BASE_URL', 'https://photon.komoot.io'),
        ],
        'google'   => [
            'api_key' => env('GOOGLE_PLACES_API_KEY'),
        ],
    ],

    // WhatsApp Cloud API (Coexistence). Las credenciales son secretos: viven en .env, no en el repo.
    'whatsapp' => [
        'enabled'         => (bool) env('WHATSAPP_ENABLED', false),
        // Datos de la WABA / numero (un unico numero para todo el estudio).
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'waba_id'         => env('WHATSAPP_WABA_ID'),
        'app_id'          => env('WHATSAPP_APP_ID'),        // id de la app de Meta (para registrar el webhook)
        'token'           => env('WHATSAPP_TOKEN'),       // token de system user (permanente) o temporal
        'api_version'     => env('WHATSAPP_API_VERSION', 'v21.0'),
        // Verificacion del webhook (lo elige uno; debe coincidir con lo cargado en Meta).
        'verify_token'    => env('WHATSAPP_VERIFY_TOKEN'),
        'app_secret'      => env('WHATSAPP_APP_SECRET'),  // para validar la firma X-Hub-Signature-256
        // Modo sandbox: numero de prueba de Meta (solo templates a destinatarios verificados).
        'sandbox'         => (bool) env('WHATSAPP_SANDBOX', true),
    ],

];
