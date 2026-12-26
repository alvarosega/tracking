<?php

declare(strict_types=1);

namespace App\Actions\Api\Visitas;

use App\Models\RouteVisitDay;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GetVisitasClientesAction
{
    private const DIAS_MAP = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    private const DIAS_ORDEN = [
        'LUNES' => [1, 'Lunes'],
        'MARTES' => [2, 'Martes'],
        'MIERCOLES' => [3, 'Miércoles'],
        'JUEVES' => [4, 'Jueves'],
        'VIERNES' => [5, 'Viernes'],
        'SABADO' => [6, 'Sábado'],
        'DOMINGO' => [7, 'Domingo'],
    ];

    /**
     * Listado ultraligero de clientes de la ruta con su estado de visita del día.
     * Sin cálculos pesados de avance comercial ni auditoría de saneamiento.
     *
     * @return array<int, array<string, mixed>>
     */
    public function execute(User $user, ?string $diaParam = null): array
    {
        $rutaUsuario = trim((string) ($user->ruta ?: $user->username));
        if ($rutaUsuario === '') {
            return [];
        }

        $cleanRuta = strtoupper(trim((string) preg_replace('/\s+/', ' ', $rutaUsuario)));

        $nowBolivia = Carbon::now('America/La_Paz');
        $dayOfWeekIso = (int) $nowBolivia->dayOfWeekIso;
        $diaActual = self::DIAS_MAP[$dayOfWeekIso] ?? 'Lunes';
        $todayBolivia = $nowBolivia->toDateString();

        if (!empty($diaParam)) {
            $diaNormParam = $this->normalizarDia($diaParam);
            foreach (self::DIAS_MAP as $iso => $nombre) {
                if ($this->normalizarDia($nombre) === $diaNormParam) {
                    $dayOfWeekIso = $iso;
                    $diaActual = $nombre;
                    break;
                }
            }
        }

        $diasHabilitados = $this->resolverDiasHabilitados($cleanRuta, $dayOfWeekIso, $diaActual);
        $diasHabilitadosNorm = [];
        foreach ($diasHabilitados as $d) {
            foreach ($this->extraerDiasNormalizados((string) $d) as $dn) {
                $diasHabilitadosNorm[$dn] = true;
            }
        }

        // Visitas realizadas hoy por este usuario/ruta
        $visitasHoy = [];
        try {
            $rowsVis = DB::connection('mysql')
                ->table('visitas')
                ->whereDate('visited_at', $todayBolivia)
                ->where(function ($q) use ($user, $rutaUsuario): void {
                    $q->where('user_id', $user->id)
                      ->orWhere('route', $rutaUsuario);
                })
                ->whereNotNull('client_id')
                ->orderByDesc('visited_at')
                ->get(['client_id', 'status']);

            foreach ($rowsVis as $rv) {
                $cid = (int) $rv->client_id;
                if (!isset($visitasHoy[$cid])) {
                    $visitasHoy[$cid] = (string) ($rv->status ?: 'VISITADO');
                }
            }
        } catch (\Throwable $e) {
            Log::warning('GetVisitasClientesAction visitas query: ' . $e->getMessage());
        }

        // Clientes activos de la ruta en pan_ruteo (solo columnas esenciales)
        $rows = DB::connection('supervisor')
            ->table('pan_ruteo')
            ->whereRaw('TRIM(UPPER(ruta)) = ?', [$cleanRuta])
            ->where(function ($q): void {
                $q->whereNull('estado')
                  ->orWhere('estado', '')
                  ->orWhereRaw("UPPER(TRIM(estado)) NOT IN ('INACTIVO', 'INACTIVA', 'BAJA', 'ELIMINADO')");
            })
            ->where('cliente_id', '>', 0)
            ->select(['cliente_id', 'cliente', 'cliente_norm', 'ruta', 'dia', 'dia_norm'])
            ->orderBy('cliente_id', 'asc')
            ->get();

        $clientesMap = [];
        foreach ($rows as $row) {
            $cid = (int) $row->cliente_id;
            if (!isset($clientesMap[$cid])) {
                $nombre = trim((string) ($row->cliente ?: ($row->cliente_norm ?: "Cliente #{$cid}")));
                $clientesMap[$cid] = [
                    'cliente_id' => $cid,
                    'nombre' => $nombre,
                    'ruta' => trim((string) ($row->ruta ?: $rutaUsuario)),
                    'dias_set' => [],
                ];
            }

            $rawDia = trim((string) ($row->dia_norm ?: $row->dia ?: ''));
            foreach ($this->extraerDiasNormalizados($rawDia) as $dn) {
                $clientesMap[$cid]['dias_set'][$dn] = true;
            }
        }

        $resultado = [];
        foreach ($clientesMap as $cid => $info) {
            $diasNorm = array_keys($info['dias_set']);
            $diasFormateados = $this->formatearDiasOrdenados($diasNorm);

            $esHoy = false;
            foreach ($diasNorm as $dn) {
                if (isset($diasHabilitadosNorm[$dn])) {
                    $esHoy = true;
                    break;
                }
            }

            $isVisited = isset($visitasHoy[$cid]);

            $resultado[] = [
                'cliente_id' => $cid,
                'nombre' => $info['nombre'],
                'ruta' => $info['ruta'],
                'dia' => $diasFormateados[0] ?? '',
                'dias_visita' => $diasFormateados,
                'doble_visita' => count($diasFormateados) >= 2,
                'status' => $esHoy ? 'visited' : 'unvisited',
                'is_visited' => $isVisited,
                'visita_estado' => $isVisited ? $visitasHoy[$cid] : 'PENDIENTE',
            ];
        }

        return $resultado;
    }

    /**
     * @return array<int, string>
     */
    protected function resolverDiasHabilitados(string $cleanRuta, int $dayOfWeekIso, string $diaActual): array
    {
        try {
            $config = RouteVisitDay::query()
                ->whereRaw('TRIM(UPPER(route)) = ?', [$cleanRuta])
                ->where('day_of_week', $dayOfWeekIso)
                ->where('is_active', true)
                ->first();

            if ($config && !empty($config->dias_visita) && is_array($config->dias_visita)) {
                $filtrados = array_values(array_filter(
                    $config->dias_visita,
                    static fn ($d): bool => !empty(trim((string) $d))
                ));
                if (!empty($filtrados)) {
                    return $filtrados;
                }
            }
        } catch (\Throwable $e) {
            Log::warning("GetVisitasClientesAction route_visit_days ({$cleanRuta}): " . $e->getMessage());
        }

        return [$diaActual];
    }

    /**
     * @return array<int, string>
     */
    protected function extraerDiasNormalizados(string $raw): array
    {
        if ($raw === '') {
            return [];
        }

        $partes = preg_split('/\s*(?:,|\/|-|;|\by\b)\s*/iu', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $dias = [];

        foreach ($partes as $parte) {
            $norm = $this->normalizarDia($parte);
            if (isset(self::DIAS_ORDEN[$norm])) {
                $dias[$norm] = true;
            }
        }

        return array_keys($dias);
    }

    /**
     * @param array<int, string> $diasNorm
     * @return array<int, string>
     */
    protected function formatearDiasOrdenados(array $diasNorm): array
    {
        $ordenados = [];
        foreach ($diasNorm as $d) {
            if (isset(self::DIAS_ORDEN[$d])) {
                [$idx, $label] = self::DIAS_ORDEN[$d];
                $ordenados[$idx] = $label;
            }
        }
        ksort($ordenados);

        return array_values($ordenados);
    }

    protected function normalizarDia(string $dia): string
    {
        return strtoupper(str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'Á', 'É', 'Í', 'Ó', 'Ú'],
            ['A', 'E', 'I', 'O', 'U', 'A', 'E', 'I', 'O', 'U'],
            trim($dia)
        ));
    }
}
