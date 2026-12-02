<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Saneamiento;

use App\Models\Supervisor\FronteraDia;
use App\Models\Supervisor\FronteraRuta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GetRuteoCronologicoDataAction
{
    /**
     * Obtiene los clientes activos de una ruta y día en pan_ruteo cruzados con
     * el orden de visita guardado en pan_ruteo_cronologico.
     *
     * @return array<string, mixed>
     */
    public function execute(string $ruta, string $dia): array
    {
        $rutaClean = strtoupper(trim($ruta));
        $diaNormKey = $this->normalizarDiaKey($dia);
        $diaVariantes = $this->variantesDia($diaNormKey);

        if ($rutaClean === '' || $diaNormKey === '') {
            return [
                'ruta' => $rutaClean,
                'dia' => $diaNormKey,
                'clientes' => [],
                'frontera_ruta' => null,
                'frontera_dia' => null,
                'resumen' => [
                    'total' => 0,
                    'ordenados' => 0,
                    'sin_orden' => 0,
                    'con_gps' => 0,
                    'ultima_actualizacion' => null,
                ],
            ];
        }

        $conn = DB::connection('supervisor');

        // 1. Clientes activos de pan_ruteo para la ruta y día solicitados
        $clientesRaw = $conn->table('pan_ruteo as p')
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
                DB::raw("COALESCE(NULLIF(TRIM(p.direccion), ''), 'Sin dirección') as direccion"),
                DB::raw("COALESCE(NULLIF(TRIM(p.tipo_negocio), ''), 'General') as tipo_negocio"),
                DB::raw("COALESCE(NULLIF(TRIM(p.cluster_t), ''), NULLIF(TRIM(p.cluster_c), ''), '') as cluster_t"),
                DB::raw("COALESCE(NULLIF(TRIM(p.celular), ''), NULLIF(TRIM(p.contacto), ''), '') as telefono"),
                'p.latitud',
                'p.longitud',
            ])
            ->orderBy('p.cliente')
            ->get();

        // Deduplicar por cliente_id (en caso de filas repetidas en pan_ruteo para el mismo día)
        $clientesMap = [];
        foreach ($clientesRaw as $row) {
            $cid = (int) $row->cliente_id;
            if ($cid <= 0 || isset($clientesMap[$cid])) {
                continue;
            }
            $lat = $row->latitud !== null ? (float) $row->latitud : 0.0;
            $lng = $row->longitud !== null ? (float) $row->longitud : 0.0;
            $tieneGps = ($lat !== 0.0 && $lng !== 0.0);

            $clientesMap[$cid] = [
                'cliente_id' => $cid,
                'nombre' => (string) $row->cliente,
                'direccion' => (string) $row->direccion,
                'tipo_negocio' => (string) $row->tipo_negocio,
                'cluster_t' => (string) $row->cluster_t,
                'telefono' => (string) $row->telefono,
                'latitud' => $lat,
                'longitud' => $lng,
                'tiene_gps' => $tieneGps,
                'orden_visita' => null,
            ];
        }

        // 2. Orden cronológico guardado en pan_ruteo_cronologico
        $ultimaActualizacion = null;
        if (Schema::connection('supervisor')->hasTable('pan_ruteo_cronologico')) {
            $diaLowerVariantes = array_map('strtolower', $diaVariantes);
            $ordenesRaw = $conn->table('pan_ruteo_cronologico')
                ->whereRaw('TRIM(UPPER(ruta)) = ?', [$rutaClean])
                ->where(function ($q) use ($diaVariantes, $diaLowerVariantes) {
                    $q->whereIn(DB::raw('TRIM(UPPER(dia_norm))'), $diaVariantes)
                      ->orWhereIn(DB::raw('TRIM(LOWER(dia_norm))'), $diaLowerVariantes);
                })
                ->select(['cliente_id', 'orden_visita', 'actualizado_en'])
                ->orderBy('orden_visita')
                ->get();

            foreach ($ordenesRaw as $ord) {
                $cid = (int) $ord->cliente_id;
                if (isset($clientesMap[$cid])) {
                    $clientesMap[$cid]['orden_visita'] = (int) $ord->orden_visita;
                    if ($ord->actualizado_en && (!$ultimaActualizacion || $ord->actualizado_en > $ultimaActualizacion)) {
                        $ultimaActualizacion = (string) $ord->actualizado_en;
                    }
                }
            }
        }

        // 3. Ordenar: primero los que tienen orden_visita (asc), luego los sin orden (alfabético)
        $clientes = array_values($clientesMap);
        usort($clientes, function (array $a, array $b): int {
            $ordA = $a['orden_visita'];
            $ordB = $b['orden_visita'];
            if ($ordA !== null && $ordB !== null) {
                return $ordA <=> $ordB;
            }
            if ($ordA !== null) {
                return -1;
            }
            if ($ordB !== null) {
                return 1;
            }
            return strcasecmp($a['nombre'], $b['nombre']);
        });

        $ordenadosCount = 0;
        $conGpsCount = 0;
        foreach ($clientes as $c) {
            if ($c['orden_visita'] !== null) {
                $ordenadosCount++;
            }
            if ($c['tiene_gps']) {
                $conGpsCount++;
            }
        }

        // 4. Fronteras opcionales (contexto visual en el mapa)
        $fronteraRuta = null;
        try {
            $fr = FronteraRuta::query()
                ->activos()
                ->whereRaw('TRIM(UPPER(ruta)) = ?', [$rutaClean])
                ->select(['ruta', 'canal', DB::raw('ST_AsGeoJSON(poligono) as geojson')])
                ->first();
            if ($fr && !empty($fr->geojson)) {
                $fronteraRuta = [
                    'ruta' => $fr->ruta,
                    'canal' => $fr->canal,
                    'geojson' => json_decode((string) $fr->geojson, true),
                ];
            }
        } catch (\Throwable) {
            // Ignorar si no existe polígono
        }

        $fronteraDia = null;
        try {
            $fd = FronteraDia::query()
                ->activos()
                ->whereRaw('TRIM(UPPER(ruta)) = ?', [$rutaClean])
                ->whereIn(DB::raw('TRIM(UPPER(dia))'), $diaVariantes)
                ->select(['ruta', 'dia', DB::raw('ST_AsGeoJSON(poligono) as geojson')])
                ->first();
            if ($fd && !empty($fd->geojson)) {
                $fronteraDia = [
                    'ruta' => $fd->ruta,
                    'dia' => $diaNormKey,
                    'geojson' => json_decode((string) $fd->geojson, true),
                ];
            }
        } catch (\Throwable) {
            // Ignorar si no existe polígono
        }

        return [
            'ruta' => $rutaClean,
            'dia' => $diaNormKey,
            'clientes' => $clientes,
            'frontera_ruta' => $fronteraRuta,
            'frontera_dia' => $fronteraDia,
            'resumen' => [
                'total' => count($clientes),
                'ordenados' => $ordenadosCount,
                'sin_orden' => count($clientes) - $ordenadosCount,
                'con_gps' => $conGpsCount,
                'ultima_actualizacion' => $ultimaActualizacion
                    ? date('d/m/Y H:i', strtotime($ultimaActualizacion))
                    : null,
            ],
        ];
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
