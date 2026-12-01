<?php

namespace Modules\Apicola\Entities;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Alimentación de colmenas. Puede ser a una o varias colmenas a la vez; la cantidad total se
 * reparte en partes iguales entre ellas. El alimento siempre sale del inventario: se descuenta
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

    /** Unidades que se pueden elegir al registrar un alimento nuevo. */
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
     * Registra una alimentación completa y descuenta el insumo en la misma transacción: o se guarda
     * todo o no se guarda nada.
     *
     * @param  array $d  fecha, cantidad, responsable, observaciones
     * @param  \Illuminate\Support\Collection $colmenas  colmenas que se alimentan
     */
    public static function registrar(array $d, $colmenas, Inventario $item): self
    {
        return DB::transaction(function () use ($d, $colmenas, $item) {
            $cantidad = round((float) $d['cantidad'], 3);
            $fecha = Carbon::parse($d['fecha']);

            // Se bloquea el insumo mientras se descuenta para que dos registros a la vez no gasten lo mismo
            $item = Inventario::lockForUpdate()->findOrFail($item->id);

            $al = static::create([
                'fecha' => $fecha,
                'inventario_id' => $item->id,
                'insumo_nombre' => $item->nombre,
                'unidad' => $item->unidad_medida,
                'cantidad' => $cantidad,
                'descuenta_inventario' => true,
                'responsable' => $d['responsable'],
                'observaciones' => $d['observaciones'] ?? null,
                'estado' => 'Activa',
                'user_id' => auth()->id(),
            ]);
            $al->update(['numero_registro' => sprintf('ALI-%04d', $al->id)]);

            $partes = static::repartir($cantidad, max(1, $colmenas->count()), $item);
            foreach ($colmenas->values() as $i => $colmena) {
                AlimentacionColmena::create([
                    'alimentacion_id' => $al->id,
                    'colmena_id' => $colmena->id,
                    'apiario_id' => $colmena->apiarioIdEnFecha($fecha),
                    'cantidad' => $partes[$i],
                ]);
            }

            $codigos = $colmenas->pluck('code')->implode(', ');
            $movimiento = Movimiento::deUnElemento($item, 'Salida', $cantidad, 'Consumo',
                "Consumo — Alimentación {$al->numero_registro} (colmenas: {$codigos})", $fecha, $d['responsable']);

            $al->update(['movimiento_id' => $movimiento->id]);

            return $al->fresh(['reparto.colmena']);
        });
    }

    /**
     * Parte que recibe cada colmena. Lo que se mide por peso o volumen se divide en partes iguales (lo
     * que sobra por redondeo es de la primera); lo que se cuenta en piezas se reparte en piezas enteras.
     *
     * @throws \RuntimeException si las piezas no alcanzan al menos una por colmena.
     */
    private static function repartir(float $cantidad, int $colmenas, Inventario $item): array
    {
        if (Inventario::permiteDecimales($item->unidad_medida)) {
            $parte = round($cantidad / $colmenas, 3);
            $partes = array_fill(0, $colmenas, $parte);
            $partes[0] = round($parte + ($cantidad - $parte * $colmenas), 3);

            return $partes;
        }

        if ($error = $item->errorDeCantidad($cantidad)) {
            throw new \RuntimeException($error);
        }
        if ($cantidad < $colmenas) {
            throw new \RuntimeException("'{$item->nombre}' se cuenta en piezas enteras: la cantidad debe alcanzar al menos una por colmena ({$colmenas}).");
        }
        $base = intdiv((int) $cantidad, $colmenas);
        $sobran = (int) $cantidad % $colmenas;

        return array_map(fn ($i) => (float) ($base + ($i < $sobran ? 1 : 0)), range(0, $colmenas - 1));
    }

    /**
     * Anula la alimentación: devuelve al inventario lo que había descontado (con su comprobante de
     * entrada) y la marca como Inactiva.
     */
    public function anular(): void
    {
        DB::transaction(function () {
            if ($this->descuenta_inventario && $this->inventario_id && ($item = Inventario::lockForUpdate()->find($this->inventario_id))) {
                Movimiento::deUnElemento($item, 'Entrada', (float) $this->cantidad, 'Corrección',
                    "Corrección — Anulación de la alimentación {$this->numero_registro}", now(), Responsable::delUsuario());
            }
            $this->update(['estado' => 'Inactiva']);
        });
    }

    /**
     * Reactiva una alimentación anulada y vuelve a descontar el insumo con su comprobante de salida
     * (si no hay suficiente, no se reactiva).
     *
     * @throws \RuntimeException si ya no alcanza el stock
     */
    public function reactivar(): void
    {
        DB::transaction(function () {
            if ($this->descuenta_inventario && $this->inventario_id && ($item = Inventario::lockForUpdate()->find($this->inventario_id))) {
                Movimiento::deUnElemento($item, 'Salida', (float) $this->cantidad, 'Consumo',
                    "Consumo — Reactivación de la alimentación {$this->numero_registro}", now(), Responsable::delUsuario());
            }
            $this->update(['estado' => 'Activa']);
        });
    }
}
