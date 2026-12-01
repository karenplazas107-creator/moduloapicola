<?php

namespace Modules\Apicola\Entities;

use Illuminate\Database\Eloquent\Model;

/**
 * Persona a la que se le quitó el acceso al módulo Apícola. Su cuenta de SICA no se toca: aquí solo
 * se recuerda con qué rol estaba, para devolvérselo si se reactiva.
 */
class UsuarioInactivo extends Model
{
    protected $table = 'apicola_usuarios_inactivos';

    protected $fillable = ['user_id', 'role_slug', 'desactivado_por'];
}
