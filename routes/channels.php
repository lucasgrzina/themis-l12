<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

/*
 * WhatsApp.
 *  - 'whatsapp'                  : bandeja global (recepcionistas). Requiere whatsapp:R.
 *  - 'whatsapp.cliente.{id}'     : hilo del cliente en su solapa. Lo ve quien pueda ver
 *                                  WhatsApp o clientes.
 * La autorizacion corre bajo jwt.auth, asi que $user es el usuario del Bearer token.
 */
Broadcast::channel('whatsapp', function ($user) {
    return $user && $user->can('whatsapp:R');
});

Broadcast::channel('whatsapp.cliente.{clienteId}', function ($user, $clienteId) {
    return $user && ($user->can('whatsapp:R') || $user->can('clientes:R'));
});
