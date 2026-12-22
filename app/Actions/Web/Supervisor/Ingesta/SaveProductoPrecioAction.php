<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Ingesta;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaveProductoPrecioAction
{
    /**
     * Guarda o actualiza precio_lista y precio_marcaje para uno o varios productos unificados.
     *
     * @param array<int, array{producto: string, precio_lista?: mixed, precio_marcaje?: mixed}> $items
     * @return array{saved: int}
     */
    public function execute(array $items, ?string $updatedBy = null): array
    {
        ProcessProductosIngestaAction::ensureTablesExist();

        if (empty($items)) {
            throw new InvalidArgumentException('No se recibieron productos para guardar.');
        }

        $nowStr = Carbon::now('America/La_Paz')->format('Y-m-d H:i:s');
        $rows = [];

        foreach ($items as $item) {
            $producto = trim((string) ($item['producto'] ?? ''));
            if ($producto === '') {
                continue;
            }

            $productoNorm = ProcessProductosIngestaAction::normalizeProductName($producto);
            $precioLista = $this->parseNullablePrice($item['precio_lista'] ?? null);
            $precioMarcaje = $this->parseNullablePrice($item['precio_marcaje'] ?? null);

            $rows[$productoNorm] = [
                'producto' => mb_substr($producto, 0, 255, 'UTF-8'),
                'producto_norm' => mb_substr($productoNorm, 0, 255, 'UTF-8'),
                'precio_lista' => $precioLista,
                'precio_marcaje' => $precioMarcaje,
                'updated_by' => $updatedBy ? mb_substr($updatedBy, 0, 100, 'UTF-8') : null,
                'updated_at' => $nowStr,
            ];
        }

        if (empty($rows)) {
            throw new InvalidArgumentException('Ningún producto válido para actualizar.');
        }

        $conn = DB::connection('supervisor');
        $conn->table('dim_productos_precios')->upsert(
            array_values($rows),
            ['producto_norm'],
            ['producto', 'precio_lista', 'precio_marcaje', 'updated_by', 'updated_at']
        );

        return [
            'saved' => count($rows),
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
