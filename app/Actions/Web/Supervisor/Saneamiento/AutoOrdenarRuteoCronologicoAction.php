<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Saneamiento;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AutoOrdenarRuteoCronologicoAction
{
    /**
     * Devuelve las últimas jornadas (fechas del mismo día de semana) con visitas registradas
     * en fact_visitas (Web) y alva.visitas (App móvil) para los clientes de la ruta y día.
     *
     * @return array<string, mixed>
     */
    public function getFechasDisponibles(string $ruta, string $dia, int $limite = 10): array
    {
        $rutaClean = strtoupper(trim($ruta));
        $diaNormKey = $this->normalizarDiaKey($dia);
        $dow = $this->diaToMysqlDow($diaNormKey);

        $clientesMap = $this->cargarClientesRutaDia($rutaClean, $diaNormKey);
        if (empty($clientesMap) || $dow === 0) {
            return [
                'ruta' => $rutaClean,
                'dia' => $diaNormKey,
                'total_cartera' => count($clientesMap),
                'fechas' => [],
            ];
        }

        $cids = array_keys($clientesMap);
        $normToCid = $this->construirMapaNombreAClienteId($clientesMap);
        $desde = Carbon::now()->subDays(120)->toDateString();

        $porFecha = [];

        // 1. App móvil (mysql.visitas)
        try {
            if (Schema::connection('mysql')->hasTable('visitas')) {
                $appRows = DB::connection('mysql')->table('visitas')
                    ->whereIn('client_id', $cids)
                    ->whereNotNull('visited_at')
                    ->where('visited_at', '>=', "{$desde} 00:00:00")
                    ->whereRaw('DAYOFWEEK(visited_at) = ?', [$dow])
                    ->select([
                        DB::raw('DATE(visited_at) as fecha'),
                        'client_id',
                    ])
                    ->distinct()
                    ->get();

                foreach ($appRows as $row) {
                    $f = (string) $row->fecha;
                    $cid = (int) $row->client_id;
                    if ($f === '' || !isset($clientesMap[$cid])) {
                        continue;
                    }
                    $porFecha[$f]['app'][$cid] = true;
                    $porFecha[$f]['todos'][$cid] = true;
                }
            }
        } catch (\Throwable) {
            // Silenciar si la conexión mysql.visitas no responde
        }

        // 2. ERP Web (supervisor.fact_visitas)
        try {
            $norms = array_keys($normToCid);
            if (!empty($norms) && Schema::connection('supervisor')->hasTable('fact_visitas')) {
                foreach (array_chunk($norms, 500) as $chunkNorms) {
                    $webRows = DB::connection('supervisor')->table('fact_visitas')
                        ->whereIn(DB::raw('LOWER(TRIM(cliente_norm))'), $chunkNorms)
                        ->where('fecha_norm', '>=', $desde)
                        ->whereRaw('DAYOFWEEK(fecha_norm) = ?', [$dow])
                        ->whereNotNull('check_in')
                        ->where('check_in', '!=', '')
                        ->select([
                            DB::raw('CAST(fecha_norm AS CHAR) as fecha'),
                            DB::raw('LOWER(TRIM(cliente_norm)) as cnorm'),
                        ])
                        ->distinct()
                        ->get();

                    foreach ($webRows as $row) {
                        $f = substr((string) $row->fecha, 0, 10);
                        $cid = $normToCid[(string) $row->cnorm] ?? 0;
                        if ($f === '' || $cid <= 0) {
                            continue;
                        }
                        $porFecha[$f]['web'][$cid] = true;
                        $porFecha[$f]['todos'][$cid] = true;
                    }
                }
            }
        } catch (\Throwable) {
            // Silenciar si fact_visitas no responde
        }

        krsort($porFecha);

        $fechasLista = [];
        $idx = 0;
        foreach ($porFecha as $fecha => $data) {
            if ($idx >= $limite) {
                break;
            }
            $totalVis = count($data['todos'] ?? []);
            if ($totalVis === 0) {
                continue;
            }
            $fechasLista[] = [
                'fecha' => $fecha,
                'fecha_fmt' => date('d/m/Y', strtotime($fecha)),
                'total_visitados' => $totalVis,
                'clientes_web' => count($data['web'] ?? []),
                'clientes_app' => count($data['app'] ?? []),
                'cobertura_pct' => count($clientesMap) > 0
                    ? round(($totalVis / count($clientesMap)) * 100, 1)
                    : 0.0,
                'preseleccionada' => $idx === 0,
            ];
            $idx++;
        }

        return [
            'ruta' => $rutaClean,
            'dia' => $diaNormKey,
            'total_cartera' => count($clientesMap),
            'fechas' => $fechasLista,
        ];
    }

    /**
     * Calcula el orden cronológico usando la hora promedio de check-in de las fechas elegidas
     * (combinando fact_visitas y alva.visitas) e inserta los clientes no visitados por cercanía GPS.
     *
     * @param array<int, string> $fechas
     * @return array<string, mixed>
     */
    public function calcularOrden(string $ruta, string $dia, array $fechas): array
    {
        $rutaClean = strtoupper(trim($ruta));
        $diaNormKey = $this->normalizarDiaKey($dia);
        $fechasLimpias = array_values(array_unique(array_filter(array_map(
            fn ($f) => preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $f)) ? trim((string) $f) : null,
            $fechas
        ))));

        $clientesMap = $this->cargarClientesRutaDia($rutaClean, $diaNormKey);
        if (empty($clientesMap)) {
            return [
                'secuencia' => [],
                'resumen' => [
                    'total' => 0,
                    'por_visitas' => 0,
                    'por_cercania' => 0,
                    'sin_gps' => 0,
                    'fechas_usadas' => $fechasLimpias,
                ],
            ];
        }

        $cids = array_keys($clientesMap);
        $normToCid = $this->construirMapaNombreAClienteId($clientesMap);

        // checkinsPorClienteFecha[cid][fecha] = min_seconds_from_midnight
        $checkinsPorClienteFecha = [];

        if (!empty($fechasLimpias)) {
            // 1. App móvil (mysql.visitas)
            try {
                if (Schema::connection('mysql')->hasTable('visitas')) {
                    $appRows = DB::connection('mysql')->table('visitas')
                        ->whereIn('client_id', $cids)
                        ->whereNotNull('visited_at')
                        ->whereIn(DB::raw('DATE(visited_at)'), $fechasLimpias)
                        ->select(['client_id', 'visited_at'])
                        ->get();

                    foreach ($appRows as $row) {
                        $cid = (int) $row->client_id;
                        if (!isset($clientesMap[$cid])) {
                            continue;
                        }
                        $dt = (string) $row->visited_at;
                        $f = substr($dt, 0, 10);
                        $horaStr = substr($dt, 11, 8);
                        $segs = $this->horaASegundos($horaStr);
                        if ($segs !== null) {
                            if (!isset($checkinsPorClienteFecha[$cid][$f]) || $segs < $checkinsPorClienteFecha[$cid][$f]) {
                                $checkinsPorClienteFecha[$cid][$f] = $segs;
                            }
                        }
                    }
                }
            } catch (\Throwable) {
                // Continuar con fact_visitas
            }

            // 2. ERP Web (supervisor.fact_visitas)
            try {
                $norms = array_keys($normToCid);
                if (!empty($norms) && Schema::connection('supervisor')->hasTable('fact_visitas')) {
                    foreach (array_chunk($norms, 500) as $chunkNorms) {
                        $webRows = DB::connection('supervisor')->table('fact_visitas')
                            ->whereIn(DB::raw('LOWER(TRIM(cliente_norm))'), $chunkNorms)
                            ->whereIn('fecha_norm', $fechasLimpias)
                            ->whereNotNull('check_in')
                            ->where('check_in', '!=', '')
                            ->select([
                                DB::raw('CAST(fecha_norm AS CHAR) as fecha'),
                                DB::raw('LOWER(TRIM(cliente_norm)) as cnorm'),
                                'check_in',
                            ])
                            ->get();

                        foreach ($webRows as $row) {
                            $cid = $normToCid[(string) $row->cnorm] ?? 0;
                            if ($cid <= 0) {
                                continue;
                            }
                            $f = substr((string) $row->fecha, 0, 10);
                            $segs = $this->horaASegundos((string) $row->check_in);
                            if ($segs !== null) {
                                if (!isset($checkinsPorClienteFecha[$cid][$f]) || $segs < $checkinsPorClienteFecha[$cid][$f]) {
                                    $checkinsPorClienteFecha[$cid][$f] = $segs;
                                }
                            }
                        }
                    }
                }
            } catch (\Throwable) {
                // Continuar
            }
        }

        // 3. Separar clientes visitados vs no visitados
        $visitados = [];
        $noVisitadosConGps = [];
        $noVisitadosSinGps = [];

        foreach ($clientesMap as $cid => $cli) {
            if (!empty($checkinsPorClienteFecha[$cid])) {
                $tiempos = array_values($checkinsPorClienteFecha[$cid]);
                $promSegs = (int) round(array_sum($tiempos) / count($tiempos));
                $visitados[] = [
                    'cliente_id' => $cid,
                    'nombre' => $cli['nombre'],
                    'latitud' => $cli['latitud'],
                    'longitud' => $cli['longitud'],
                    'tiene_gps' => $cli['tiene_gps'],
                    'hora_prom_seg' => $promSegs,
                    'hora_promedio' => $this->segundosAHora($promSegs),
                    'visitas_count' => count($tiempos),
                    'origen_orden' => 'visitas',
                ];
            } elseif ($cli['tiene_gps']) {
                $noVisitadosConGps[] = [
                    'cliente_id' => $cid,
                    'nombre' => $cli['nombre'],
                    'latitud' => $cli['latitud'],
                    'longitud' => $cli['longitud'],
                    'tiene_gps' => true,
                    'hora_prom_seg' => null,
                    'hora_promedio' => null,
                    'visitas_count' => 0,
                    'origen_orden' => 'cercania_gps',
                ];
            } else {
                $noVisitadosSinGps[] = [
                    'cliente_id' => $cid,
                    'nombre' => $cli['nombre'],
                    'latitud' => 0.0,
                    'longitud' => 0.0,
                    'tiene_gps' => false,
                    'hora_prom_seg' => null,
                    'hora_promedio' => null,
                    'visitas_count' => 0,
                    'origen_orden' => 'sin_gps',
                ];
            }
        }

        // Ordenar visitados por hora promedio de check-in ascendente
        usort($visitados, fn (array $a, array $b): int => $a['hora_prom_seg'] <=> $b['hora_prom_seg']);

        $secuencia = $visitados;

        // 4. Insertar clientes no visitados con GPS junto al punto ordenado más próximo
        if (!empty($noVisitadosConGps)) {
            if (empty($secuencia)) {
                // Fallback si no hubo visitas: Nearest Neighbor geográfico puro
                usort($noVisitadosConGps, fn ($a, $b) => ($b['latitud'] <=> $a['latitud']) ?: ($a['longitud'] <=> $b['longitud']));
                $actual = array_shift($noVisitadosConGps);
                $secuencia[] = $actual;
                while (!empty($noVisitadosConGps)) {
                    $bestIdx = 0;
                    $bestDist = INF;
                    foreach ($noVisitadosConGps as $i => $cand) {
                        $d = $this->haversineKm($actual['latitud'], $actual['longitud'], $cand['latitud'], $cand['longitud']);
                        if ($d < $bestDist) {
                            $bestDist = $d;
                            $bestIdx = $i;
                        }
                    }
                    $actual = $noVisitadosConGps[$bestIdx];
                    array_splice($noVisitadosConGps, $bestIdx, 1);
                    $secuencia[] = $actual;
                }
            } else {
                foreach ($noVisitadosConGps as $pend) {
                    $nearestIdx = -1;
                    $minDist = INF;
                    foreach ($secuencia as $idx => $item) {
                        if (!$item['tiene_gps']) {
                            continue;
                        }
                        $d = $this->haversineKm($pend['latitud'], $pend['longitud'], $item['latitud'], $item['longitud']);
                        if ($d < $minDist) {
                            $minDist = $d;
                            $nearestIdx = $idx;
                        }
                    }

                    if ($nearestIdx === -1) {
                        $secuencia[] = $pend;
                    } else {
                        // Decidir si conviene insertar justo antes o justo después del vecino más cercano
                        $insertPos = $nearestIdx + 1;
                        if ($nearestIdx > 0 && $secuencia[$nearestIdx - 1]['tiene_gps']) {
                            $prev = $secuencia[$nearestIdx - 1];
                            $curr = $secuencia[$nearestIdx];
                            $costBefore = $this->haversineKm($prev['latitud'], $prev['longitud'], $pend['latitud'], $pend['longitud'])
                                + $this->haversineKm($pend['latitud'], $pend['longitud'], $curr['latitud'], $curr['longitud'])
                                - $this->haversineKm($prev['latitud'], $prev['longitud'], $curr['latitud'], $curr['longitud']);

                            $costAfter = INF;
                            if ($nearestIdx + 1 < count($secuencia) && $secuencia[$nearestIdx + 1]['tiene_gps']) {
                                $next = $secuencia[$nearestIdx + 1];
                                $costAfter = $this->haversineKm($curr['latitud'], $curr['longitud'], $pend['latitud'], $pend['longitud'])
                                    + $this->haversineKm($pend['latitud'], $pend['longitud'], $next['latitud'], $next['longitud'])
                                    - $this->haversineKm($curr['latitud'], $curr['longitud'], $next['latitud'], $next['longitud']);
                            }
                            if ($costBefore < $costAfter) {
                                $insertPos = $nearestIdx;
                            }
                        }
                        array_splice($secuencia, $insertPos, 0, [$pend]);
                    }
                }
            }
        }

        // 5. Agregar sin GPS al final (alfabético)
        usort($noVisitadosSinGps, fn ($a, $b) => strcasecmp($a['nombre'], $b['nombre']));
        foreach ($noVisitadosSinGps as $sg) {
            $secuencia[] = $sg;
        }

        // Numerar 1..N
        $resultado = [];
        $porVisitas = 0;
        $porCercania = 0;
        $sinGps = 0;

        foreach ($secuencia as $idx => $item) {
            if ($item['origen_orden'] === 'visitas') {
                $porVisitas++;
            } elseif ($item['origen_orden'] === 'cercania_gps') {
                $porCercania++;
            } else {
                $sinGps++;
            }
            $resultado[] = [
                'cliente_id' => $item['cliente_id'],
                'orden_visita' => $idx + 1,
                'origen_orden' => $item['origen_orden'],
                'hora_promedio' => $item['hora_promedio'],
                'visitas_count' => $item['visitas_count'],
            ];
        }

        return [
            'secuencia' => $resultado,
            'resumen' => [
                'total' => count($resultado),
                'por_visitas' => $porVisitas,
                'por_cercania' => $porCercania,
                'sin_gps' => $sinGps,
                'fechas_usadas' => $fechasLimpias,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function cargarClientesRutaDia(string $rutaClean, string $diaNormKey): array
    {
        $diaVariantes = $this->variantesDia($diaNormKey);
        if ($rutaClean === '' || empty($diaVariantes)) {
            return [];
        }

        $rows = DB::connection('supervisor')->table('pan_ruteo as p')
            ->whereRaw('TRIM(UPPER(p.ruta)) = ?', [$rutaClean])
            ->where(function ($q) use ($diaVariantes) {
                $q->whereIn(DB::raw('TRIM(UPPER(p.dia_norm))'), $diaVariantes)
                  ->orWhereIn(DB::raw('TRIM(UPPER(p.dia))'), $diaVariantes);
            })
            ->where(function ($w) {
                $w->whereRaw("LOWER(TRIM(p.estado)) = 'activo'")
                  ->orWhereNull('p.estado')
                  ->orWhereRaw("p.estado = ''");
            })
            ->select([
                'p.cliente_id',
                DB::raw("COALESCE(NULLIF(TRIM(p.cliente), ''), 'Sin Nombre') as cliente"),
                DB::raw("LOWER(TRIM(COALESCE(NULLIF(p.cliente_norm, ''), p.cliente, ''))) as cliente_norm"),
                'p.latitud',
                'p.longitud',
            ])
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $cid = (int) $row->cliente_id;
            if ($cid <= 0 || isset($map[$cid])) {
                continue;
            }
            $lat = $row->latitud !== null ? (float) $row->latitud : 0.0;
            $lng = $row->longitud !== null ? (float) $row->longitud : 0.0;
            $map[$cid] = [
                'cliente_id' => $cid,
                'nombre' => (string) $row->cliente,
                'cliente_norm' => (string) $row->cliente_norm,
                'latitud' => $lat,
                'longitud' => $lng,
                'tiene_gps' => ($lat !== 0.0 && $lng !== 0.0),
            ];
        }

        return $map;
    }

    /**
     * @param array<int, array<string, mixed>> $clientesMap
     * @return array<string, int>
     */
    private function construirMapaNombreAClienteId(array $clientesMap): array
    {
        $map = [];
        foreach ($clientesMap as $cid => $cli) {
            $n1 = strtolower(trim((string) ($cli['cliente_norm'] ?? '')));
            $n2 = strtolower(trim((string) ($cli['nombre'] ?? '')));
            if ($n1 !== '' && !isset($map[$n1])) {
                $map[$n1] = $cid;
            }
            if ($n2 !== '' && !isset($map[$n2])) {
                $map[$n2] = $cid;
            }
        }
        return $map;
    }

    private function horaASegundos(string $horaStr): ?int
    {
        $clean = trim($horaStr);
        if ($clean === '') {
            return null;
        }
        if (preg_match('/(\d{1,2}):(\d{2})(?::(\d{2}))?/', $clean, $m)) {
            $h = (int) $m[1];
            $min = (int) $m[2];
            $s = isset($m[3]) ? (int) $m[3] : 0;
            if ($h >= 5 && $h <= 23 && $min <= 59 && $s <= 59) {
                return ($h * 3600) + ($min * 60) + $s;
            }
        }
        return null;
    }

    private function segundosAHora(int $segs): string
    {
        $h = intdiv($segs, 3600);
        $m = intdiv($segs % 3600, 60);
        return sprintf('%02d:%02d', $h, $m);
    }

    private function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function normalizarDiaKey(string $dia): string
    {
        $clean = str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'Á', 'É', 'Í', 'Ó', 'Ú'],
            ['a', 'e', 'i', 'o', 'u', 'A', 'E', 'I', 'O', 'U'],
            trim($dia)
        );
        return strtoupper($clean);
    }

    private function diaToMysqlDow(string $diaKey): int
    {
        return match ($diaKey) {
            'DOMINGO' => 1,
            'LUNES' => 2,
            'MARTES' => 3,
            'MIERCOLES' => 4,
            'JUEVES' => 5,
            'VIERNES' => 6,
            'SABADO' => 7,
            default => 0,
        };
    }

    /**
     * @return array<int, string>
     */
    private function variantesDia(string $diaKey): array
    {
        $vars = [$diaKey];
        if ($diaKey === 'MIERCOLES') {
            $vars[] = 'MIÉRCOLES';
        } elseif ($diaKey === 'SABADO') {
            $vars[] = 'SÁBADO';
        }
        return array_values(array_unique($vars));
    }
}
