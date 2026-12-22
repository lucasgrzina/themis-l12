
window._ = require('lodash');


/**
 * We'll load jQuery and the Bootstrap jQuery plugin which provides support
 * for JavaScript based Bootstrap features such as modals and tabs. This
 * code may be modified to fit the specific needs of your application.
 */

try {
    window.$ = window.jQuery = require('jquery');
    require('bootstrap-sass');
    require('./plugins/AdminLTE/app.min.js');
} catch (e) {}

/**
 * Echo + Reverb para eventos en tiempo real (bandeja de WhatsApp y solapa del cliente).
 * La config (key/host/port/scheme) se inyecta en window.Laravel.reverb desde el blade.
 * La autorizacion de canales privados usa window.axios (que ya adjunta el Bearer JWT y el
 * CSRF via interceptor), de modo que el token siempre es el vigente.
 */
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import config from './config';

window.Pusher = Pusher;

const reverb = (window.Laravel && window.Laravel.reverb) || {};
if (reverb.key) {
    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: reverb.key,
        wsHost: reverb.host,
        wsPort: reverb.port,
        wssPort: reverb.port,
        forceTLS: reverb.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        authorizer: (channel) => ({
            authorize: (socketId, callback) => {
                window.axios.post(config.serverURI + 'broadcasting/auth', {
                    socket_id: socketId,
                    channel_name: channel.name,
                })
                .then((response) => callback(null, response.data))
                .catch((error) => callback(true, error));
            },
        }),
    });
}
