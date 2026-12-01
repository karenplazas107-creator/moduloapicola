<?php

namespace Modules\Apicola\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class MovimientoDetalle extends Model
{
    use HasFactory;

    protected $table = 'apicola_movimiento_detalles';

    protected $fillable = [
        'movimiento_id',
        'inventario_id',
        'producto_nombre',
        'producto_codigo',
        'cantidad',
        'stock_anterior',
        'stock_nuevo',
        'observaciones',
    ];

    protected $casts = [
        'cantidad' => 'float',
        'stock_anterior' => 'float',
        'stock_nuevo' => 'float',
    ];

    protected $appends = ['unidad'];

    protected $hidden = ['inventario'];

    /** Unidad en la que se mide el elemento (para mostrarla junto a la cantidad). */
    public function getUnidadAttribute(): string
    {
        return $this->inventario?->unidad_medida ?: 'unidad';
    }

    /**
     * Comprobante al que pertenece este detalle
     */
    public function movimiento()
    {
        return $this->belongsTo(Movimiento::class, 'movimiento_id');
    }

    /**
     * Elemento del inventario asociado
     */
    public function inventario()
    {
        return $this->belongsTo(Inventario::class, 'inventario_id')->withTrashed();
    }
}

