<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Throwable;

class Innovacion extends Model
{
    protected $connection = 'supervisor';

    protected $table = 'innovaciones';

    protected $fillable = [
        'producto_norm',
        'titulo',
        'descripcion',
        'mes_campana',
        'fecha_inicio',
        'fecha_fin',
        'destacado',
        'orden',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'destacado' => 'boolean',
            'orden' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function fotos(): HasMany
    {
        return $this->hasMany(InnovacionFoto::class, 'innovacion_id')
            ->orderBy('orden', 'asc')
            ->orderBy('id', 'asc');
    }

    /**
     * Garantiza que existan las tablas innovaciones e innovacion_fotos en la BD supervisor.
     */
    public static function ensureTablesExist(): void
    {
        $conn = DB::connection('supervisor');

        try {
            $conn->selectOne('SELECT 1 FROM `innovaciones` LIMIT 1');
            $conn->selectOne('SELECT 1 FROM `innovacion_fotos` LIMIT 1');
            return;
        } catch (Throwable) {
            // Crear tablas faltantes
        }

        $conn->statement("
            CREATE TABLE IF NOT EXISTS `innovaciones` (
                `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `producto_norm` VARCHAR(255) NULL,
                `titulo` VARCHAR(255) NOT NULL,
                `descripcion` TEXT NULL,
                `mes_campana` VARCHAR(7) NOT NULL,
                `fecha_inicio` DATE NULL,
                `fecha_fin` DATE NULL,
                `destacado` TINYINT(1) NOT NULL DEFAULT 0,
                `orden` INT UNSIGNED NOT NULL DEFAULT 0,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_by` BIGINT UNSIGNED NULL,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_innovaciones_producto_norm` (`producto_norm`(191)),
                KEY `idx_innovaciones_mes_active` (`mes_campana`, `is_active`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->statement("
            CREATE TABLE IF NOT EXISTS `innovacion_fotos` (
                `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `innovacion_id` BIGINT UNSIGNED NOT NULL,
                `photo_path` VARCHAR(255) NOT NULL,
                `caption` VARCHAR(150) NULL,
                `orden` INT UNSIGNED NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_innovacion_fotos_parent` (`innovacion_id`, `orden`),
                CONSTRAINT `fk_innovacion_fotos_innovacion`
                    FOREIGN KEY (`innovacion_id`) REFERENCES `innovaciones` (`id`)
                    ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /**
     * Consulta en lote los metadatos y precios vivos desde dim_productos y dim_productos_precios
     * para una lista de producto_norm (cero duplicación de datos).
     *
     * @param array<int, string> $productoNorms
     * @return array<string, array{producto: string, marca: string|null, categoria: string|null, codigo_barra: string|null, precio_lista: float|null, precio_marcaje: float|null}>
     */
    public static function fetchCatalogoEnriquecido(array $productoNorms): array
    {
        $norms = array_values(array_unique(array_filter(array_map('trim', $productoNorms))));
        if (empty($norms)) {
            return [];
        }

        $mapa = [];
        $conn = DB::connection('supervisor');

        try {
            $rows = $conn->table('dim_productos as dp')
                ->leftJoin('dim_productos_precios as pp', 'dp.producto_norm', '=', 'pp.producto_norm')
                ->whereIn('dp.producto_norm', $norms)
                ->select([
                    'dp.producto_norm',
                    DB::raw('MIN(dp.producto_unificado) as producto'),
                    DB::raw("MAX(NULLIF(TRIM(dp.marca), '')) as marca"),
                    DB::raw("MAX(NULLIF(TRIM(dp.categoria), '')) as categoria"),
                    DB::raw("MAX(NULLIF(TRIM(dp.codigo_barra), '')) as codigo_barra"),
                    DB::raw('MAX(pp.precio_lista) as precio_lista'),
                    DB::raw('MAX(pp.precio_marcaje) as precio_marcaje'),
                ])
                ->groupBy('dp.producto_norm')
                ->get();

            foreach ($rows as $r) {
                $mapa[(string) $r->producto_norm] = [
                    'producto' => (string) $r->producto,
                    'marca' => $r->marca ? (string) $r->marca : null,
                    'categoria' => $r->categoria ? (string) $r->categoria : null,
                    'codigo_barra' => $r->codigo_barra ? (string) $r->codigo_barra : null,
                    'precio_lista' => $r->precio_lista !== null ? round((float) $r->precio_lista, 2) : null,
                    'precio_marcaje' => $r->precio_marcaje !== null ? round((float) $r->precio_marcaje, 2) : null,
                ];
            }
        } catch (Throwable) {
            // Si aún no se cargó dim_productos, continuar sin romper
        }

        return $mapa;
    }

    /**
     * Serializa la innovación combinando sus fotos (1:N) con los datos vivos de dim_productos y dim_productos_precios.
     *
     * @param array<string, mixed>|null $catalogoInfo
     * @return array<string, mixed>
     */
    public function toApiArray(?array $catalogoInfo = null): array
    {
        $fotos = $this->relationLoaded('fotos')
            ? $this->fotos->map(static fn (InnovacionFoto $f): array => $f->toApiArray())->values()->all()
            : [];

        return [
            'id' => (int) $this->id,
            'producto_norm' => $this->producto_norm ?: null,
            'titulo' => (string) ($catalogoInfo['producto'] ?? $this->titulo),
            'marca' => $catalogoInfo['marca'] ?? null,
            'categoria' => $catalogoInfo['categoria'] ?? null,
            'codigo_barra' => $catalogoInfo['codigo_barra'] ?? null,
            'precio_lista' => $catalogoInfo['precio_lista'] ?? null,
            'precio_marcaje' => $catalogoInfo['precio_marcaje'] ?? null,
            'descripcion' => $this->descripcion ?: null,
            'mes_campana' => (string) $this->mes_campana,
            'fecha_inicio' => $this->fecha_inicio ? substr((string) $this->fecha_inicio, 0, 10) : null,
            'fecha_fin' => $this->fecha_fin ? substr((string) $this->fecha_fin, 0, 10) : null,
            'destacado' => (bool) $this->destacado,
            'orden' => (int) $this->orden,
            'is_active' => (bool) $this->is_active,
            'total_fotos' => count($fotos),
            'fotos' => $fotos,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
