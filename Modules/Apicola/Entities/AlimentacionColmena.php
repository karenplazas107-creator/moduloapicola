<?php

namespace Modules\Apicola\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Parte de una alimentación que recibió cada colmena.
 */
class AlimentacionColmena extends Model
{
    protected $table = 'apicola_alimentacion_colmenas';

    protected $fillable = ['alimentacion_id', 'colmena_id', 'apiario_id', 'cantidad'];

    protected $casts = ['cantidad' => 'float'];

    public function colmena(): BelongsTo
    {
        return $this->belongsTo(Colmena::class, 'colmena_id');
    }
}
