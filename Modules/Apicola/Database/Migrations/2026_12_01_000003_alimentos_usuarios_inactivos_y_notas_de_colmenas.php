<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Usuarios desactivados en Apícola: solo pierden el acceso a este módulo (su cuenta de SICA sigue
 *   igual) y aquí se recuerda su rol para poder reactivarlos.
 * - Inventario: la comida de las colmenas pasa al tipo "Alimento".
 * - Colmenas: se quitan las observaciones que el sistema escribía solo y se recalcula la última visita.
 */
return new class extends Migration
{
    private const NOTAS_AUTOMATICAS = [
        'Colmena registrada desde el panel del apicultor.',
        'Colmena registrada a través del panel administrativo.',
        'Colmena registrada por el aprendiz apícola.',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('apicola_usuarios_inactivos')) {
            Schema::create('apicola_usuarios_inactivos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->string('role_slug', 50);
                $table->unsignedBigInteger('desactivado_por')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('apicola_inventarios')) {
            $usadosComoAlimento = Schema::hasTable('apicola_alimentaciones')
                ? DB::table('apicola_alimentaciones')->whereNotNull('inventario_id')->distinct()->pluck('inventario_id')->all()
                : [];

            DB::table('apicola_inventarios')->where('categoria', 'Insumo')
                ->where(function ($q) use ($usadosComoAlimento) {
                    foreach (['azúcar', 'azucar', 'jarabe', 'torta', 'alimento', 'fondant', 'candi', 'sustituto', 'polen'] as $palabra) {
                        $q->orWhere('nombre', 'like', "%{$palabra}%");
                    }
                    // Lo que ya se dio como comida y se mide por peso o volumen también es alimento
                    $q->orWhere(fn ($w) => $w->whereIn('id', $usadosComoAlimento)->whereIn('unidad_medida', ['kg', 'g', 'litro', 'ml']));
                })
                ->update(['categoria' => 'Alimento']);
        }

        if (Schema::hasTable('apicola_colmenas')) {
            DB::table('apicola_colmenas')->whereIn('notes', self::NOTAS_AUTOMATICAS)->update(['notes' => null]);

            if (Schema::hasTable('registro_inspeccion')) {
                $ids = DB::table('colmenas')->pluck('id_colmenas', 'codigo');
                foreach (DB::table('apicola_colmenas')->get(['id', 'code', 'installation_date']) as $colmena) {
                    $ultima = isset($ids[$colmena->code])
                        ? DB::table('registro_inspeccion')->where('id_colmena', $ids[$colmena->code])->whereNull('deleted_at')->max('fecha')
                        : null;
                    DB::table('apicola_colmenas')->where('id', $colmena->id)->update(['last_visit_date' => $ultima ?: $colmena->installation_date]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('apicola_usuarios_inactivos');
        if (Schema::hasTable('apicola_inventarios')) {
            DB::table('apicola_inventarios')->where('categoria', 'Alimento')->update(['categoria' => 'Insumo']);
        }
    }
};
