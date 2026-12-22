<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Ingesta;

use App\Services\Ingesta\ExcelCsvParser;
use App\Services\Ingesta\IngestaValidator;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessProductosIngestaAction
{
    public function __construct(
        protected ExcelCsvParser $parser,
        protected IngestaValidator $validator
    ) {}

    /**
     * Garantiza que existan las tablas dim_productos y dim_productos_precios en la BD supervisor
     * con todas las columnas requeridas. Si existe una tabla placeholder antigua/vacía sin id_producto,
     * la recrea automáticamente con el esquema completo del ERP.
     */
    public static function ensureTablesExist(): void
    {
        $conn = DB::connection('supervisor');

        $tablaExiste = false;
        $colsActuales = [];
        try {
            $cols = $conn->select('SHOW COLUMNS FROM `dim_productos`');
            $tablaExiste = true;
            foreach ($cols as $c) {
                $colsActuales[strtolower((string) ($c->Field ?? ''))] = true;
            }
        } catch (Throwable) {
            $tablaExiste = false;
        }

        if ($tablaExiste && !isset($colsActuales['id_producto'])) {
            $totalFilas = (int) ($conn->selectOne('SELECT COUNT(*) AS total FROM `dim_productos`')->total ?? 0);
            if ($totalFilas === 0) {
                $conn->statement('DROP TABLE `dim_productos`');
                $tablaExiste = false;
                $colsActuales = [];
            } else {
                // Si ya tenía filas con otro esquema, agregar columnas faltantes sin perder datos
                $alterCols = [
                    'id_producto' => 'BIGINT NOT NULL DEFAULT 0',
                    'proveedor' => 'VARCHAR(150) NULL',
                    'categoria' => 'VARCHAR(150) NULL',
                    'marca' => 'VARCHAR(120) NULL',
                    'codigo' => 'VARCHAR(100) NULL',
                    'codigo_proveedor' => 'VARCHAR(100) NULL',
                    'descripcion' => "VARCHAR(255) NOT NULL DEFAULT ''",
                    'descripcion_50' => 'VARCHAR(150) NULL',
                    'descripcion_25' => 'VARCHAR(100) NULL',
                    'descripcion_larga' => 'TEXT NULL',
                    'conversion' => 'DECIMAL(12, 4) NULL DEFAULT 1',
                    'descripcion_unidad' => 'VARCHAR(255) NULL',
                    'descripcion_unidad_50' => 'VARCHAR(150) NULL',
                    'descripcion_unidad_25' => 'VARCHAR(100) NULL',
                    'descripcion_unificada' => 'VARCHAR(255) NULL',
                    'producto_unificado' => "VARCHAR(255) NOT NULL DEFAULT ''",
                    'producto_norm' => "VARCHAR(255) NOT NULL DEFAULT ''",
                    'presentacion' => 'VARCHAR(120) NULL',
                    'unidad_manejo' => 'VARCHAR(80) NULL',
                    'codigo_barra' => 'VARCHAR(100) NULL',
                    'ucc14' => 'VARCHAR(100) NULL',
                    'organizacion' => 'VARCHAR(50) NULL',
                    'moneda' => 'VARCHAR(50) NULL',
                    'unidad_vendible' => 'VARCHAR(50) NULL',
                    'unidad_vendible_paquete' => 'VARCHAR(50) NULL',
                    'dimension_unidad' => 'VARCHAR(80) NULL',
                    'dimension_paquete' => 'VARCHAR(80) NULL',
                    'peso' => 'DECIMAL(12, 4) NULL DEFAULT 0',
                    'alto' => 'DECIMAL(12, 4) NULL DEFAULT 0',
                    'largo' => 'DECIMAL(12, 4) NULL DEFAULT 0',
                    'ancho' => 'DECIMAL(12, 4) NULL DEFAULT 0',
                    'producto_promocion' => 'VARCHAR(20) NULL',
                    'descarga_movil' => 'VARCHAR(20) NULL',
                    'codigo_sin' => 'VARCHAR(80) NULL',
                    'actividad_economica' => 'VARCHAR(80) NULL',
                    'tipo_almacen' => 'VARCHAR(80) NULL',
                    'salvage' => 'VARCHAR(50) NULL',
                    'activo' => "VARCHAR(20) NOT NULL DEFAULT 'SI'",
                ];
                foreach ($alterCols as $colName => $definition) {
                    if (!isset($colsActuales[$colName])) {
                        $conn->statement("ALTER TABLE `dim_productos` ADD COLUMN `{$colName}` {$definition}");
                    }
                }
            }
        }

        if (!$tablaExiste) {
            $conn->statement("
            CREATE TABLE IF NOT EXISTS `dim_productos` (
                `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `id_producto` BIGINT NOT NULL,
                `proveedor` VARCHAR(150) NULL,
                `categoria` VARCHAR(150) NULL,
                `marca` VARCHAR(120) NULL,
                `codigo` VARCHAR(100) NULL,
                `codigo_proveedor` VARCHAR(100) NULL,
                `descripcion` VARCHAR(255) NOT NULL,
                `descripcion_50` VARCHAR(150) NULL,
                `descripcion_25` VARCHAR(100) NULL,
                `descripcion_larga` TEXT NULL,
                `conversion` DECIMAL(12, 4) NULL DEFAULT 1,
                `descripcion_unidad` VARCHAR(255) NULL,
                `descripcion_unidad_50` VARCHAR(150) NULL,
                `descripcion_unidad_25` VARCHAR(100) NULL,
                `descripcion_unificada` VARCHAR(255) NULL,
                `producto_unificado` VARCHAR(255) NOT NULL,
                `producto_norm` VARCHAR(255) NOT NULL,
                `presentacion` VARCHAR(120) NULL,
                `unidad_manejo` VARCHAR(80) NULL,
                `codigo_barra` VARCHAR(100) NULL,
                `ucc14` VARCHAR(100) NULL,
                `organizacion` VARCHAR(50) NULL,
                `moneda` VARCHAR(50) NULL,
                `unidad_vendible` VARCHAR(50) NULL,
                `unidad_vendible_paquete` VARCHAR(50) NULL,
                `dimension_unidad` VARCHAR(80) NULL,
                `dimension_paquete` VARCHAR(80) NULL,
                `peso` DECIMAL(12, 4) NULL DEFAULT 0,
                `alto` DECIMAL(12, 4) NULL DEFAULT 0,
                `largo` DECIMAL(12, 4) NULL DEFAULT 0,
                `ancho` DECIMAL(12, 4) NULL DEFAULT 0,
                `producto_promocion` VARCHAR(20) NULL,
                `descarga_movil` VARCHAR(20) NULL,
                `codigo_sin` VARCHAR(80) NULL,
                `actividad_economica` VARCHAR(80) NULL,
                `tipo_almacen` VARCHAR(80) NULL,
                `salvage` VARCHAR(50) NULL,
                `activo` VARCHAR(20) NOT NULL DEFAULT 'SI',
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uk_dim_productos_id_producto` (`id_producto`),
                INDEX `idx_dim_productos_norm` (`producto_norm`(191)),
                INDEX `idx_dim_productos_activo` (`activo`),
                INDEX `idx_dim_productos_categoria` (`categoria`(100)),
                INDEX `idx_dim_productos_codigo` (`codigo`(80))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        }

        $conn->statement("
            CREATE TABLE IF NOT EXISTS `dim_productos_precios` (
                `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `producto` VARCHAR(255) NOT NULL,
                `producto_norm` VARCHAR(255) NOT NULL,
                `precio_lista` DECIMAL(12, 2) NULL,
                `precio_marcaje` DECIMAL(12, 2) NULL,
                `updated_by` VARCHAR(100) NULL,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uk_dim_productos_precios_norm` (`producto_norm`(191))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /**
     * Normaliza el nombre unificado del producto para cruzar códigos repetidos y fact_ventas.producto.
     */
    public static function normalizeProductName(string $name): string
    {
        $clean = preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);
        return mb_strtoupper($clean, 'UTF-8');
    }

    /**
     * Procesa la carga del catálogo ERP de productos hacia dim_productos (upsert por id_producto).
     *
     * @return array<string, mixed>
     * @throws Exception
     */
    public function execute(UploadedFile|string $file, ?string $originalFilename = null): array
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        self::ensureTablesExist();

        $filePath = is_string($file) ? $file : $file->getRealPath();
        $filename = $originalFilename ?? (is_string($file) ? basename($file) : $file->getClientOriginalName());
        $fileHash = @hash_file('sha256', $filePath) ?: md5($filename . microtime(true));

        $headers = $this->parser->extractHeaders($filePath, $filename);
        $this->validator->validateSchema($headers, 'DIM_PRODUCTOS');

        $rawRows = $this->parser->parseToAssociativeRows($filePath, 0, $filename);
        $totalLeidas = count($rawRows);

        if ($totalLeidas === 0) {
            throw new Exception('El archivo de productos no contiene filas de datos.');
        }

        $nowStr = Carbon::now('America/La_Paz')->format('Y-m-d H:i:s');
        $dedupById = [];
        $ignoradas = 0;

        foreach ($rawRows as $rawRow) {
            $mapped = $this->validator->mapRowColumns($rawRow, 'DIM_PRODUCTOS');

            $idProdRaw = trim((string) ($mapped['id_producto'] ?? ''));
            if ($idProdRaw === '' || !is_numeric($idProdRaw)) {
                $ignoradas++;
                continue;
            }

            $idProducto = (int) $idProdRaw;
            $descripcion = trim((string) ($mapped['descripcion'] ?? ''));
            $descUnif = trim((string) ($mapped['descripcion_unificada'] ?? ''));
            $productoUnificado = $descUnif !== '' ? $descUnif : $descripcion;

            if ($productoUnificado === '') {
                $ignoradas++;
                continue;
            }

            $productoNorm = self::normalizeProductName($productoUnificado);
            $activoRaw = mb_strtoupper(trim((string) ($mapped['activo'] ?? 'SI')), 'UTF-8');
            $activo = in_array($activoRaw, ['NO', '0', 'FALSE', 'INACTIVO', 'N'], true) ? 'NO' : 'SI';

            $dedupById[$idProducto] = [
                'id_producto' => $idProducto,
                'proveedor' => $this->strOrNull($mapped['proveedor'] ?? null, 150),
                'categoria' => $this->strOrNull($mapped['categoria'] ?? null, 150),
                'marca' => $this->strOrNull($mapped['marca'] ?? null, 120),
                'codigo' => $this->strOrNull($mapped['codigo'] ?? null, 100),
                'codigo_proveedor' => $this->strOrNull($mapped['codigo_proveedor'] ?? null, 100),
                'descripcion' => mb_substr($descripcion !== '' ? $descripcion : $productoUnificado, 0, 255, 'UTF-8'),
                'descripcion_50' => $this->strOrNull($mapped['descripcion_50'] ?? null, 150),
                'descripcion_25' => $this->strOrNull($mapped['descripcion_25'] ?? null, 100),
                'descripcion_larga' => $this->strOrNull($mapped['descripcion_larga'] ?? null),
                'conversion' => $this->parseDecimal($mapped['conversion'] ?? 1),
                'descripcion_unidad' => $this->strOrNull($mapped['descripcion_unidad'] ?? null, 255),
                'descripcion_unidad_50' => $this->strOrNull($mapped['descripcion_unidad_50'] ?? null, 150),
                'descripcion_unidad_25' => $this->strOrNull($mapped['descripcion_unidad_25'] ?? null, 100),
                'descripcion_unificada' => $descUnif !== '' ? mb_substr($descUnif, 0, 255, 'UTF-8') : null,
                'producto_unificado' => mb_substr($productoUnificado, 0, 255, 'UTF-8'),
                'producto_norm' => mb_substr($productoNorm, 0, 255, 'UTF-8'),
                'presentacion' => $this->strOrNull($mapped['presentacion'] ?? null, 120),
                'unidad_manejo' => $this->strOrNull($mapped['unidad_manejo'] ?? null, 80),
                'codigo_barra' => $this->strOrNull($mapped['codigo_barra'] ?? null, 100),
                'ucc14' => $this->strOrNull($mapped['ucc14'] ?? null, 100),
                'organizacion' => $this->strOrNull($mapped['organizacion'] ?? null, 50),
                'moneda' => $this->strOrNull($mapped['moneda'] ?? null, 50),
                'unidad_vendible' => $this->strOrNull($mapped['unidad_vendible'] ?? null, 50),
                'unidad_vendible_paquete' => $this->strOrNull($mapped['unidad_vendible_paquete'] ?? null, 50),
                'dimension_unidad' => $this->strOrNull($mapped['dimension_unidad'] ?? null, 80),
                'dimension_paquete' => $this->strOrNull($mapped['dimension_paquete'] ?? null, 80),
                'peso' => $this->parseDecimal($mapped['peso'] ?? 0),
                'alto' => $this->parseDecimal($mapped['alto'] ?? 0),
                'largo' => $this->parseDecimal($mapped['largo'] ?? 0),
                'ancho' => $this->parseDecimal($mapped['ancho'] ?? 0),
                'producto_promocion' => $this->strOrNull($mapped['producto_promocion'] ?? null, 20),
                'descarga_movil' => $this->strOrNull($mapped['descarga_movil'] ?? null, 20),
                'codigo_sin' => $this->strOrNull($mapped['codigo_sin'] ?? null, 80),
                'actividad_economica' => $this->strOrNull($mapped['actividad_economica'] ?? null, 80),
                'tipo_almacen' => $this->strOrNull($mapped['tipo_almacen'] ?? null, 80),
                'salvage' => $this->strOrNull($mapped['salvage'] ?? null, 50),
                'activo' => $activo,
                'updated_at' => $nowStr,
            ];
        }

        if (empty($dedupById)) {
            throw new Exception('No se encontraron productos válidos con IdProducto y Descripcion.');
        }

        $conn = DB::connection('supervisor');
        $existentesIds = array_flip(
            $conn->table('dim_productos')->pluck('id_producto')->map(fn ($v) => (int) $v)->all()
        );

        $nuevos = 0;
        $actualizados = 0;
        $activos = 0;
        $inactivos = 0;
        $normSet = [];

        foreach ($dedupById as $idProd => $row) {
            if (isset($existentesIds[$idProd])) {
                $actualizados++;
            } else {
                $nuevos++;
            }
            if ($row['activo'] === 'SI') {
                $activos++;
            } else {
                $inactivos++;
            }
            $normSet[$row['producto_norm']] = true;
        }

        $updateCols = [
            'proveedor', 'categoria', 'marca', 'codigo', 'codigo_proveedor',
            'descripcion', 'descripcion_50', 'descripcion_25', 'descripcion_larga',
            'conversion', 'descripcion_unidad', 'descripcion_unidad_50', 'descripcion_unidad_25',
            'descripcion_unificada', 'producto_unificado', 'producto_norm',
            'presentacion', 'unidad_manejo', 'codigo_barra', 'ucc14',
            'organizacion', 'moneda', 'unidad_vendible', 'unidad_vendible_paquete',
            'dimension_unidad', 'dimension_paquete', 'peso', 'alto', 'largo', 'ancho',
            'producto_promocion', 'descarga_movil', 'codigo_sin', 'actividad_economica',
            'tipo_almacen', 'salvage', 'activo', 'updated_at',
        ];

        $rowsList = array_values($dedupById);
        foreach (array_chunk($rowsList, 300) as $chunk) {
            $conn->table('dim_productos')->upsert($chunk, ['id_producto'], $updateCols);
        }

        // Registrar bitácora en sys_cargas si la tabla existe
        try {
            $conn->table('sys_cargas')->insert([
                'tipo_entidad' => 'DIM_PRODUCTOS',
                'archivo_original' => mb_substr($filename, 0, 255, 'UTF-8'),
                'sha256' => $fileHash,
                'fecha_ingesta' => $nowStr,
                'filas_leidas' => $totalLeidas,
                'filas_insertadas' => $nuevos,
                'filas_actualizadas' => $actualizados,
                'estado' => 'COMPLETADO',
            ]);
        } catch (Throwable) {
            // Si el esquema de sys_cargas difiere en alguna columna, no interrumpir la carga exitosa
        }

        return [
            'status' => 'success',
            'filas_leidas' => $totalLeidas,
            'procesados' => count($rowsList),
            'nuevos' => $nuevos,
            'filas_nuevas' => $nuevos,
            'modificados' => $actualizados,
            'filas_actualizadas' => $actualizados,
            'filas_ignoradas' => $ignoradas,
            'activos' => $activos,
            'inactivos' => $inactivos,
            'productos_unificados' => count($normSet),
            'archivo' => $filename,
        ];
    }

    private function strOrNull(mixed $value, ?int $maxLen = null): ?string
    {
        if ($value === null) {
            return null;
        }
        $s = trim((string) $value);
        if ($s === '') {
            return null;
        }
        return $maxLen !== null ? mb_substr($s, 0, $maxLen, 'UTF-8') : $s;
    }

    private function parseDecimal(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        $s = str_replace([' ', ','], ['', '.'], trim((string) $value));
        return is_numeric($s) ? (float) $s : 0.0;
    }
}
