<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class Innovacion extends Model
{
    protected $connection = 'mysql';

    protected $table = 'innovaciones';

    protected $fillable = [
        'titulo',
        'marca',
        'categoria',
        'descripcion',
        'precio_lista',
        'precio_marcaje',
        'mes_campana',
        'fecha_inicio',
        'fecha_fin',
        'imagen_path',
        'modelo_3d_path',
        'modelo_3d_size_bytes',
        'destacado',
        'orden',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'precio_lista' => 'float',
            'precio_marcaje' => 'float',
            'modelo_3d_size_bytes' => 'integer',
            'destacado' => 'boolean',
            'orden' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Garantiza que la tabla innovaciones exista en producción aunque no se haya ejecutado artisan migrate.
     */
    public static function ensureTableExists(): void
    {
        try {
            DB::connection('mysql')->selectOne('SELECT 1 FROM `innovaciones` LIMIT 1');
            return;
        } catch (Throwable) {
            // Crear tabla abajo
        }

        DB::connection('mysql')->statement("
            CREATE TABLE IF NOT EXISTS `innovaciones` (
                `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `titulo` VARCHAR(180) NOT NULL,
                `marca` VARCHAR(100) NULL,
                `categoria` VARCHAR(120) NULL,
                `descripcion` TEXT NULL,
                `precio_lista` DECIMAL(12, 2) NULL,
                `precio_marcaje` DECIMAL(12, 2) NULL,
                `mes_campana` VARCHAR(7) NOT NULL,
                `fecha_inicio` DATE NULL,
                `fecha_fin` DATE NULL,
                `imagen_path` VARCHAR(255) NULL,
                `modelo_3d_path` VARCHAR(255) NULL,
                `modelo_3d_size_bytes` BIGINT UNSIGNED NULL,
                `destacado` TINYINT(1) NOT NULL DEFAULT 0,
                `orden` INT UNSIGNED NOT NULL DEFAULT 0,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_by` BIGINT UNSIGNED NULL,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_innovaciones_mes_active` (`mes_campana`, `is_active`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function getImagenUrlAttribute(): ?string
    {
        if (empty($this->imagen_path)) {
            return null;
        }
        $path = (string) $this->imagen_path;
        return str_starts_with($path, 'http') ? $path : url(Storage::url($path));
    }

    public function getModelo3dUrlAttribute(): ?string
    {
        if (empty($this->modelo_3d_path)) {
            return null;
        }
        $path = (string) $this->modelo_3d_path;
        return str_starts_with($path, 'http') ? $path : url(Storage::url($path));
    }

    /**
     * Formato compacto y limpio para Android (y reutilizable en Web).
     *
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        return [
            'id' => (int) $this->id,
            'titulo' => (string) $this->titulo,
            'marca' => $this->marca ?: null,
            'categoria' => $this->categoria ?: null,
            'descripcion' => $this->descripcion ?: null,
            'precio_lista' => $this->precio_lista !== null ? round((float) $this->precio_lista, 2) : null,
            'precio_marcaje' => $this->precio_marcaje !== null ? round((float) $this->precio_marcaje, 2) : null,
            'mes_campana' => (string) $this->mes_campana,
            'fecha_inicio' => $this->fecha_inicio ? substr((string) $this->fecha_inicio, 0, 10) : null,
            'fecha_fin' => $this->fecha_fin ? substr((string) $this->fecha_fin, 0, 10) : null,
            'imagen_url' => $this->imagen_url,
            'tiene_modelo_3d' => !empty($this->modelo_3d_path),
            'modelo_3d_url' => $this->modelo_3d_url,
            'modelo_3d_size_bytes' => $this->modelo_3d_size_bytes ? (int) $this->modelo_3d_size_bytes : null,
            'destacado' => (bool) $this->destacado,
            'orden' => (int) $this->orden,
            'is_active' => (bool) $this->is_active,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
