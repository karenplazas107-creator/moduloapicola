<?php

namespace Modules\Apicola\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Inventario extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'apicola_inventarios';

    protected $fillable = [
        'nombre',
        'codigo',
        'categoria',
        'bodega',
        'unidad_medida',
        'cantidad',
        'stock_minimo',
        'estado',
        'responsable',
        'notas',
    ];

    protected $casts = [
        'cantidad' => 'float',
        'stock_minimo' => 'float',
    ];

    protected $appends = [
        'es_bajo_stock',
    ];

    /**
     * Relación con los movimientos del elemento
     */
    public function movimientos()
    {
        return $this->hasMany(InventarioMovimiento::class, 'inventario_id')->orderBy('fecha', 'desc')->orderBy('id', 'desc');
    }

    /**
     * Atributo para saber si está en o por debajo del stock mínimo
     */
    public function getEsBajoStockAttribute(): bool
    {
        return $this->cantidad <= $this->stock_minimo;
    }

    /**
     * Scopes para filtrado
     */
    public function scopeActivos($query)
    {
        return $query->where('estado', 'Activo');
    }

    public function scopeInactivos($query)
    {
        return $query->where('estado', 'Inactivo');
    }

    public function scopeBajoStock($query)
    {
        return $query->whereColumn('cantidad', '<=', 'stock_minimo');
    }
    /**
     * Unidades en las que se puede gastar una parte (medio kilo, 250 ml...). El resto se cuenta en piezas enteras.
     */
    public const UNIDADES_DECIMALES = ['kg', 'g', 'litro', 'ml'];

    public static function permiteDecimales(?string $unidad): bool
    {
        return in_array(mb_strtolower((string) $unidad), self::UNIDADES_DECIMALES, true);
    }

    /** Tipos de elemento. Solo los de tipo Alimento se pueden dar de comer a las colmenas. */
    public const TIPOS = ['Herramienta', 'Insumo', 'Alimento'];

    public const TIPO_ALIMENTO = 'Alimento';

    /** Unidades de medida que maneja el inventario. */
    public const UNIDADES = ['unidad', 'kg', 'g', 'litro', 'ml', 'par', 'caja', 'frasco', 'rollo'];

    /**
     * Siguiente código libre (INV-001, INV-002...). Cuenta desde el mayor usado, aunque haya huecos.
     */
    public static function siguienteCodigo(): string
    {
        $mayor = 0;
        foreach (static::withTrashed()->where('codigo', 'like', 'INV-%')->pluck('codigo') as $codigo) {
            if (preg_match('/^INV-(\d+)$/', (string) $codigo, $m)) {
                $mayor = max($mayor, (int) $m[1]);
            }
        }

        return sprintf('INV-%03d', $mayor + 1);
    }

    /**
     * Productos activos que llegaron a su stock mínimo (lo que muestra la campana), primero los agotados.
     */
    public static function porAcabarse(): array
    {
        return static::activos()->bajoStock()->orderBy('cantidad')->orderBy('nombre')->get()
            ->map(fn (self $i) => [
                'codigo' => $i->codigo,
                'nombre' => $i->nombre,
                'cantidad' => static::formatoCantidad($i->cantidad, $i->unidad_medida),
                'minimo' => static::formatoCantidad($i->stock_minimo, $i->unidad_medida),
                'agotado' => $i->cantidad <= 0,
            ])->values()->all();
    }

    /**
     * Avisos para mostrar justo después de gastar existencias: uno por cada elemento que quedó en su
     * stock mínimo o por debajo.
     */
    public static function avisosDeStock(array $ids): array
    {
        return static::activos()->bajoStock()->whereIn('id', $ids)->orderBy('nombre')->get()
            ->map(function (self $i) {
                $minimo = static::formatoCantidad($i->stock_minimo, $i->unidad_medida);

                return $i->cantidad <= 0
                    ? "{$i->nombre} se agotó (mínimo {$minimo})."
                    : "Quedan pocas existencias de {$i->nombre}: " . static::formatoCantidad($i->cantidad, $i->unidad_medida) . " (mínimo {$minimo}).";
            })->values()->all();
    }

    /**
     * Texto legible de una cantidad con su unidad: "1,5 kg", "3 unidad".
     */
    public static function formatoCantidad($cantidad, ?string $unidad): string
    {
        $n = rtrim(rtrim(number_format((float) $cantidad, 3, ',', '.'), '0'), ',');
        return $n . ' ' . ($unidad ?: 'unidad');
    }

    /**
     * Valida que una cantidad tenga sentido para la unidad del elemento. Devuelve el mensaje de
     * error o null si está bien.
     */
    public function errorDeCantidad($cantidad): ?string
    {
        if (!is_numeric($cantidad) || (float) $cantidad <= 0) {
            return 'La cantidad debe ser mayor a 0.';
        }
        if (!static::permiteDecimales($this->unidad_medida) && floor((float) $cantidad) != (float) $cantidad) {
            return "'{$this->nombre}' se cuenta en {$this->unidad_medida}s enteras, no admite decimales.";
        }
        return null;
    }

    /**
     * Aplica una entrada o salida al stock y deja el rastro en el historial del elemento. Lo usan el
     * módulo de Inventario, Alimentación y cualquier otro que gaste insumos, para que el descuento
     * siempre siga la misma regla: nunca se puede sacar más de lo que hay.
     *
     * @throws \RuntimeException si la cantidad no es válida o no alcanza el stock.
     */
    public function aplicarMovimiento(string $tipo, float $cantidad, string $motivo, ?string $responsable = null, $fecha = null, ?int $movimientoId = null): InventarioMovimiento
    {
        if ($mensaje = $this->errorDeCantidad($cantidad)) {
            throw new \RuntimeException($mensaje);
        }
        $cantidad = round($cantidad, 3);
        $anterior = (float) $this->cantidad;

        if ($tipo === 'Salida' && $cantidad > $anterior) {
            throw new \RuntimeException("No hay suficiente '{$this->nombre}': disponible " . static::formatoCantidad($anterior, $this->unidad_medida) . ", se necesitan " . static::formatoCantidad($cantidad, $this->unidad_medida) . '.');
        }

        $nuevo = round($tipo === 'Entrada' ? $anterior + $cantidad : $anterior - $cantidad, 3);
        $this->cantidad = $nuevo;
        $this->save();

        return InventarioMovimiento::create([
            'inventario_id' => $this->id,
            'movimiento_id' => $movimientoId,
            'tipo' => $tipo,
            'cantidad' => $cantidad,
            'stock_anterior' => $anterior,
            'stock_nuevo' => $nuevo,
            'motivo' => $motivo,
            'responsable' => $responsable,
            'fecha' => $fecha ?: now(),
        ]);
    }

    /**
     * Catálogo de elementos agrupado por tipo (Herramienta / Insumo / Alimento): los elementos base del
     * apiario más los ya registrados en el inventario según su propio tipo.
     */
    public static function catalogoPorTipo(): array
    {
        $base = [
            'Herramienta' => ['Traje apícola', 'Ahumador', 'Palanca apícola', 'Cepillo apícola', 'Guantes de cuero', 'Pala', 'Alza'],
            'Insumo' => ['Cera estampada', 'Cuadros', 'Frascos para miel', 'Ácido oxálico'],
            'Alimento' => ['Azúcar', 'Jarabe de alimentación', 'Torta proteica'],
        ];

        $catalogo = [];
        foreach ($base as $tipo => $nombres) {
            $registrados = static::where('categoria', $tipo)->orderBy('nombre')->pluck('nombre')->all();
            $unicos = [];
            foreach (array_merge($nombres, $registrados) as $n) {
                $n = trim((string) $n);
                if ($n !== '' && !isset($unicos[mb_strtolower($n)])) {
                    $unicos[mb_strtolower($n)] = $n;
                }
            }
            $catalogo[$tipo] = array_values($unicos);
        }

        return $catalogo;
    }
}
