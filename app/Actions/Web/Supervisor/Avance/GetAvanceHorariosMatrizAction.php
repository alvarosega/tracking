<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Avance;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GetAvanceHorariosMatrizAction
{
    private const CACHE_TTL_SECS = 300;

    /**
     * Calcula la matriz comparativa de horarios (Sistema Web vs App Móvil) en un rango de fechas.
     *
     * @param string|null $fechaInicio
     * @param string|null $fechaFin
     * @param array<string>|string|null $canal
     * @param array<string>|string|null $rutas
     * @param string|null $busqueda
     * @return array<string, mixed>
     */
    public function execute(
        ?string $fechaInicio = null,
        ?string $fechaFin = null,
        array|string|null $canal = null,
        array|string|null $rutas = null,
        ?string $busqueda = null
    ): array {
        if (!$fechaFin) {
            $maxFecha = DB::connection('supervisor')->table('fact_ventas')->where('monto_final', '>', 0)->max('fecha_norm');
            $fechaFin = $maxFecha ? (string) $maxFecha : date('Y-m-d');
        }

        if (!$fechaInicio) {
            $fechaInicio = Carbon::parse($fechaFin)->subDays(6)->format('Y-m-d');
        }

        $canalKey = is_array($canal) ? implode('-', $canal) : ($canal ?: 'ALL');
        $rutasKey = is_array($rutas) ? implode('-', $rutas) : ($rutas ?: 'ALL');
        $bKey = $busqueda ? md5($busqueda) : 'NONE';
        $cacheKey = "avance_horarios_matriz_" . md5("{$fechaInicio}_{$fechaFin}_{$canalKey}_{$rutasKey}_{$bKey}");

        return Cache::remember($cacheKey, self::CACHE_TTL_SECS, function () use ($fechaInicio, $fechaFin, $canal, $rutas, $busqueda) {
            return $this->procesarMatriz($fechaInicio, $fechaFin, $canal, $rutas, $busqueda);
        });
    }

    private function procesarMatriz(
        string $fechaInicio,
        string $fechaFin,
        array|string|null $canalFiltro,
        array|string|null $rutasFiltro = null,
        ?string $busqueda = null
    ): array {
        // 1. Generar días en rango
        $period = CarbonPeriod::create($fechaInicio, $fechaFin);
        $fechasRango = [];
        foreach ($period as $date) {
            $fechasRango[] = $date->format('Y-m-d');
        }

        // 2. Obtener catálogo maestro de rutas desde dim_rutas
        $dimQuery = DB::connection('supervisor')->table('dim_rutas')
            ->whereNotNull('ruta')
            ->where(DB::raw("TRIM(ruta)"), '!=', '')
            ->where(DB::raw("TRIM(UPPER(ruta))"), '!=', 'TDB 99');

        if ($canalFiltro) {
            $canalesList = is_array($canalFiltro) ? $canalFiltro : [$canalFiltro];
            $canalesList = array_values(array_filter(
                array_map('trim', $canalesList),
                fn ($c) => $c !== '' && strtoupper($c) !== 'TODOS' && strtoupper($c) !== 'TODAS'
            ));
            if (!empty($canalesList)) {
                $dimQuery->whereIn(DB::raw("TRIM(UPPER(canal))"), array_map('strtoupper', $canalesList));
            }
        }

        if ($rutasFiltro) {
            $rutasList = is_array($rutasFiltro) ? $rutasFiltro : [$rutasFiltro];
            $rutasList = array_values(array_filter(
                array_map('trim', $rutasList),
                fn ($r) => $r !== '' && strtoupper($r) !== 'TODOS' && strtoupper($r) !== 'TODAS'
            ));
            if (!empty($rutasList)) {
                $dimQuery->whereIn(DB::raw("TRIM(UPPER(ruta))"), array_map('strtoupper', $rutasList));
            }
        }

        if ($busqueda && trim($busqueda) !== '') {
            $b = '%' . strtoupper(trim($busqueda)) . '%';
            $dimQuery->where(function ($q) use ($b) {
                $q->where(DB::raw("TRIM(UPPER(ruta))"), 'LIKE', $b)
                  ->orWhere(DB::raw("TRIM(UPPER(vendedor))"), 'LIKE', $b);
            });
        }

        $dimRutasRows = $dimQuery->select([
            DB::raw("TRIM(UPPER(ruta)) as ruta"),
            DB::raw("COALESCE(TRIM(canal), 'GENERAL') as canal"),
            DB::raw("COALESCE(TRIM(vendedor), 'No Asignado') as vendedor"),
            DB::raw("COALESCE(TRIM(vendedor_norm), '') as vendedor_norm"),
        ])->get();

        $dimRutas = [];
        $vendedorMap = [];
        $canalesSet = [];

        foreach ($dimRutasRows as $r) {
            $ruta = (string) $r->ruta;
            $canal = (string) $r->canal;
            $vendedor = (string) $r->vendedor;

            $dimRutas[$ruta] = [
                'ruta' => $ruta,
                'canal' => $canal,
                'vendedor' => $vendedor,
            ];

            if ($canal !== 'SIN CANAL' && $canal !== 'GENERAL') {
                $canalesSet[$canal] = true;
            }

            $vNorm = $this->normalizarTexto($r->vendedor_norm ?: $vendedor);
            if ($vNorm !== '') {
                $vendedorMap[$vNorm] = $dimRutas[$ruta];
                $vendedorMap[$this->normalizarAlfanumerico($r->vendedor_norm ?: $vendedor)] = $dimRutas[$ruta];
            }
        }

        try {
            $prevSuplentes = DB::connection('supervisor')->table('fact_preventas')
                ->where('fecha_norm', '>=', $fechaInicio)
                ->where('fecha_norm', '<=', $fechaFin)
                ->whereNotNull('vendedor')
                ->where('vendedor', '!=', '')
                ->select(['ruta', 'vendedor'])
                ->distinct()
                ->get();
            foreach ($prevSuplentes as $ps) {
                $r = strtoupper(trim((string) $ps->ruta));
                $v = trim((string) $ps->vendedor);
                if ($r !== '' && $v !== '' && isset($dimRutas[$r])) {
                    $vendedorMap[$this->normalizarTexto($v)] = $dimRutas[$r];
                    $vendedorMap[$this->normalizarAlfanumerico($v)] = $dimRutas[$r];
                }
            }
        } catch (\Throwable $e) {
            // Ignore
        }

        // 3. Diccionario de Clientes de pan_ruteo a Ruta (Cruce por cliente para visitas no atribuidas)
        $clienteARutaNorm = [];
        $clienteARutaAlfa = [];
        try {
            $carteraClientes = DB::connection('supervisor')->table('pan_ruteo')
                ->where('cliente_id', '>', 0)
                ->whereRaw("TRIM(UPPER(COALESCE(estado, ''))) = 'ACTIVO'")
                ->select([
                    DB::raw("TRIM(UPPER(ruta)) as ruta_clean"),
                    'cliente',
                    'cliente_norm',
                ])
                ->get();

            foreach ($carteraClientes as $c) {
                $r = (string) $c->ruta_clean;
                $n1 = $this->normalizarTexto((string) $c->cliente);
                $n2 = $this->normalizarTexto((string) $c->cliente_norm);
                $a1 = $this->normalizarAlfanumerico((string) $c->cliente);
                $a2 = $this->normalizarAlfanumerico((string) $c->cliente_norm);
                if ($n1 !== '' && !isset($clienteARutaNorm[$n1])) $clienteARutaNorm[$n1] = $r;
                if ($n2 !== '' && !isset($clienteARutaNorm[$n2])) $clienteARutaNorm[$n2] = $r;
                if ($a1 !== '' && !isset($clienteARutaAlfa[$a1])) $clienteARutaAlfa[$a1] = $r;
                if ($a2 !== '' && !isset($clienteARutaAlfa[$a2])) $clienteARutaAlfa[$a2] = $r;
            }
        } catch (\Throwable $e) {
            Log::debug('Error precargando rutas de clientes en Matriz Horarios: ' . $e->getMessage());
        }

        // Obtener marcajes de fact_visitas (Sistema Web)
        $filasSistema = DB::connection('supervisor')->table('fact_visitas as fv')
            ->where('fv.fecha_norm', '>=', $fechaInicio)
            ->where('fv.fecha_norm', '<=', $fechaFin)
            ->select([
                DB::raw("CAST(fv.fecha_norm AS CHAR) as fecha"),
                DB::raw("COALESCE(fv.cliente, '') as cliente"),
                DB::raw("COALESCE(fv.cliente_norm, '') as cliente_norm"),
                DB::raw("COALESCE(fv.empleado, '') as empleado"),
                DB::raw("COALESCE(fv.empleado_norm, '') as empleado_norm"),
                DB::raw("COALESCE(fv.check_in, '00:00:00') as check_in"),
                DB::raw("COALESCE(fv.check_out, '00:00:00') as check_out"),
            ])
            ->orderBy('fv.fecha_norm')
            ->orderBy('fv.check_in')
            ->get();

        $sisMap = [];

        foreach ($filasSistema as $row) {
            $e1 = $this->normalizarTexto((string) $row->empleado);
            $e2 = $this->normalizarTexto((string) $row->empleado_norm);
            $ea1 = $this->normalizarAlfanumerico((string) $row->empleado);
            $ea2 = $this->normalizarAlfanumerico((string) $row->empleado_norm);

            // Prioridad 1: Asignar a la ruta del empleado que realizó la visita
            $rutaEmp = $vendedorMap[$e1]['ruta']
                ?? $vendedorMap[$e2]['ruta']
                ?? $vendedorMap[$ea1]['ruta']
                ?? $vendedorMap[$ea2]['ruta']
                ?? null;

            $n1 = $this->normalizarTexto((string) $row->cliente);
            $n2 = $this->normalizarTexto((string) $row->cliente_norm);
            $a1 = $this->normalizarAlfanumerico((string) $row->cliente);
            $a2 = $this->normalizarAlfanumerico((string) $row->cliente_norm);

            $rNombre = $rutaEmp
                ?? $clienteARutaNorm[$n1]
                ?? $clienteARutaNorm[$n2]
                ?? $clienteARutaAlfa[$a1]
                ?? $clienteARutaAlfa[$a2]
                ?? null;

            if (!$rNombre || !isset($dimRutas[$rNombre])) {
                continue;
            }

            $fFecha = (string) $row->fecha;
            $k = "{$rNombre}|{$fFecha}";

            if (!isset($sisMap[$k])) {
                $sisMap[$k] = [];
            }
            $sisMap[$k][] = [
                'check_in' => (string) $row->check_in,
                'check_out' => (string) $row->check_out,
            ];
        }

        // 4. Obtener marcajes de visitas (App Móvil en MySQL alva)
        $movMap = [];
        try {
            $fInicioTime = "{$fechaInicio} 00:00:00";
            $fFinTime = "{$fechaFin} 23:59:59";

            $filasMovil = DB::connection('mysql')->table('visitas')
                ->where('visited_at', '>=', $fInicioTime)
                ->where('visited_at', '<=', $fFinTime)
                ->select([
                    DB::raw("DATE(visited_at) as fecha"),
                    DB::raw("COALESCE(NULLIF(TRIM(UPPER(route)), ''), 'SIN RUTA') as ruta"),
                    DB::raw("TIME(visited_at) as hora"),
                    DB::raw("EXISTS (SELECT 1 FROM visit_evidences ve WHERE ve.visit_id = visitas.id AND ve.photo_path IS NOT NULL AND TRIM(ve.photo_path) != '') as tiene_foto"),
                ])
                ->orderBy('visited_at')
                ->get();

            foreach ($filasMovil as $m) {
                $rNombre = (string) $m->ruta;
                $fFecha = (string) $m->fecha;
                $k = "{$rNombre}|{$fFecha}";

                if (!isset($movMap[$k])) {
                    $movMap[$k] = [];
                }
                $movMap[$k][] = [
                    'hora' => (string) ($m->hora ?: '00:00:00'),
                    'tiene_foto' => (bool) $m->tiene_foto,
                ];
            }
        } catch (\Throwable $e) {
            // Silencioso si la conexión a visitas no está disponible temporalmente
        }

        // 5. Construir Matriz Final
        $rutasSet = array_keys($dimRutas);
        sort($rutasSet);

        $matriz = [];
        foreach ($rutasSet as $ruta) {
            $infoR = $dimRutas[$ruta];
            $diasData = [];

            foreach ($fechasRango as $f) {
                $k = "{$ruta}|{$f}";
                $msSis = $sisMap[$k] ?? [];
                $msMov = $movMap[$k] ?? [];

                // Sistema Web: primer check-in y último check-out
                $validSisIn = array_values(array_filter(array_column($msSis, 'check_in'), fn ($h) => $h !== '00:00:00' && $h !== '0' && $h !== ''));
                $validSisOut = array_values(array_filter(array_column($msSis, 'check_out'), fn ($h) => $h !== '00:00:00' && $h !== '0' && $h !== ''));
                sort($validSisIn);
                sort($validSisOut);

                $ingSis = !empty($validSisIn) ? $validSisIn[0] : '-';
                $salSis = !empty($validSisOut) ? end($validSisOut) : (!empty($validSisIn) ? end($validSisIn) : '-');

                // Móvil: primer visited_at y última foto o marcaje
                $validMov = array_values(array_filter($msMov, fn ($m) => $m['hora'] !== '00:00:00' && $m['hora'] !== '0' && $m['hora'] !== ''));
                $movFotos = array_values(array_filter($validMov, fn ($m) => $m['tiene_foto']));

                $ingMov = !empty($validMov) ? $validMov[0]['hora'] : '-';
                $salMov = !empty($movFotos) ? end($movFotos)['hora'] : (!empty($validMov) ? end($validMov)['hora'] : '-');

                $diasData[$f] = [
                    'ingreso_sistema' => $ingSis,
                    'salida_sistema' => $salSis,
                    'ingreso_movil' => $ingMov,
                    'salida_movil' => $salMov,
                    'eventos_sistema' => count($msSis),
                    'eventos_movil' => count($validMov),
                    'tiene_actividad' => ($ingSis !== '-' || $ingMov !== '-'),
                ];
            }

            $matriz[] = [
                'ruta' => $ruta,
                'vendedor' => $infoR['vendedor'],
                'canal' => $infoR['canal'],
                'dias' => $diasData,
            ];
        }

        return [
            'fecha_inicio' => $fechaInicio,
            'fecha_fin' => $fechaFin,
            'fechas' => $fechasRango,
            'canales' => array_merge(['TODOS'], array_keys($canalesSet)),
            'total_rutas' => count($matriz),
            'matriz' => $matriz,
        ];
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

