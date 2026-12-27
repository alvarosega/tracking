<?php

declare(strict_types=1);

namespace App\Actions\Api\Ediciones;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class GetHistorialEdicionesAction
{
    /**
     * Devuelve el historial de ediciones registradas por el vendedor autenticado.
     *
     * @return array{
     *     total: int,
     *     filtros: array<string, mixed>,
     *     data: array<int, array<string, mixed>>
     * }
     */
    public function execute(
        User $user,
        ?string $fechaDesdeParam = null,
        ?string $fechaHastaParam = null,
        ?int $diasParam = null,
        ?string $estadoParam = null,
        ?string $searchParam = null
    ): array {
        $now = Carbon::now('America/La_Paz');

        $fechaDesde = !empty($fechaDesdeParam) ? $this->parseDateTime($fechaDesdeParam, false) : null;
        $fechaHasta = !empty($fechaHastaParam) ? $this->parseDateTime($fechaHastaParam, true) : null;

        if (!$fechaDesde && !$fechaHasta) {
            $dias = ($diasParam !== null && $diasParam > 0) ? $diasParam : 30;
            $fechaDesde = $now->copy()->subDays($dias)->startOfDay()->format('Y-m-d H:i:s');
            $fechaHasta = $now->copy()->endOfDay()->format('Y-m-d H:i:s');
        } elseif ($fechaDesde && !$fechaHasta) {
            $fechaHasta = $now->copy()->endOfDay()->format('Y-m-d H:i:s');
        } elseif (!$fechaDesde && $fechaHasta) {
            $fechaDesde = Carbon::parse($fechaHasta)->subDays(30)->startOfDay()->format('Y-m-d H:i:s');
        }

        $query = DB::connection('supervisor')->table('saneamiento_base as sb')
            ->select([
                'sb.id',
                'sb.cliente_id',
                'sb.route',
                'sb.cliente',
                'sb.tipo_negocio',
                'sb.celular',
                'sb.direccion',
                'sb.referencia',
                'sb.latitude',
                'sb.longitude',
                'sb.photo_path',
                'sb.estado_revision',
                'sb.revisado_at',
                'sb.created_at',
            ])
            ->where('sb.user_id', $user->id)
            ->where('sb.tipo_registro', 'EDICION');

        if ($fechaDesde) {
            $query->where('sb.created_at', '>=', $fechaDesde);
        }
        if ($fechaHasta) {
            $query->where('sb.created_at', '<=', $fechaHasta);
        }
        if ($estadoParam && trim($estadoParam) !== '' && strtoupper(trim($estadoParam)) !== 'TODOS') {
            $query->where('sb.estado_revision', strtoupper(trim($estadoParam)));
        }
        if ($searchParam && trim($searchParam) !== '') {
            $term = '%' . trim($searchParam) . '%';
            $query->where(function ($q) use ($term): void {
                $q->where('sb.cliente', 'LIKE', $term)
                  ->orWhere('sb.direccion', 'LIKE', $term)
                  ->orWhere('sb.cliente_id', 'LIKE', $term);
            });
        }

        $records = $query->orderBy('sb.created_at', 'desc')->get();

        $items = $records->map(static function ($row): array {
            $photoUrl = null;
            if (!empty($row->photo_path)) {
                $photoUrl = str_starts_with((string) $row->photo_path, 'http')
                    ? (string) $row->photo_path
                    : url(Storage::url((string) $row->photo_path));
            }

            $createdAtStr = (string) $row->created_at;

            return [
                'id' => (int) $row->id,
                'cliente_id' => $row->cliente_id ? (int) $row->cliente_id : null,
                'ruta' => (string) ($row->route ?? ''),
                'cliente' => (string) ($row->cliente ?? ''),
                'tipo_negocio' => $row->tipo_negocio ?: null,
                'celular' => $row->celular ?: null,
                'direccion' => $row->direccion ?: null,
                'referencia' => $row->referencia ?: null,
                'latitud' => $row->latitude !== null ? (float) $row->latitude : null,
                'longitud' => $row->longitude !== null ? (float) $row->longitude : null,
                'photo_url' => $photoUrl,
                'estado_revision' => (string) ($row->estado_revision ?? 'PENDIENTE'),
                'revisado_at' => $row->revisado_at ? (string) $row->revisado_at : null,
                'fecha' => !empty($createdAtStr) ? substr($createdAtStr, 0, 10) : null,
                'hora' => strlen($createdAtStr) >= 19 ? substr($createdAtStr, 11, 8) : null,
                'created_at' => $createdAtStr,
            ];
        })->values()->all();

        return [
            'total' => count($items),
            'filtros' => [
                'fecha_desde' => $fechaDesde,
                'fecha_hasta' => $fechaHasta,
                'estado_revision' => $estadoParam ? strtoupper(trim($estadoParam)) : 'TODOS',
                'search' => $searchParam ? trim($searchParam) : null,
            ],
            'data' => $items,
        ];
    }

    private function parseDateTime(string $raw, bool $endOfDay): ?string
    {
        try {
            $clean = trim($raw);
            if ($clean === '') {
                return null;
            }
            $c = Carbon::parse($clean, 'America/La_Paz');
            if (strlen($clean) <= 10) {
                $c = $endOfDay ? $c->endOfDay() : $c->startOfDay();
            }
            return $c->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }
}
