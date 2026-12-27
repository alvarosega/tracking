<?php

declare(strict_types=1);

namespace App\Actions\Api\Productos;

use App\Services\Shared\ProductNormalizerService;
use Illuminate\Support\Facades\DB;

class GetProductosPreciosApiAction
{
    /**
     * Consulta los precios unificados (precio_lista y precio_marcaje) de productos activos.
     * Permite buscar por nombre de producto, código ERP o código de barras, o traer todo el catálogo.
     *
     * @return array{
     *   status: string,
     *   total: int,
     *   productos: array<int, array{producto: string, categoria: string, precio_lista: float|null, precio_marcaje: float|null}>
     * }
     */
    public function execute(
        ?string $search = null,
        ?string $categoria = null,
        bool $soloConPrecio = false,
        ?int $limit = null
    ): array {
        if (!ProductNormalizerService::preciosTablesAvailable()) {
            return [
                'status' => 'success',
                'total' => 0,
                'productos' => [],
            ];
        }

        $conn = DB::connection('supervisor');
        $searchTrim = trim((string) $search);
        $categoriaTrim = trim((string) $categoria);

        $query = $conn->table('dim_productos as dp')
            ->leftJoin('dim_productos_precios as pp', 'dp.producto_norm', '=', 'pp.producto_norm')
            ->whereRaw("UPPER(TRIM(dp.activo)) = 'SI'")
            ->select([
                'dp.producto_norm',
                DB::raw('MIN(dp.producto_unificado) as producto'),
                DB::raw("COALESCE(MAX(NULLIF(TRIM(dp.categoria), '')), 'SIN CATEGORÍA') as categoria"),
                DB::raw("MAX(NULLIF(TRIM(dp.codigo_barra), '')) as codigo_barra"),
                DB::raw('MAX(pp.precio_lista) as precio_lista'),
                DB::raw('MAX(pp.precio_marcaje) as precio_marcaje'),
            ])
            ->groupBy('dp.producto_norm')
            ->orderBy('producto', 'asc');

        if ($categoriaTrim !== '') {
            $query->whereRaw('UPPER(TRIM(dp.categoria)) = ?', [mb_strtoupper($categoriaTrim, 'UTF-8')]);
        }

        if ($searchTrim !== '') {
            $like = '%' . mb_strtolower($searchTrim, 'UTF-8') . '%';
            $query->where(function ($q) use ($like, $searchTrim): void {
                $q->whereRaw('LOWER(dp.producto_unificado) LIKE ?', [$like])
                  ->orWhereRaw('LOWER(dp.descripcion) LIKE ?', [$like])
                  ->orWhereRaw('LOWER(COALESCE(dp.codigo, "")) LIKE ?', [$like])
                  ->orWhereRaw('LOWER(COALESCE(dp.codigo_barra, "")) LIKE ?', [$like]);
                if (is_numeric($searchTrim)) {
                    $q->orWhere('dp.id_producto', (int) $searchTrim);
                }
            });
        }

        if ($soloConPrecio) {
            $query->where(function ($q): void {
                $q->whereNotNull('pp.precio_lista')
                  ->orWhereNotNull('pp.precio_marcaje');
            });
        }

        if ($limit !== null && $limit > 0) {
            $query->limit(min(500, $limit));
        }

        $rows = $query->get();

        $productos = [];
        foreach ($rows as $r) {
            $productos[] = [
                'producto' => (string) $r->producto,
                'categoria' => (string) $r->categoria,
                'codigo_barra' => $r->codigo_barra !== null && trim((string) $r->codigo_barra) !== ''
                    ? trim((string) $r->codigo_barra)
                    : null,
                'precio_lista' => $r->precio_lista !== null ? round((float) $r->precio_lista, 2) : null,
                'precio_marcaje' => $r->precio_marcaje !== null ? round((float) $r->precio_marcaje, 2) : null,
            ];
        }

        return [
            'status' => 'success',
            'total' => count($productos),
            'productos' => $productos,
        ];
    }
}
