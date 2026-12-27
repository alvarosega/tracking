<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Ingesta;

use App\Services\Ingesta\ExcelCsvParser;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessPreciosIngestaAction
{
    public function __construct(
        protected ExcelCsvParser $parser
    ) {}

    /**
     * Procesa un archivo Excel/CSV con columnas Producto, PrecioLista y PrecioMarcaje
     * y actualiza masivamente dim_productos_precios por producto_norm.
     *
     * @return array<string, mixed>
     * @throws Exception
     */
    public function execute(UploadedFile|string $file, ?string $originalFilename = null, ?string $updatedBy = null): array
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        ProcessProductosIngestaAction::ensureTablesExist();

        $filePath = is_string($file) ? $file : $file->getRealPath();
        $filename = $originalFilename ?? (is_string($file) ? basename($file) : $file->getClientOriginalName());
        $fileHash = @hash_file('sha256', $filePath) ?: md5($filename . microtime(true));

        $headers = $this->parser->extractHeaders($filePath, $filename);
        if (empty($headers)) {
            throw new Exception('El archivo de precios está vacío o no contiene cabeceras en la fila 1.');
        }

        $hasProducto = false;
        $hasPrecio = false;
        foreach ($headers as $h) {
            $clean = strtolower(str_replace([' ', '_', "\xEF\xBB\xBF"], '', trim((string) $h)));
            if (in_array($clean, ['producto', 'productounificado', 'descripcion', 'descripcionunificada'], true)) {
                $hasProducto = true;
            }
            if (in_array($clean, ['preciolista', 'preciomarcaje'], true)) {
                $hasPrecio = true;
            }
        }

        if (!$hasProducto || !$hasPrecio) {
            $sample = implode(', ', array_slice($headers, 0, 8));
            throw new Exception("El archivo debe incluir la columna 'Producto' y al menos 'PrecioLista' o 'PrecioMarcaje'. Cabeceras detectadas: [{$sample}]");
        }

        $rawRows = $this->parser->parseToAssociativeRows($filePath, 0, $filename);
        $totalLeidas = count($rawRows);

        if ($totalLeidas === 0) {
            throw new Exception('El archivo de precios no contiene filas de datos.');
        }

        $nowStr = Carbon::now('America/La_Paz')->format('Y-m-d H:i:s');
        $dedup = [];
        $ignoradas = 0;

        foreach ($rawRows as $row) {
            $producto = '';
            $precioLista = null;
            $precioMarcaje = null;

            foreach ($row as $k => $v) {
                $cleanK = strtolower(str_replace([' ', '_', "\xEF\xBB\xBF"], '', trim((string) $k)));
                if (in_array($cleanK, ['producto', 'productounificado', 'descripcion', 'descripcionunificada'], true)) {
                    $valStr = trim((string) ($v ?? ''));
                    if ($valStr !== '' && $producto === '') {
                        $producto = $valStr;
                    }
                } elseif ($cleanK === 'preciolista') {
                    $precioLista = $this->parseNullablePrice($v);
                } elseif ($cleanK === 'preciomarcaje') {
                    $precioMarcaje = $this->parseNullablePrice($v);
                }
            }

            if ($producto === '' || ($precioLista === null && $precioMarcaje === null)) {
                $ignoradas++;
                continue;
            }

            $norm = ProcessProductosIngestaAction::normalizeProductName($producto);
            $dedup[$norm] = [
                'producto' => mb_substr($producto, 0, 255, 'UTF-8'),
                'producto_norm' => mb_substr($norm, 0, 255, 'UTF-8'),
                'precio_lista' => $precioLista,
                'precio_marcaje' => $precioMarcaje,
                'updated_by' => $updatedBy ? mb_substr($updatedBy, 0, 100, 'UTF-8') : null,
                'updated_at' => $nowStr,
            ];
        }

        if (empty($dedup)) {
            throw new Exception('No se encontraron filas válidas con Producto y al menos un precio numérico.');
        }

        $conn = DB::connection('supervisor');
        $existentesRows = $conn->table('dim_productos_precios')
            ->select(['producto_norm', 'precio_lista', 'precio_marcaje'])
            ->get();

        $existentesMap = [];
        foreach ($existentesRows as $er) {
            $existentesMap[(string) $er->producto_norm] = [
                'precio_lista' => $er->precio_lista !== null ? (float) $er->precio_lista : null,
                'precio_marcaje' => $er->precio_marcaje !== null ? (float) $er->precio_marcaje : null,
            ];
        }

        $nuevos = 0;
        $modificados = 0;
        foreach ($dedup as $normKey => &$item) {
            if (isset($existentesMap[$normKey])) {
                $modificados++;
                // Conservar el precio previo en BD si el archivo solo trajo una de las dos columnas
                if ($item['precio_lista'] === null && $existentesMap[$normKey]['precio_lista'] !== null) {
                    $item['precio_lista'] = $existentesMap[$normKey]['precio_lista'];
                }
                if ($item['precio_marcaje'] === null && $existentesMap[$normKey]['precio_marcaje'] !== null) {
                    $item['precio_marcaje'] = $existentesMap[$normKey]['precio_marcaje'];
                }
            } else {
                $nuevos++;
            }
        }
        unset($item);

        foreach (array_chunk(array_values($dedup), 300) as $chunk) {
            $conn->table('dim_productos_precios')->upsert(
                $chunk,
                ['producto_norm'],
                ['producto', 'precio_lista', 'precio_marcaje', 'updated_by', 'updated_at']
            );
        }

        try {
            $conn->table('sys_cargas')->insert([
                'tipo_entidad' => 'DIM_PRODUCTOS_PRECIOS',
                'archivo_original' => mb_substr($filename, 0, 255, 'UTF-8'),
                'sha256' => $fileHash,
                'fecha_ingesta' => $nowStr,
                'filas_leidas' => $totalLeidas,
                'filas_insertadas' => $nuevos,
                'filas_actualizadas' => $modificados,
                'estado' => 'COMPLETADO',
            ]);
        } catch (Throwable) {
            // No interrumpir si sys_cargas tiene esquema diferente
        }

        return [
            'status' => 'success',
            'filas_leidas' => $totalLeidas,
            'procesados' => count($dedup),
            'nuevos' => $nuevos,
            'modificados' => $modificados,
            'ignoradas' => $ignoradas,
            'archivo' => $filename,
        ];
    }

    private function parseNullablePrice(mixed $val): ?float
    {
        if ($val === null || $val === '') {
            return null;
        }
        $clean = str_replace([' ', ','], ['', '.'], trim((string) $val));
        if (!is_numeric($clean)) {
            return null;
        }
        $num = round((float) $clean, 2);
        return $num >= 0 ? $num : null;
    }
}
