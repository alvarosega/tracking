<?php

declare(strict_types=1);

namespace App\Actions\Api\Innovaciones;

use App\Models\Innovacion;
use Carbon\Carbon;

class GetInnovacionesApiAction
{
    /**
     * Devuelve las innovaciones activas y vigentes para todos los vendedores en Android,
     * enriquecidas en vivo desde dim_productos y dim_productos_precios por producto_norm,
     * junto con su galería de múltiples fotografías (1:N).
     *
     * @return array{
     *   status: string,
     *   mes_actual: string,
     *   total: int,
     *   data: array<int, array<string, mixed>>
     * }
     */
    public function execute(?string $mesCampana = null): array
    {
        Innovacion::ensureTablesExist();

        $nowBolivia = Carbon::now('America/La_Paz');
        $hoy = $nowBolivia->toDateString();
        $mesActual = $nowBolivia->format('Y-m');

        $query = Innovacion::with('fotos')
            ->where('is_active', true)
            ->where(function ($q) use ($hoy): void {
                $q->whereNull('fecha_inicio')->orWhere('fecha_inicio', '<=', $hoy);
            })
            ->where(function ($q) use ($hoy): void {
                $q->whereNull('fecha_fin')->orWhere('fecha_fin', '>=', $hoy);
            });

        if ($mesCampana !== null && preg_match('/^\d{4}-\d{2}$/', trim($mesCampana))) {
            $query->where('mes_campana', trim($mesCampana));
        }

        $records = $query
            ->orderByDesc('destacado')
            ->orderBy('orden', 'asc')
            ->orderByDesc('id')
            ->get();

        $norms = $records->pluck('producto_norm')->filter()->values()->all();
        $catalogoMap = Innovacion::fetchCatalogoEnriquecido($norms);

        $items = $records
            ->map(static fn (Innovacion $item): array => $item->toApiArray(
                $item->producto_norm ? ($catalogoMap[$item->producto_norm] ?? null) : null
            ))
            ->values()
            ->all();

        return [
            'status' => 'success',
            'mes_actual' => $mesActual,
            'total' => count($items),
            'data' => $items,
        ];
    }
}
