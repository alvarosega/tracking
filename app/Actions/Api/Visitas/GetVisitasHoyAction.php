<?php

declare(strict_types=1);

namespace App\Actions\Api\Visitas;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GetVisitasHoyAction
{
    /**
     * Retorna únicamente los clientes visitados o con preventa en el día actual (combinando App + ERP)
     * para pintar el estado de los pines en el mapa de Android con consumo mínimo de datos.
     *
     * Reglas de color/estado:
     * - es_preventa = true  -> Existe en supervisor.fact_preventas hoy (o status = PREVENTA) -> Color Preventa.
     * - es_preventa = false -> Visitado hoy en mysql.visitas o supervisor.fact_visitas con otro estado / sin preventa -> Color Rojo.
     *
     * @return array<int, array{cliente_id: int, estado: string, es_preventa: bool}>
     */
    public function execute(User $user, ?string $fechaParam = null): array
    {
        $rutaUsuario = trim((string) ($user->ruta ?: $user->username));
        if ($rutaUsuario === '') {
            return [];
        }

        $cleanRuta = strtoupper(trim((string) preg_replace('/\s+/', ' ', $rutaUsuario)));
        $fechaHoy = ($fechaParam !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($fechaParam)))
            ? trim($fechaParam)
            : Carbon::now('America/La_Paz')->toDateString();

        /** @var array<int, array{cliente_id: int, estado: string, es_preventa: bool}> $estadosPorCliente */
        $estadosPorCliente = [];

        // 1. Visitas registradas desde la App móvil hoy (mysql.visitas)
        try {
            $rowsApp = DB::connection('mysql')
                ->table('visitas')
                ->where(function ($q) use ($fechaHoy): void {
                    $q->whereDate('visited_at', $fechaHoy)
                      ->orWhere(function ($sub) use ($fechaHoy): void {
                          $sub->whereNull('visited_at')
                              ->whereDate('created_at', $fechaHoy);
                      });
                })
                ->where(function ($q) use ($user, $cleanRuta): void {
                    $q->where('user_id', $user->id)
                      ->orWhereRaw("TRIM(UPPER(COALESCE(route, ''))) = ?", [$cleanRuta]);
                })
                ->whereNotNull('client_id')
                ->where('client_id', '>', 0)
                ->orderByDesc('visited_at')
                ->get(['client_id', 'status']);

            foreach ($rowsApp as $row) {
                $cid = (int) $row->client_id;
                $statusClean = trim((string) ($row->status ?? ''));
                $esPreventa = (strtoupper($statusClean) === 'PREVENTA');

                if (!isset($estadosPorCliente[$cid]) || ($esPreventa && !$estadosPorCliente[$cid]['es_preventa'])) {
                    $estadosPorCliente[$cid] = [
                        'cliente_id' => $cid,
                        'estado' => $esPreventa ? 'PREVENTA' : ($statusClean !== '' ? $statusClean : 'VISITADO'),
                        'es_preventa' => $esPreventa,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning("GetVisitasHoyAction mysql.visitas ({$cleanRuta}): " . $e->getMessage());
        }

        // 2. Visitas del ERP hoy (supervisor.fact_visitas) cruzadas contra pan_ruteo de la ruta
        try {
            $clientesRuta = DB::connection('supervisor')
                ->table('pan_ruteo')
                ->whereRaw('TRIM(UPPER(ruta)) = ?', [$cleanRuta])
                ->where('cliente_id', '>', 0)
                ->select(['cliente_id', 'cliente', 'cliente_norm'])
                ->get();

            $nombreToId = [];
            foreach ($clientesRuta as $cr) {
                $cid = (int) $cr->cliente_id;
                $n1 = mb_strtolower(trim((string) ($cr->cliente ?? '')), 'UTF-8');
                $n2 = mb_strtolower(trim((string) ($cr->cliente_norm ?? '')), 'UTF-8');
                if ($n1 !== '') {
                    $nombreToId[$n1] = $cid;
                }
                if ($n2 !== '') {
                    $nombreToId[$n2] = $cid;
                }
            }

            if (!empty($nombreToId)) {
                $rowsErpVis = DB::connection('supervisor')
                    ->table('fact_visitas')
                    ->whereDate('fecha_norm', $fechaHoy)
                    ->select(['cliente', 'cliente_norm', 'tipo', 'motivo', 'monto'])
                    ->get();

                foreach ($rowsErpVis as $rv) {
                    $k1 = mb_strtolower(trim((string) ($rv->cliente_norm ?? '')), 'UTF-8');
                    $k2 = mb_strtolower(trim((string) ($rv->cliente ?? '')), 'UTF-8');
                    $cid = $nombreToId[$k1] ?? $nombreToId[$k2] ?? null;
                    if ($cid === null) {
                        continue;
                    }

                    $tipo = trim((string) ($rv->tipo ?? ''));
                    $motivo = trim((string) ($rv->motivo ?? ''));
                    $monto = (float) ($rv->monto ?? 0.0);
                    $esPreventa = ($monto > 0.0) || (strtoupper($tipo) === 'PREVENTA');

                    if (!isset($estadosPorCliente[$cid]) || ($esPreventa && !$estadosPorCliente[$cid]['es_preventa'])) {
                        $estadosPorCliente[$cid] = [
                            'cliente_id' => $cid,
                            'estado' => $esPreventa ? 'PREVENTA' : ($motivo !== '' ? $motivo : ($tipo !== '' ? $tipo : 'VISITADO')),
                            'es_preventa' => $esPreventa,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning("GetVisitasHoyAction fact_visitas ({$cleanRuta}): " . $e->getMessage());
        }

        // 3. Preventas del ERP hoy (supervisor.fact_preventas) — máxima prioridad (siempre marca es_preventa = true)
        try {
            $clientesConPreventa = DB::connection('supervisor')
                ->table('fact_preventas')
                ->whereDate('fecha_norm', $fechaHoy)
                ->whereRaw('TRIM(UPPER(ruta)) = ?', [$cleanRuta])
                ->where('cliente_id', '>', 0)
                ->where(function ($q): void {
                    $q->where('monto_final', '>', 0)
                      ->orWhere('cantidad', '>', 0);
                })
                ->distinct()
                ->pluck('cliente_id');

            foreach ($clientesConPreventa as $cidRaw) {
                $cid = (int) $cidRaw;
                if ($cid > 0) {
                    $estadosPorCliente[$cid] = [
                        'cliente_id' => $cid,
                        'estado' => 'PREVENTA',
                        'es_preventa' => true,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning("GetVisitasHoyAction fact_preventas ({$cleanRuta}): " . $e->getMessage());
        }

        ksort($estadosPorCliente);

        return array_values($estadosPorCliente);
    }
}
