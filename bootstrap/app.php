<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        using: function () {
            // Réplica exacta de la vieja App\Providers\RouteServiceProvider::map():
            // mismo namespace por grupo, mismo prefijo/nombre de rutas de API,
            // Y el mismo ORDEN (api antes que web). web.php termina en un
            // catch-all Route::any('{all}')->where(['all' => '.*']) que
            // matchea cualquier path -- si se registra primero, se come las
            // rutas de la API antes de que el router llegue a mirarlas.
            // Route::namespace() sigue funcionando en L12 vía el passthru de
            // RouteRegistrar, aunque ya no aparece como método propio del Router.
            Route::prefix('api')
                ->middleware(['api', 'throttle:60,1'])
                ->as('api.')
                ->namespace('App\Http\Controllers\API')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->namespace('App\Http\Controllers')
                ->group(base_path('routes/web.php'));
        },
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        // El SPA es stateless (JWT): la autorizacion de canales privados se hace con el
        // Bearer token. El endpoint queda en /api/broadcasting/auth.
        ['prefix' => 'api', 'middleware' => ['api', 'jwt.auth']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // El endpoint de autorizacion de canales privados (api/broadcasting/auth) es stateless:
        // se autentica con el Bearer JWT, no con sesion/cookies, por eso NO debe pasar por CSRF
        // (si no, devuelve 419 y Echo no obtiene el token 'auth' -> el canal queda sin suscribir).
        $middleware->validateCsrfTokens(except: [
            'broadcasting/auth',
            'api/broadcasting/auth',
        ]);

        $middleware->alias([
            'jwt.auth' => \Tymon\JWTAuth\Http\Middleware\Authenticate::class,
            'usuario.firmado' => \App\Http\Middleware\UsuarioFirmado::class,
            'permiso.crud' => \App\Http\Middleware\PermisoCrud::class,
            'jwt.refresh' => \Tymon\JWTAuth\Http\Middleware\RefreshToken::class,
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
