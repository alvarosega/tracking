<?php

declare(strict_types=1);

namespace App\Actions\Api\Visitas;

use App\Models\VisitEvidence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GetUltimasVisitasClienteAction
{
    /**
     * Retorna el estado de las últimas N visitas de un cliente combinando
     * los registros de la app móvil (mysql.visitas) y del ERP (supervisor.fact_visitas).
     *
     * @return array{
     *   status: string,
     *   cliente_id: int,
     *   cliente: string,
     *   ruta: string|null,
     *   total: int,
     *   limit: int,
     *   visitas: array<int, array<string, mixed>>
     * }
     */
    public function execute(int $clienteId, int $limit = 4): array
    {
        $limit = max(1, min(20, $limit));
        $fetchLimit = max($limit * 3, 12);

        // 1. Resolver datos base del cliente desde pan_ruteo (para cruzar con fact_visitas)
        $clienteRow = DB::connection('supervisor')
            ->table('pan_ruteo')
            ->where('cliente_id', $clienteId)
            ->select(['cliente', 'cliente_norm', 'ruta'])
            ->first();

        $clienteNombre = $clienteRow && !empty($clienteRow->cliente)
            ? trim((string) $clienteRow->cliente)
            : '';
        $clienteNorm = $clienteRow && !empty($clienteRow->cliente_norm)
            ? trim((string) $clienteRow->cliente_norm)
            : '';
        $rutaCliente = $clienteRow && !empty($clienteRow->ruta)
            ? strtoupper(trim((string) $clienteRow->ruta))
            : null;

        if ($clienteNombre === '') {
            try {
                $fallbackNombre = DB::connection('supervisor')
                    ->table('fact_ventas')
                    ->where('cliente_id', $clienteId)
                    ->value('cliente');
                if (!empty($fallbackNombre)) {
                    $clienteNombre = trim((string) $fallbackNombre);
                }
            } catch (\Throwable $e) {
                Log::warning("GetUltimasVisitasClienteAction fallback fact_ventas ({$clienteId}): " . $e->getMessage());
            }
        }

        // 2. Consultar visitas registradas desde App móvil (mysql.visitas)
        $appVisitas = [];
        try {
            $rowsApp = DB::connection('mysql')
                ->table('visitas as v')
                ->leftJoin('users as u', 'v.user_id', '=', 'u.id')
                ->where('v.client_id', $clienteId)
                ->select([
                    'v.id',
                    'v.route',
                    'v.status',
                    'v.comments',
                    'v.visited_at',
                    'u.username as vendedor',
                ])
                ->orderByDesc('v.visited_at')
                ->limit($fetchLimit)
                ->get();

            $visitIds = $rowsApp->pluck('id')->map(fn ($id) => (int) $id)->all();
            $evidencesByVisit = !empty($visitIds)
                ? VisitEvidence::query()
                    ->whereIn('visit_id', $visitIds)
                    ->whereNotNull('photo_path')
                    ->where('photo_path', '!=', '')
                    ->orderBy('captured_at')
                    ->orderBy('id')
                    ->get()
                    ->groupBy('visit_id')
                : collect();

            foreach ($rowsApp as $r) {
                $visitedAtStr = trim((string) ($r->visited_at ?? ''));
                $ts = $visitedAtStr !== '' ? strtotime($visitedAtStr) : false;
                $fecha = $ts !== false ? date('Y-m-d', $ts) : substr($visitedAtStr, 0, 10);
                $hora = $ts !== false ? date('H:i', $ts) : '00:00';
                $fechaHora = $ts !== false ? date('Y-m-d H:i:s', $ts) : ($fecha . ' 00:00:00');

                $statusRaw = trim((string) ($r->status ?? ''));
                $commentsRaw = trim((string) ($r->comments ?? ''));
                $evList = ($evidencesByVisit->get((int) $r->id) ?? collect())
                    ->map(static function (VisitEvidence $ev): array {
                        $arr = $ev->toApiArray();
                        return [
                            'id' => $arr['id'],
                            'activity_type' => $arr['activity_type'],
                            'photo_url' => $arr['photo_url'],
                            'captured_at' => $arr['captured_at'],
                            'audit_status' => $arr['audit_status'],
                        ];
                    })
                    ->values()
                    ->all();

                $appVisitas[] = [
                    'fecha' => $fecha,
                    'hora' => $hora,
                    'fecha_hora' => $fechaHora,
                    'estado' => $statusRaw !== '' ? $statusRaw : 'Visitado',
                    'motivo' => null,
                    'comentario' => $commentsRaw !== '' ? $commentsRaw : null,
                    'monto' => 0.0,
                    'vendedor' => trim((string) ($r->vendedor ?? '')) ?: null,
                    'ruta' => trim((string) ($r->route ?? '')) ?: $rutaCliente,
                    'evidences' => $evList,
                    'origen' => 'APP',
                ];
            }
        } catch (\Throwable $e) {
            Log::warning("GetUltimasVisitasClienteAction mysql.visitas ({$clienteId}): " . $e->getMessage());
        }

        // 3. Consultar visitas registradas en ERP (supervisor.fact_visitas)
        $erpVisitas = [];
        $nombresBusqueda = array_values(array_unique(array_filter([
            mb_strtolower($clienteNombre, 'UTF-8'),
            mb_strtolower($clienteNorm, 'UTF-8'),
        ])));

        if (!empty($nombresBusqueda)) {
            try {
                $rowsErp = DB::connection('supervisor')
                    ->table('fact_visitas as fv')
                    ->where(function ($q) use ($nombresBusqueda): void {
                        foreach ($nombresBusqueda as $idx => $nomLower) {
                            if ($idx === 0) {
                                $q->whereRaw('LOWER(TRIM(fv.cliente_norm)) = ?', [$nomLower])
                                  ->orWhereRaw('LOWER(TRIM(fv.cliente)) = ?', [$nomLower]);
                            } else {
                                $q->orWhereRaw('LOWER(TRIM(fv.cliente_norm)) = ?', [$nomLower])
                                  ->orWhereRaw('LOWER(TRIM(fv.cliente)) = ?', [$nomLower]);
                            }
                        }
                    })
                    ->select([
                        'fv.fecha_norm',
                        'fv.tipo',
                        'fv.motivo',
                        'fv.check_in',
                        'fv.monto',
                        'fv.empleado',
                    ])
                    ->orderByDesc('fv.fecha_norm')
                    ->orderByDesc('fv.check_in')
                    ->limit($fetchLimit)
                    ->get();

                foreach ($rowsErp as $r) {
                    $fecha = substr(trim((string) ($r->fecha_norm ?? '')), 0, 10);
                    if ($fecha === '') {
                        continue;
                    }

                    $checkInRaw = trim((string) ($r->check_in ?? ''));
                    if (strlen($checkInRaw) === 5) {
                        $checkInRaw .= ':00';
                    }
                    $horaValida = ($checkInRaw !== '' && $checkInRaw !== '00:00:00');
                    $hora = $horaValida ? substr($checkInRaw, 0, 5) : '00:00';
                    $fechaHora = $fecha . ' ' . ($horaValida ? substr($checkInRaw, 0, 8) : '00:00:00');

                    $tipoRaw = trim((string) ($r->tipo ?? ''));
                    $motivoRaw = trim((string) ($r->motivo ?? ''));
                    $monto = round((float) ($r->monto ?? 0.0), 2);

                    $estado = $this->resolverEstadoErp($tipoRaw, $motivoRaw, $monto);

                    $erpVisitas[] = [
                        'fecha' => $fecha,
                        'hora' => $hora,
                        'fecha_hora' => $fechaHora,
                        'estado' => $estado,
                        'motivo' => $motivoRaw !== '' ? $motivoRaw : null,
                        'comentario' => null,
                        'monto' => $monto,
                        'vendedor' => trim((string) ($r->empleado ?? '')) ?: null,
                        'ruta' => $rutaCliente,
                        'evidences' => [],
                        'origen' => 'ERP',
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning("GetUltimasVisitasClienteAction fact_visitas ({$clienteId}): " . $e->getMessage());
            }
        }

        // 4. Combinar APP + ERP unificando coincidencias del mismo día para no duplicar la misma visita
        $combinadas = $this->combinarVisitas($appVisitas, $erpVisitas);

        usort($combinadas, static function (array $a, array $b): int {
            return strcmp((string) $b['fecha_hora'], (string) $a['fecha_hora']);
        });

        $ultimas = array_slice($combinadas, 0, $limit);

        return [
            'status' => 'success',
            'cliente_id' => $clienteId,
            'cliente' => $clienteNombre !== '' ? $clienteNombre : "Cliente #{$clienteId}",
            'ruta' => $rutaCliente,
            'total' => count($ultimas),
            'limit' => $limit,
            'visitas' => $ultimas,
        ];
    }

    /**
     * Combina visitas de App y ERP. Si ambas fuentes tienen registro el mismo día,
     * fusiona la información (estado/motivo/monto del ERP + foto/comentario de la App).
     *
     * @param array<int, array<string, mixed>> $appVisitas
     * @param array<int, array<string, mixed>> $erpVisitas
     * @return array<int, array<string, mixed>>
     */
    private function combinarVisitas(array $appVisitas, array $erpVisitas): array
    {
        $resultado = [];
        $appUsadas = [];

        foreach ($erpVisitas as $erp) {
            $fechaErp = (string) $erp['fecha'];
            $matchIdx = null;

            foreach ($appVisitas as $idx => $app) {
                if (!isset($appUsadas[$idx]) && (string) $app['fecha'] === $fechaErp) {
                    $matchIdx = $idx;
                    break;
                }
            }

            if ($matchIdx !== null) {
                $app = $appVisitas[$matchIdx];
                $appUsadas[$matchIdx] = true;

                $erp['comentario'] = $app['comentario'];
                $erp['evidences'] = $app['evidences'] ?? [];
                if (empty($erp['ruta']) && !empty($app['ruta'])) {
                    $erp['ruta'] = $app['ruta'];
                }
                if ($erp['hora'] === '00:00' && $app['hora'] !== '00:00') {
                    $erp['hora'] = $app['hora'];
                    $erp['fecha_hora'] = $app['fecha_hora'];
                }
                $erp['origen'] = 'AMBOS';
            }

            $resultado[] = $erp;
        }

        foreach ($appVisitas as $idx => $app) {
            if (!isset($appUsadas[$idx])) {
                $resultado[] = $app;
            }
        }

        return $resultado;
    }

    private function resolverEstadoErp(string $tipo, string $motivo, float $monto): string
    {
        if ($monto > 0.0) {
            return $tipo !== '' ? $tipo : 'Preventa';
        }

        if ($motivo !== '') {
            return $motivo;
        }

        if ($tipo !== '') {
            return $tipo;
        }

        return 'Visitado';
    }

    private function resolvePhotoUrl(string $rawPath, string $storageBase): ?string
    {
        $clean = ltrim(str_replace('\\', '/', trim($rawPath)), '/');
        if ($clean === '') {
            return null;
        }

        if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://')) {
            return $clean;
        }

        if (str_starts_with($clean, 'storage/')) {
            $clean = substr($clean, 8);
        }

        return "{$storageBase}/{$clean}";
    }
}
