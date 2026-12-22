<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Ingesta;

use Illuminate\Support\Facades\DB;

class GetProductosPreciosAction
{
    /**
     * Lista los productos unificados (por producto_norm) desde dim_productos con sus precios
     * (precio_lista y precio_marcaje) y la lista de códigos ERP agrupados bajo cada producto.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function execute(array $filters = []): array
    {
        ProcessProductosIngestaAction::ensureTablesExist();

        $estado = strtolower(trim((string) ($filters['estado'] ?? 'activos'))); // activos | inactivos | todos
        $categoria = trim((string) ($filters['categoria'] ?? ''));
        $proveedor = trim((string) ($filters['proveedor'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));
        $precioFiltro = strtolower(trim((string) ($filters['precio_filtro'] ?? 'todos'))); // todos | con_precio | sin_precio

        $conn = DB::connection('supervisor');

        // Catálogos para filtros
        $categorias = $conn->table('dim_productos')
            ->whereNotNull('categoria')
            ->where('categoria', '!=', '')
            ->distinct()
            ->orderBy('categoria')
            ->pluck('categoria')
            ->values()
            ->all();

        $proveedores = $conn->table('dim_productos')
            ->whereNotNull('proveedor')
            ->where('proveedor', '!=', '')
            ->distinct()
            ->orderBy('proveedor')
            ->pluck('proveedor')
            ->values()
            ->all();

        // Consultar todas las filas de dim_productos (catálogo típico 500 - 3000 SKUs)
        $query = $conn->table('dim_productos as dp')
            ->leftJoin('dim_productos_precios as pp', 'dp.producto_norm', '=', 'pp.producto_norm')
            ->select([
                'dp.id_producto',
                'dp.codigo',
                'dp.codigo_proveedor',
                'dp.descripcion',
                'dp.descripcion_unificada',
                'dp.producto_unificado',
                'dp.producto_norm',
                'dp.categoria',
                'dp.proveedor',
                'dp.marca',
                'dp.conversion',
                'dp.unidad_manejo',
                'dp.codigo_barra',
                'dp.producto_promocion',
                'dp.activo',
                'pp.precio_lista',
                'pp.precio_marcaje',
                'pp.updated_by as precio_updated_by',
                'pp.updated_at as precio_updated_at',
            ])
            ->orderBy('dp.producto_unificado', 'asc')
            ->orderBy('dp.id_producto', 'asc');

        if ($categoria !== '') {
            $query->where('dp.categoria', $categoria);
        }

        if ($proveedor !== '') {
            $query->where('dp.proveedor', $proveedor);
        }

        $rows = $query->get();

        // Agrupar por producto_norm (unificación de códigos que corresponden al mismo producto)
        $grouped = [];
        foreach ($rows as $r) {
            $norm = (string) $r->producto_norm;
            if (!isset($grouped[$norm])) {
                $grouped[$norm] = [
                    'producto_norm' => $norm,
                    'producto' => (string) $r->producto_unificado,
                    'categoria' => $r->categoria ?: 'SIN CATEGORÍA',
                    'proveedor' => $r->proveedor ?: '',
                    'marca' => $r->marca ?: '',
                    'tiene_activo' => false,
                    'total_codigos' => 0,
                    'codigos_activos' => 0,
                    'precio_lista' => $r->precio_lista !== null ? round((float) $r->precio_lista, 2) : null,
                    'precio_marcaje' => $r->precio_marcaje !== null ? round((float) $r->precio_marcaje, 2) : null,
                    'precio_updated_by' => $r->precio_updated_by,
                    'precio_updated_at' => $r->precio_updated_at ? substr((string) $r->precio_updated_at, 0, 16) : null,
                    'codigos' => [],
                ];
            }

            $esActivo = strtoupper(trim((string) $r->activo)) === 'SI';
            if ($esActivo) {
                $grouped[$norm]['tiene_activo'] = true;
                $grouped[$norm]['codigos_activos']++;
            }
            $grouped[$norm]['total_codigos']++;

            $grouped[$norm]['codigos'][] = [
                'id_producto' => (int) $r->id_producto,
                'codigo' => (string) ($r->codigo ?? ''),
                'codigo_barra' => (string) ($r->codigo_barra ?? ''),
                'descripcion' => (string) ($r->descripcion ?? ''),
                'conversion' => $r->conversion !== null ? (float) $r->conversion : 1.0,
                'unidad_manejo' => (string) ($r->unidad_manejo ?? ''),
                'activo' => $esActivo ? 'SI' : 'NO',
            ];
        }

        // Aplicar filtros sobre productos unificados
        $searchLower = mb_strtolower($search, 'UTF-8');
        $items = [];
        $totalActivos = 0;
        $totalInactivos = 0;
        $totalConPrecio = 0;
        $totalSinPrecio = 0;

        foreach ($grouped as $item) {
            if ($item['tiene_activo']) {
                $totalActivos++;
            } else {
                $totalInactivos++;
            }

            if ($estado === 'activos' && !$item['tiene_activo']) {
                continue;
            }
            if ($estado === 'inactivos' && $item['tiene_activo']) {
                continue;
            }

            $tienePrecio = ($item['precio_lista'] !== null || $item['precio_marcaje'] !== null);
            if ($tienePrecio) {
                $totalConPrecio++;
            } else {
                $totalSinPrecio++;
            }

            if ($precioFiltro === 'con_precio' && !$tienePrecio) {
                continue;
            }
            if ($precioFiltro === 'sin_precio' && $tienePrecio) {
                continue;
            }

            if ($searchLower !== '') {
                $matchNombre = str_contains(mb_strtolower($item['producto'], 'UTF-8'), $searchLower)
                    || str_contains(mb_strtolower($item['categoria'], 'UTF-8'), $searchLower);
                $matchCodigo = false;
                if (!$matchNombre) {
                    foreach ($item['codigos'] as $c) {
                        if (
                            str_contains(mb_strtolower((string) $c['codigo'], 'UTF-8'), $searchLower)
                            || str_contains((string) $c['id_producto'], $searchLower)
                            || str_contains((string) $c['codigo_barra'], $searchLower)
                        ) {
                            $matchCodigo = true;
                            break;
                        }
                    }
                }
                if (!$matchNombre && !$matchCodigo) {
                    continue;
                }
            }

            $items[] = $item;
        }

        return [
            'items' => $items,
            'categorias' => $categorias,
            'proveedores' => $proveedores,
            'resumen' => [
                'total_catalogo_codigos' => $rows->count(),
                'total_unificados' => count($grouped),
                'activos' => $totalActivos,
                'inactivos' => $totalInactivos,
                'con_precio' => $totalConPrecio,
                'sin_precio' => $totalSinPrecio,
                'mostrando' => count($items),
            ],
        ];
    }
}
