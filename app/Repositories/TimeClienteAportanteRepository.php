<?php

namespace App\Repositories;

use App\Models\TimeClienteAportante;

class TimeClienteAportanteRepository extends BaseRepository
{
    protected $fieldSearchable = [
        'cliente_destino_id',
        'cliente_aportante_id',
    ];

    public function model()
    {
        return TimeClienteAportante::class;
    }
}
