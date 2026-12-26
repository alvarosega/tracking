<?php

declare(strict_types=1);

namespace App\Services\Shared;

use Illuminate\Support\Facades\DB;
use Throwable;

class ProductNormalizerService
{
    /**
     * Normaliza el nombre unificado del producto para cruzar códigos repetidos y fact_ventas.producto.
     */
    public static function normalizeProductName(string $name): string
    {
        $clean = preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);
        return mb_strtoupper($clean, 'UTF-8');
    }

    /**
     * Verifica de forma liviana si existen las tablas de productos y precios en la BD supervisor.
     */
    public static function preciosTablesAvailable(): bool
    {
        try {
            $conn = DB::connection('supervisor');
            $conn->selectOne('SELECT 1 FROM `dim_productos` LIMIT 1');
            $conn->selectOne('SELECT 1 FROM `dim_productos_precios` LIMIT 1');
            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
