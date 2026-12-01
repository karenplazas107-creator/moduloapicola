<?php

namespace Modules\Apicola\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Colmena extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'apicola_colmenas';

    protected $fillable = [
        'code',
        'apiario_name',
        'apiario_id',
        'responsable',
        'tipo_abeja',
        'installation_date',
        'last_visit_date',
        'status',
        'notes',
    ];

    protected $casts = [
        'installation_date' => 'date',
        'last_visit_date' => 'date',
    ];

    /**
     * Scopes para filtrado rápido de estados
     */
    public function scopeActivas($query)
    {
        return $query->where('status', 'Activa');
    }

    public function scopeEnRevision($query)
    {
        return $query->where('status', 'En revisión');
    }

    public function scopeInactivas($query)
    {
        return $query->where('status', 'Inactiva');
    }

    /** Colmenas en uso: no están inactivas y su apiario sigue activo. */
    public function scopeEnUso($query)
    {
        return $query->where('status', '!=', 'Inactiva')
            ->where(function ($q) {
                $q->whereNull('apiario_id')->orWhereHas('apiario', fn ($a) => $a->where('estado', '!=', 'Inactivo'));
            });
    }

    public function apiario()
    {
        return $this->belongsTo(Apiario::class, 'apiario_id', 'id_apiarios');
    }

    /**
     * Devuelve el motivo por el que NO se pueden registrar inspecciones ni producciones en esta colmena,
     * o null si se puede (colmena activa y en un apiario activo).
     */
    public function motivoNoRegistrable(): ?string
    {
        if ($this->status === 'Inactiva') {
            return "La colmena {$this->code} está inactiva: no se pueden registrar inspecciones, producciones ni alimentaciones.";
        }

        $apiario = $this->apiario;
        if ($apiario && $apiario->estado === 'Inactivo') {
            return "El apiario \"{$apiario->nombre_apiario}\" está desactivado: no se pueden registrar inspecciones ni producciones en sus colmenas.";
        }

        return null;
    }

    /**
     * Mensaje de error si la fecha es anterior a la instalación de la colmena, o null si es válida.
     */
    public function motivoFechaAnterior($fecha): ?string
    {
        if (!$this->installation_date || !$fecha) {
            return null;
        }
        if (\Carbon\Carbon::parse($fecha)->startOfDay()->lt($this->installation_date->copy()->startOfDay())) {
            return "La colmena {$this->code} se instaló el {$this->installation_date->format('d/m/Y')}: no se puede registrar con una fecha anterior.";
        }

        return null;
    }

    /**
     * Fecha del registro vigente más antiguo de la colmena (inspección, producción, alimentación o
     * traslado), o null si no tiene ninguno.
     */
    public function primeraFechaRegistrada(): ?\Carbon\Carbon
    {
        return $this->fechaExtrema('min');
    }

    /**
     * Fecha del registro vigente más reciente de la colmena, o null si no tiene ninguno.
     */
    public function ultimaFechaRegistrada(): ?\Carbon\Carbon
    {
        return $this->fechaExtrema('max');
    }

    private function fechaExtrema(string $funcion): ?\Carbon\Carbon
    {
        $db = \Illuminate\Support\Facades\DB::class;
        $idLegacy = $db::table('colmenas')->where('codigo', $this->code)->value('id_colmenas');

        $fechas = array_filter([
            $idLegacy ? $db::table('registro_inspeccion')->where('id_colmena', $idLegacy)->whereNull('deleted_at')->{$funcion}('fecha') : null,
            $db::table('apicola_producciones')->where('colmena_id', $this->id)->where('estado', 'Activa')->{$funcion}('fecha'),
            $db::table('apicola_alimentacion_colmenas as ac')->join('apicola_alimentaciones as a', 'a.id', '=', 'ac.alimentacion_id')
                ->where('ac.colmena_id', $this->id)->where('a.estado', 'Activa')->{$funcion}('a.fecha'),
            $db::table('apicola_colmena_traslados')->where('colmena_id', $this->id)->{$funcion}('fecha'),
        ]);

        return $fechas ? \Carbon\Carbon::parse($funcion(array_map(fn ($f) => substr((string) $f, 0, 10), $fechas))) : null;
    }

    /**
     * Apiario en el que estaba la colmena en una fecha, según su historial de traslados.
     */
    public function apiarioIdEnFecha($fecha): ?int
    {
        $traslados = \Illuminate\Support\Facades\DB::table('apicola_colmena_traslados')->where('colmena_id', $this->id);
        $dia = \Carbon\Carbon::parse($fecha)->toDateString();

        $ultimo = (clone $traslados)->whereDate('fecha', '<=', $dia)->orderByDesc('fecha')->orderByDesc('id')->first();
        if ($ultimo) {
            return (int) $ultimo->apiario_destino_id;
        }

        $primero = (clone $traslados)->orderBy('fecha')->orderBy('id')->first();
        $id = $primero?->apiario_origen_id ?: $this->apiario_id;

        return $id ? (int) $id : null;
    }

    /**
     * Actualiza "última visita" con la fecha de la inspección vigente más reciente de la colmena.
     */
    public static function recalcularUltimaVisita(?string $code): void
    {
        if (!$code) {
            return;
        }

        try {
            $colmena = static::where('code', $code)->first();
            $idLegacy = \Illuminate\Support\Facades\DB::table('colmenas')->where('codigo', $code)->value('id_colmenas');
            if (!$colmena || !$idLegacy) {
                return;
            }

            $ultima = \Illuminate\Support\Facades\DB::table('registro_inspeccion')
                ->where('id_colmena', $idLegacy)
                ->whereNull('deleted_at')
                ->max('fecha');

            $colmena->last_visit_date = $ultima ?: $colmena->installation_date;
            $colmena->save();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("No se pudo actualizar la última visita de {$code}: " . $e->getMessage());
        }
    }
}
