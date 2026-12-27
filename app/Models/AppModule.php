<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AppModule extends Model
{
    use HasFactory;

    public const RETIRED_CODES = [
        'tracking',
        'oportunidades',
        'saneamiento',
    ];

    protected $table = 'app_modules';

    protected $fillable = [
        'code',
        'name',
        'description',
        'is_active',
        'order',
        'config',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'order' => 'integer',
        'config' => 'array',
    ];

    /**
     * Garantiza que los nuevos módulos oficiales existan en app_modules sin alterar los existentes.
     */
    public static function ensureNewModulesRegistered(): void
    {
        $nuevos = [
            [
                'code' => 'sugerido',
                'name' => 'Pedido Sugerido',
                'description' => 'Sugerido de compra por cliente con precios unificados',
                'is_active' => true,
                'order' => 11,
            ],
            [
                'code' => 'avance_mensual',
                'name' => 'Avance Mensual',
                'description' => 'Avance mensual de ventas y objetivos por ruta y cliente',
                'is_active' => true,
                'order' => 12,
            ],
            [
                'code' => 'precios',
                'name' => 'Precios de Productos',
                'description' => 'Catálogo de precio lista, marcaje y código de barras',
                'is_active' => true,
                'order' => 13,
            ],
            [
                'code' => 'innovaciones',
                'name' => 'Innovaciones',
                'description' => 'Lanzamientos del mes con galería de fotografías y precios en vivo',
                'is_active' => true,
                'order' => 14,
            ],
        ];

        foreach ($nuevos as $mod) {
            self::firstOrCreate(
                ['code' => $mod['code']],
                [
                    'name' => $mod['name'],
                    'description' => $mod['description'],
                    'is_active' => $mod['is_active'],
                    'order' => $mod['order'],
                    'config' => [],
                ]
            );
        }
    }

    /**
     * Obtiene el valor de una clave dentro de config con fallback opcional.
     */
    public function getConfigValue(string $key, mixed $default = null): mixed
    {
        return data_get($this->config, $key, $default);
    }

    /**
     * Actualiza o inserta un valor dentro de config.
     */
    public function setConfigValue(string $key, mixed $value): self
    {
        $current = $this->config ?? [];
        $current[$key] = $value;
        $this->config = $current;
        return $this;
    }
}

