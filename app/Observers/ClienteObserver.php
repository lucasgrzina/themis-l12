<?php

namespace App\Observers;

use App\Models\Cliente;
use App\Models\ClienteTelefono;

class ClienteObserver
{

    public function deleted(Cliente $model)
    {
        $model->cuit = $model->id . '_' . $model->cuit;
        $model->nro_doc = $model->id . '_' . $model->nro_doc;
        $model->save();
    }

    /**
     * Mantiene el indice normalizado cliente_telefonos en sincronia con el JSON telefonos.
     * Corre en alta y en edicion; solo reconstruye si el cliente es nuevo o cambiaron los
     * telefonos. Si el cliente quedo borrado (baja logica), limpia sus filas.
     */
    public function saved(Cliente $model)
    {
        if ($model->trashed()) {
            ClienteTelefono::where('cliente_id', $model->id)->delete();
            return;
        }

        if ($model->wasRecentlyCreated || $model->wasChanged('telefonos')) {
            $model->sincronizarTelefonosNormalizados();
        }
    }

    public function restored(Cliente $model)
    {
        $model->sincronizarTelefonosNormalizados();
    }

    public function forceDeleted(Cliente $model)
    {
        ClienteTelefono::where('cliente_id', $model->id)->delete();
    }
}
