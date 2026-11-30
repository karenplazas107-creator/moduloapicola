<?php

namespace Modules\Apicola\Entities;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Alimentación de colmenas. Puede ser a una o varias colmenas a la vez; la cantidad total se
 * reparte en partes iguales entre ellas. Si el insumo está en el inventario, descuenta el stock
 * como una salida por "Consumo" y guarda su comprobante.
 */
class Alimentacion extends Model
{
    protected $table = 'apicola_alimentaciones';

    protected $fillable = [
        'numero_registro',
        'fecha',
        'inventario_id',
        'insumo_nombre',
        'unidad',
        'cantidad',
        'descuenta_inventario',
        'movimiento_id',
        'responsable',
        'observaciones',
        'estado',
        'user_id',
    ];

    protected $casts = [
        'fecha' => 'date',
        'cantidad' => 'float',
        'descuenta_inventario' => 'boolean',
    ];

    /** Unidades que se pueden elegir cuando el alimento no está en el inventario. */
    public const UNIDADES = ['kg', 'g', 'litro', 'ml', 'unidad'];

    public function reparto(): HasMany
    {
        return $this->hasMany(AlimentacionColmena::class, 'alimentacion_id');
    }

    public function inventario()
    {
        return $this->belongsTo(Inventario::class, 'inventario_id');
    }

    /**
     * Registra una alimentación completa. Si hay insumo de inventario, lo descuenta en la misma
     * transacción: o se guarda todo o no se guarda nada.
     *
     * @param  array $d  fecha, cantidad, responsable, observaciones, insumo_nombre, unidad
     * @param  \Illuminate\Support\Collection $colmenas  colmenas que se alimentan
     * @throws \RuntimeException si la cantidad no es válida o no alcanza el stock
     */
    public static function registrar(array $d, $colmenas, ?Inventario $item = null): self
    {
        return DB::transaction(function () use ($d, $colmenas, $item) {
            $cantidad = round((float) $d['cantidad'], 3);
            $fecha = Carbon::parse($d['fecha']);

            if ($item) {
                // Se bloquea el insumo mientras se descuenta para que dos registros a la vez no gasten lo mismo
                $item = Inventario::lockForUpdate()->findOrFail($item->id);
                $unidad = $item->unidad_medida;
                $nombre = $item->nombre;
            } else {
                $unidad = $d['unidad'];
                $nombre = $d['insumo_nombre'];
                if (!Inventario::permiteDecimales($unidad) && floor($cantidad) != $cantidad) {
                    throw new \RuntimeException("'{$nombre}' se cuenta en piezas enteras ({$unidad}); no admite decimales.");
                }
            }

            $al = static::create([
                'fecha' => $fecha,
                'inventario_id' => $item?->id,
                'insumo_nombre' => $nombre,
                'unidad' => $unidad,
                'cantidad' => $cantidad,
                'descuenta_inventario' => (bool) $item,
                'responsable' => $d['responsable'],
                'observaciones' => $d['observaciones'] ?? null,
                'estado' => 'Activa',
                'user_id' => auth()->id(),
            ]);
            $al->update(['numero_registro' => sprintf('ALI-%04d', $al->id)]);

            // Reparto en partes iguales; lo que sobra por redondeo se lo lleva la primera colmena
            $n = max(1, $colmenas->count());
            $parte = round($cantidad / $n, 3);
            $resto = round($cantidad - ($parte * $n), 3);
            foreach ($colmenas->values() as $i => $colmena) {
                AlimentacionColmena::create([
                    'alimentacion_id' => $al->id,
                    'colmena_id' => $colmena->id,
                    'cantidad' => $i === 0 ? round($parte + $resto, 3) : $parte,
                ]);
            }

            if ($item) {
                $codigos = $colmenas->pluck('code')->implode(', ');
                $detalle = "Consumo — Alimentación {$al->numero_registro} (colmenas: {$codigos})";

                if ($mensaje = $item->errorDeCantidad($cantidad)) {
                    throw new \RuntimeException($mensaje);
                }
                if ($cantidad > (float) $item->cantidad) {
                    throw new \RuntimeException("No hay suficiente '{$item->nombre}': disponible " . Inventario::formatoCantidad($item->cantidad, $item->unidad_medida) . ', se necesitan ' . Inventario::formatoCantidad($cantidad, $item->unidad_medida) . '.');
                }

                // Comprobante de salida por consumo, igual que los del submódulo Movimientos
                $mov = Movimiento::create([
                    'numero_comprobante' => Movimiento::generarSiguienteNumero($fecha->year),
                    'tipo' => 'Salida',
                    'motivo' => 'Consumo',
                    'bodega' => $item->bodega,
                    'fecha' => $fecha,
                    'total_productos' => 1,
                    'total_unidades' => $cantidad,
                    'responsable' => $d['responsable'],
                    'user_id' => auth()->id(),
                    'observaciones' => "Motivo: {$detalle}",
                ]);

                $hist = $item->aplicarMovimiento('Salida', $cantidad, "Comprobante {$mov->numero_comprobante} - {$detalle}", $d['responsable'], $fecha, $mov->id);

                MovimientoDetalle::create([
                    'movimiento_id' => $mov->id,
                    'inventario_id' => $item->id,
                    'producto_nombre' => $item->nombre,
                    'producto_codigo' => $item->codigo,
                    'cantidad' => $cantidad,
                    'stock_anterior' => $hist->stock_anterior,
                    'stock_nuevo' => $hist->stock_nuevo,
                    'observaciones' => $detalle,
                ]);

                $al->update(['movimiento_id' => $mov->id]);
            }

            return $al->fresh(['reparto.colmena']);
        });
    }

    /**
     * Anula la alimentación: devuelve al inventario lo que había descontado y la marca como Inactiva.
     */
    public function anular(): void
    {
        DB::transaction(function () {
            if ($this->descuenta_inventario && $this->inventario_id && ($item = Inventario::lockForUpdate()->find($this->inventario_id))) {
                $item->aplicarMovimiento('Entrada', (float) $this->cantidad, "Anulación de la alimentación {$this->numero_registro}", $this->responsable, now());
            }
            $this->update(['estado' => 'Inactiva']);
        });
    }

    /**
     * Reactiva una alimentación anulada y vuelve a descontar el insumo (si no hay suficiente, no se reactiva).
     *
     * @throws \RuntimeException si ya no alcanza el stock
     */
    public function reactivar(): void
    {
        DB::transaction(function () {
            if ($this->descuenta_inventario && $this->inventario_id && ($item = Inventario::lockForUpdate()->find($this->inventario_id))) {
                $item->aplicarMovimiento('Salida', (float) $this->cantidad, "Consumo — Reactivación de la alimentación {$this->numero_registro}", $this->responsable, now());
            }
            $this->update(['estado' => 'Activa']);
        });
    }
}
