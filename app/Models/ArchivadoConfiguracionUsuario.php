<?php

namespace App\Models;

use App\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Usuario a avisar cuando el archivado automatico de un area genera informe.
 *
 * @property int  $configuracion_id
 * @property int  $user_id
 * @property bool $notificar_email
 * @property bool $notificar_teams
 */
class ArchivadoConfiguracionUsuario extends Model
{
    public $table = 'archivado_configuracion_usuarios';

    protected $fillable = [
        'configuracion_id',
        'user_id',
        'notificar_email',
        'notificar_teams',
    ];

    protected $casts = [
        'configuracion_id' => 'integer',
        'user_id'          => 'integer',
        'notificar_email'  => 'boolean',
        'notificar_teams'  => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
