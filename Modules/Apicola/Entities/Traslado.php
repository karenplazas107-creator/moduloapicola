<?php

namespace Modules\Apicola\Entities;

use Illuminate\Database\Eloquent\Model;

/**
 * Traslado de una colmena de un apiario a otro (historial).
 */
class Traslado extends Model
{
    protected $table = 'apicola_colmena_traslados';

    protected $fillable = [
        'numero_registro',
        'colmena_id',
        'colmena_code',
        'apiario_origen_id',
        'apiario_origen',
        'apiario_destino_id',
        'apiario_destino',
        'fecha',
        'motivo',
        'responsable',
        'user_id',
    ];

    protected $casts = [
        'fecha' => 'date',
    ];

    /** Motivos que siempre se ofrecen; los que se escriban nuevos se suman a la lista. */
    public const MOTIVOS_BASE = [
        'Cambio de floración',
        'Reubicación por clima',
        'División de colonias',
        'Mejor acceso a agua',
        'Reorganización del apiario',
    ];

    public static function motivos(): array
    {
        $usados = static::query()->distinct()->orderBy('motivo')->pluck('motivo')->all();
        $lista = [];
        foreach (array_merge(self::MOTIVOS_BASE, $usados) as $m) {
            $m = trim((string) $m);
            if ($m !== '' && !isset($lista[mb_strtolower($m)])) {
                $lista[mb_strtolower($m)] = $m;
            }
        }

        return array_values($lista);
    }

    /** Siguiente número de operación: TRA-0001, TRA-0002... */
    public static function siguienteNumero(): string
    {
        $ultimo = static::query()->where('numero_registro', 'like', 'TRA-%')->orderByDesc('id')->value('numero_registro');
        $n = $ultimo && preg_match('/TRA-(\d+)/', $ultimo, $m) ? (int) $m[1] + 1 : 1;

        return sprintf('TRA-%04d', $n);
    }

    /** Formato que usa la interfaz. */
    public function paraVista(): array
    {
        return [
            'id' => $this->id,
            'regNumber' => $this->numero_registro,
            'colmena' => $this->colmena_code,
            'origen' => $this->apiario_origen ?: '—',
            'destino' => $this->apiario_destino,
            'fecha' => $this->fecha->format('d/m/Y'),
            'fechaRaw' => $this->fecha->format('Y-m-d'),
            'motivo' => $this->motivo,
            'responsable' => $this->responsable,
        ];
    }
}
