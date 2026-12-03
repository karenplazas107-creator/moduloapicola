<?php

namespace Modules\Apicola\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Inspeccion extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'registro_inspeccion';
    protected $primaryKey = 'id_registro';

    protected $fillable = [
        'id_aprendiz',
        'user_id',
        'id_colmena',
        'numero_registro',
        'fecha',
        'estado_colmena',
        'presencia_miel',
        'reina_vista',
        'reina_marcada',
        'color_reina',
        'responsable',
        'apiario_id',
        'alimentacion_suministrada',
        'observaciones',
        'estado',
    ];

    protected $casts = [
        'fecha' => 'date',
        'reina_vista' => 'boolean',
        'reina_marcada' => 'boolean',
    ];

    /**
     * Alertas sanitarias: colmenas en uso cuya última inspección vigente registró alguna enfermedad.
     * La alerta se quita sola cuando una inspección posterior ya no registra enfermedades.
     */
    public static function alertasSanitarias(): array
    {
        $colmenas = Colmena::enUso()->with('apiario')->get()->keyBy('code');

        $ultimas = DB::table('registro_inspeccion as r')
            ->join('colmenas as c', 'c.id_colmenas', '=', 'r.id_colmena')
            ->whereIn('c.codigo', $colmenas->keys()->all())
            ->whereNull('r.deleted_at')
            ->where(fn ($q) => $q->whereNull('r.estado')->orWhere('r.estado', '!=', 'Inactiva'))
            ->orderByDesc('r.fecha')->orderByDesc('r.id_registro')
            ->get(['c.codigo', 'r.id_registro', 'r.fecha'])
            ->unique('codigo');

        $enfermedades = DB::table('enfermedades_registro')
            ->whereIn('id_registro', $ultimas->pluck('id_registro')->all())
            ->orderBy('id_enfermedades')->get()->groupBy('id_registro');

        return $ultimas->filter(fn ($u) => $enfermedades->has($u->id_registro))
            ->map(function ($u) use ($colmenas, $enfermedades) {
                $colmena = $colmenas[$u->codigo];

                return [
                    'registro' => (int) $u->id_registro,
                    'colmena' => $u->codigo,
                    'apiario' => $colmena->apiario?->nombre_apiario ?: $colmena->apiario_name,
                    'enfermedades' => $enfermedades[$u->id_registro]->pluck('nombre_enfermedad')->unique()->implode(', '),
                    'fecha' => \Carbon\Carbon::parse($u->fecha)->format('d/m/Y'),
                    'url' => route('apicola.admin.colmenas.inspecciones', $u->codigo),
                ];
            })->values()->all();
    }

    /**
     * Aviso para mostrar al guardar, solo si esa inspección es la que deja la colmena en alerta.
     */
    public static function avisosSanitarios(array $alertas, ?int $idRegistro): array
    {
        return collect($alertas)->where('registro', $idRegistro)
            ->map(fn ($a) => "La colmena {$a['colmena']} queda en alerta sanitaria: {$a['enfermedades']}.")
            ->values()->all();
    }

    /**
     * Relación con Colmena
     */
    public function colmena()
    {
        return $this->belongsTo(Colmena::class, 'id_colmena', 'id_colmenas');
    }

    /**
     * Relación con el Usuario creador
     */
    public function user()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
