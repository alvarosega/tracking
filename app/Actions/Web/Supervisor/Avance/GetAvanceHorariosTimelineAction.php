<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Avance;

use App\Models\VisitEvidence;
use Illuminate\Support\Facades\DB;

class GetAvanceHorariosTimelineAction
{
    /**
     * Obtiene el timeline cronológico detallado de la jornada para una ruta y fecha específica,
     * combinando los eventos registrados en el Sistema Web (fact_visitas) y la App Móvil (visitas).
     *
     * @param string $fecha YYYY-MM-DD
     * @param string $ruta
     * @return array<string, mixed>
     */
    public function execute(string $fecha, string $ruta): array
    {
        $rutaClean = strtoupper(trim($ruta));

        // 1. Obtener datos del vendedor y canal de la ruta
        $rutaInfo = DB::connection('supervisor')->table('dim_rutas')
            ->where(DB::raw("TRIM(UPPER(ruta))"), $rutaClean)
            ->select([
                DB::raw("COALESCE(TRIM(vendedor), 'No Asignado') as vendedor"),
                DB::raw("COALESCE(TRIM(vendedor_norm), '') as vendedor_norm"),
                DB::raw("COALESCE(TRIM(canal), 'GENERAL') as canal"),
            ])
            ->first();

        $vendedorNombre = $rutaInfo ? (string) $rutaInfo->vendedor : 'No Asignado';
        $vendedorNorm = $rutaInfo ? $this->normalizarTexto((string) ($rutaInfo->vendedor_norm ?: $rutaInfo->vendedor)) : '';

        // Vendedores válidos asociados a esta ruta en la fecha
        $vendedoresRuta = [];
        if ($rutaInfo && !empty($rutaInfo->vendedor)) {
            $vendedoresRuta[] = trim((string) $rutaInfo->vendedor);
        }
        if ($rutaInfo && !empty($rutaInfo->vendedor_norm)) {
            $vendedoresRuta[] = trim((string) $rutaInfo->vendedor_norm);
        }

        try {
            $vendedoresPrev = DB::connection('supervisor')->table('fact_preventas')
                ->where('fecha_norm', $fecha)
                ->whereRaw("TRIM(UPPER(ruta)) = ?", [$rutaClean])
                ->pluck('vendedor')
                ->filter()
                ->unique()
                ->values()
                ->all();
            foreach ($vendedoresPrev as $vp) {
                $vendedoresRuta[] = trim((string) $vp);
            }
        } catch (\Throwable $e) {
            // Ignore
        }

        $vendedoresRuta = array_values(array_unique(array_filter($vendedoresRuta)));
        $vendedoresRutaNorm = array_map([$this, 'normalizarTexto'], $vendedoresRuta);

        // 2. Obtener clientes de esta ruta desde pan_ruteo
        $carteraRuta = DB::connection('supervisor')->table('pan_ruteo')
            ->where(DB::raw("TRIM(UPPER(ruta))"), $rutaClean)
            ->where('cliente_id', '>', 0)
            ->whereRaw("TRIM(UPPER(COALESCE(estado, ''))) = 'ACTIVO'")
            ->select(['cliente', 'cliente_norm'])
            ->get();

        $clientesNorm = [];
        $clientesAlfa = [];
        foreach ($carteraRuta as $c) {
            $n1 = $this->normalizarTexto((string) $c->cliente);
            $n2 = $this->normalizarTexto((string) $c->cliente_norm);
            $a1 = $this->normalizarAlfanumerico((string) $c->cliente);
            $a2 = $this->normalizarAlfanumerico((string) $c->cliente_norm);
            if ($n1 !== '') $clientesNorm[$n1] = true;
            if ($n2 !== '') $clientesNorm[$n2] = true;
            if ($a1 !== '') $clientesAlfa[$a1] = true;
            if ($a2 !== '') $clientesAlfa[$a2] = true;
        }

        // Obtener marcajes de fact_visitas (Sistema Web) del día para el vendedor de esta ruta
        $querySistema = DB::connection('supervisor')->table('fact_visitas as fv')
            ->where('fv.fecha_norm', $fecha);

        if (!empty($vendedoresRuta)) {
            $querySistema->where(function ($q) use ($vendedoresRuta, $vendedoresRutaNorm): void {
                $q->whereIn('fv.empleado', $vendedoresRuta);
                foreach ($vendedoresRutaNorm as $vNorm) {
                    if ($vNorm !== '') {
                        $q->orWhereRaw("TRIM(LOWER(fv.empleado_norm)) = ?", [$vNorm]);
                    }
                }
            });
        } else {
            $querySistema->whereRaw('1 = 0');
        }

        $rawSistema = $querySistema->select([
                'fv.id',
                DB::raw("COALESCE(fv.cliente, 'Cliente S/N') as cliente"),
                DB::raw("COALESCE(fv.cliente_norm, '') as cliente_norm"),
                DB::raw("COALESCE(fv.check_in, '00:00:00') as check_in"),
                DB::raw("COALESCE(fv.check_out, '00:00:00') as check_out"),
                DB::raw("COALESCE(fv.tiempo_pdv, '-') as tiempo_pdv"),
                DB::raw("COALESCE(fv.monto, 0.0) as monto"),
                DB::raw("COALESCE(fv.motivo, '') as motivo"),
            ])
            ->orderBy('fv.check_in')
            ->orderBy('fv.id')
            ->get();

        // Cruzar exclusivamente por cliente con la cartera de la ruta
        $filasSistema = $rawSistema->filter(function ($row) use ($clientesNorm, $clientesAlfa) {
            $n1 = $this->normalizarTexto((string) $row->cliente);
            $n2 = $this->normalizarTexto((string) $row->cliente_norm);
            $a1 = $this->normalizarAlfanumerico((string) $row->cliente);
            $a2 = $this->normalizarAlfanumerico((string) $row->cliente_norm);

            return isset($clientesNorm[$n1])
                || isset($clientesNorm[$n2])
                || isset($clientesAlfa[$a1])
                || isset($clientesAlfa[$a2]);
        });

        // 3. Obtener marcajes de visitas (App Móvil en MySQL)
        $fInicioTime = "{$fecha} 00:00:00";
        $fFinTime = "{$fecha} 23:59:59";

        $filasMovil = collect();
        try {
            $filasMovil = DB::connection('mysql')->table('visitas')
                ->where(DB::raw("TRIM(UPPER(route))"), $rutaClean)
                ->where('visited_at', '>=', $fInicioTime)
                ->where('visited_at', '<=', $fFinTime)
                ->select([
                    'id',
                    'client_id',
                    'opportunity_client_name',
                    DB::raw("COALESCE(status, 'VISITADO') as status"),
                    DB::raw("COALESCE(comments, '') as comments"),
                    'visited_at',
                    'latitude',
                    'longitude',
                ])
                ->orderBy('visited_at')
                ->orderBy('id')
                ->get();
        } catch (\Throwable $e) {
            // Silencioso si la conexión de visitas no responde
        }

        // Eager loading de evidencias fotográficas (evita N+1)
        $visitIdsTimeline = $filasMovil->pluck('id')->map(fn ($id) => (int) $id)->all();
        $evidencesTimelineByVisit = !empty($visitIdsTimeline)
            ? VisitEvidence::query()
                ->whereIn('visit_id', $visitIdsTimeline)
                ->whereNotNull('photo_path')
                ->where('photo_path', '!=', '')
                ->orderBy('captured_at')
                ->orderBy('id')
                ->get()
                ->groupBy('visit_id')
            : collect();

        // Resolver nombres de clientes para visitas móviles si falta el nombre
        $clientIds = $filasMovil->pluck('client_id')->filter()->unique()->values()->all();
        $nombresClientes = [];
        if (!empty($clientIds)) {
            try {
                $nombresClientes = DB::connection('supervisor')->table('pan_ruteo')
                    ->whereIn('cliente_id', $clientIds)
                    ->select('cliente_id', DB::raw("MAX(cliente) as nombre"))
                    ->groupBy('cliente_id')
                    ->pluck('nombre', 'cliente_id')
                    ->all();
            } catch (\Throwable $e) {
                // Silencioso
            }
        }

        // 4. Armar timeline unificado
        $timeline = [];
        $validSisIn = [];
        $validSisOut = [];

        foreach ($filasSistema as $s) {
            $cin = (string) $s->check_in;
            $cout = (string) $s->check_out;
            $monto = (float) $s->monto;

            if ($cin !== '00:00:00' && $cin !== '0' && $cin !== '') {
                $validSisIn[] = $cin;
            }
            if ($cout !== '00:00:00' && $cout !== '0' && $cout !== '') {
                $validSisOut[] = $cout;
            }

            $tipoEvento = $monto > 0 ? 'VENTA' : ($s->motivo ?: 'VISITA');

            $timeline[] = [
                'id' => 'sis_' . $s->id,
                'hora' => $cin,
                'check_in' => ($cin !== '00:00:00' && $cin !== '0') ? $cin : '-',
                'check_out' => ($cout !== '00:00:00' && $cout !== '0') ? $cout : '-',
                'segundos' => $this->horaASegundos($cin),
                'origen' => 'SISTEMA',
                'cliente' => (string) $s->cliente,
                'tipo_evento' => $tipoEvento,
                'monto' => $monto,
                'tiempo_pdv' => (string) $s->tiempo_pdv,
                'motivo' => (string) $s->motivo,
                'foto_url' => null,
                'latitud' => null,
                'longitud' => null,
            ];
        }

        $validMovHoras = [];
        $validMovFotos = [];

        foreach ($filasMovil as $m) {
            $hora = $m->visited_at ? date('H:i:s', strtotime((string) $m->visited_at)) : '00:00:00';
            $cid = $m->client_id ? (int) $m->client_id : null;

            $nombreCli = trim((string) ($m->opportunity_client_name ?? ''));
            if ($nombreCli === '' && $cid && isset($nombresClientes[$cid])) {
                $nombreCli = (string) $nombresClientes[$cid];
            }
            if ($nombreCli === '') {
                $nombreCli = $cid ? "Cliente #{$cid}" : "Cliente S/N";
            }
            if ($cid && !str_contains($nombreCli, "#{$cid}")) {
                $nombreCli .= " (ID: {$cid})";
            }

            $evList = ($evidencesTimelineByVisit->get((int) $m->id) ?? collect())
                ->map(static fn (VisitEvidence $ev): array => $ev->toApiArray(true))
                ->values()
                ->all();
            $fotoUrl = $evList[0]['photo_url'] ?? null;

            if ($hora !== '00:00:00' && $hora !== '0' && $hora !== '') {
                $validMovHoras[] = $hora;
                if ($fotoUrl) {
                    $validMovFotos[] = $hora;
                }
            }

            $lat = (float) ($m->latitude ?? 0.0);
            $lng = (float) ($m->longitude ?? 0.0);

            $timeline[] = [
                'id' => 'mov_' . $m->id,
                'hora' => $hora,
                'check_in' => $hora,
                'check_out' => '-',
                'segundos' => $this->horaASegundos($hora),
                'origen' => 'MOVIL',
                'cliente' => $nombreCli,
                'tipo_evento' => (string) $m->status,
                'monto' => 0.0,
                'tiempo_pdv' => '-',
                'motivo' => (string) $m->comments,
                'foto_url' => $fotoUrl,
                'latitud' => $lat != 0.0 ? $lat : null,
                'longitud' => $lng != 0.0 ? $lng : null,
            ];
        }

        // Ordenar cronológicamente
        usort($timeline, fn ($a, $b) => $a['segundos'] <=> $b['segundos']);

        sort($validSisIn);
        sort($validSisOut);
        sort($validMovHoras);
        sort($validMovFotos);

        $resumen = [
            'ingreso_sistema' => !empty($validSisIn) ? $validSisIn[0] : '-',
            'salida_sistema' => !empty($validSisOut) ? end($validSisOut) : (!empty($validSisIn) ? end($validSisIn) : '-'),
            'ingreso_movil' => !empty($validMovHoras) ? $validMovHoras[0] : '-',
            'salida_movil' => !empty($validMovFotos) ? end($validMovFotos) : (!empty($validMovHoras) ? end($validMovHoras) : '-'),
            'total_sistema' => count($filasSistema),
            'total_movil' => count($filasMovil),
        ];

        return [
            'fecha' => $fecha,
            'ruta' => $rutaClean,
            'vendedor' => $vendedorNombre,
            'canal' => $rutaInfo ? (string) $rutaInfo->canal : 'GENERAL',
            'total_eventos' => count($timeline),
            'resumen' => $resumen,
            'timeline' => $timeline,
        ];
    }

    private function horaASegundos(string $hora): int
    {
        try {
            $parts = explode(':', trim($hora));
            $h = (int) ($parts[0] ?? 0);
            $m = (int) ($parts[1] ?? 0);
            $s = (int) ($parts[2] ?? 0);
            return ($h * 3600) + ($m * 60) + $s;
        } catch (\Throwable $e) {
            return 999999;
        }
    }

    private function normalizarTexto(?string $texto): string
    {
        if (!$texto) {
            return '';
        }
        $s = mb_strtolower(trim($texto), 'UTF-8');
        $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s;
        $s = preg_replace('/[^a-z0-9 ]/', '', $s);
        return trim(preg_replace('/\s+/', ' ', $s));
    }
}

