<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Web\Supervisor\Preventas\GetCumplimientoDataAction;
use App\Http\Controllers\Controller;
use App\Models\AppModule;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PizarraController extends Controller
{
    /**
     * Retorna la información resumida de la Pizarra Modelo Unilever para el vendedor en tiempo real.
     * Consulta directamente la acción oficial del módulo Web (GetCumplimientoDataAction)
     * sin duplicar lógica ni crear tablas adicionales.
     *
     * GET/POST /api/pizarra
     * GET/POST /api/pizarra/resumen
     */
    public function resumen(Request $request, GetCumplimientoDataAction $cumplimientoAction): JsonResponse
    {
        $user = $request->user();

        // 1. Resolver fecha de evaluación (Bolivia UTC-4 por defecto)
        $nowBolivia = Carbon::now('America/La_Paz');
        $fechaParam = $request->input('fecha');

        if (!empty($fechaParam)) {
            $fecha = (string) $fechaParam;
        } else {
            // Consultar si el supervisor configuró una fecha fija para la Pizarra
            $modulo = AppModule::where('code', 'pizarra')->first();
            $modo = $modulo?->getConfigValue('modo', 'hoy') ?? 'hoy';
            $fechaConfig = $modulo?->getConfigValue('fecha_especifica');

            if ($modo === 'fecha_fija' && !empty($fechaConfig)) {
                $fecha = (string) $fechaConfig;
            } else {
                // En modo 'hoy' (Día en curso) siempre se evalúa estrictamente el día actual (America/La_Paz),
                // sin retroceder a la última fecha con preventas históricas.
                $fecha = $nowBolivia->toDateString();
            }
        }

        // 2. Resolver ruta comercial del vendedor
        $rutaInput = $request->input('ruta');
        if (!empty($rutaInput)) {
            $rutaUsuario = trim((string) $rutaInput);
        } elseif ($user) {
            $rutaUsuario = trim((string) ($user->ruta ?: $user->username));
        } else {
            $rutaUsuario = '';
        }
        $rutaClean = strtoupper(trim($rutaUsuario));

        // 3. Consultar la Pizarra oficial calculada por Web
        try {
            $validarApp = $request->has('validar_app') ? (bool) $request->boolean('validar_app') : true;
            $data = $cumplimientoAction->execute(
                fecha: $fecha,
                canales: (array) $request->input('canales', []),
                rutas: [], // evalúa el universo para obtener ranking relativo
                estrictoHorario: (bool) $request->boolean('estricto_horario', false),
                semanasHistoria: 13,
                validarApp: $validarApp
            );
        } catch (\Throwable $e) {
            Log::error("PizarraController error consultando GetCumplimientoDataAction: " . $e->getMessage(), [
                'exception' => $e,
            ]);
            return response()->json([
                'status' => 'error',
                'error' => 'Error al obtener datos de la Pizarra Unilever: ' . $e->getMessage(),
            ], 500);
        }

        $rutasEvaluadas = $data['rutas'] ?? [];
        $totalRutas = count($rutasEvaluadas);

        // 4. Ubicar la evaluación de la ruta del vendedor
        $miEvaluacion = null;
        foreach ($rutasEvaluadas as $r) {
            if (strtoupper(trim((string) ($r['ruta'] ?? ''))) === $rutaClean) {
                $miEvaluacion = $r;
                break;
            }
        }

        if ($miEvaluacion === null && !empty($rutaClean)) {
            foreach ($rutasEvaluadas as $r) {
                if (str_contains(strtoupper((string) ($r['ruta'] ?? '')), $rutaClean) ||
                    str_contains(strtoupper((string) ($r['vendedor'] ?? '')), $rutaClean)) {
                    $miEvaluacion = $r;
                    break;
                }
            }
        }

        // 5. Estructurar el resumen de los 8 KPIs para el vendedor móvil
        $miResumen = null;
        if ($miEvaluacion !== null) {
            $rutaEvaluada = strtoupper(trim((string) ($miEvaluacion['ruta'] ?? $rutaClean)));

            // Regla específica de API Android para KPI 1 (Horario de Inicio):
            // Prioridad 1: primera visita en fact_visitas (hora_web)
            // Prioridad 2: primer registro del día en la tabla visitas (sin usar user_workdays)
            $horaWebApi = !empty($miEvaluacion['kpi1_horario']['hora_web'])
                ? (string) $miEvaluacion['kpi1_horario']['hora_web']
                : null;
            $horaVisitasAppApi = $this->obtenerPrimeraHoraTablaVisitas($fecha, $rutaEvaluada, $user?->id);

            $primerCheckinApi = $horaWebApi ?: $horaVisitasAppApi;
            $fuenteHorarioApi = $horaWebApi ? 'fact_visitas' : ($horaVisitasAppApi ? 'visitas' : null);

            $umbralHorarioSeg = 29400; // 08:10:00
            $kpi1CumpleApi = false;
            $kpi1PuntosApi = 0;
            $kpi1EstadoApi = 'Sin Marcación';
            $kpi1RetrasoApi = 0;

            if ($primerCheckinApi !== null) {
                $segApi = $this->horaASegundos($primerCheckinApi);
                if ($segApi !== null) {
                    if ($segApi <= $umbralHorarioSeg) {
                        $kpi1CumpleApi = true;
                        $kpi1PuntosApi = 10;
                        $kpi1EstadoApi = $fuenteHorarioApi === 'fact_visitas' ? 'Puntual (Web)' : 'Puntual (Visitas)';
                    } else {
                        $kpi1CumpleApi = false;
                        $kpi1PuntosApi = 0;
                        $kpi1EstadoApi = 'Atrasado';
                        $kpi1RetrasoApi = (int) round(($segApi - $umbralHorarioSeg) / 60);
                    }
                }
            }

            $puntosKpi1Orig = (int) ($miEvaluacion['kpi1_horario']['puntos'] ?? 0);
            $score = max(0, (int) ($miEvaluacion['score_total'] ?? 0) - $puntosKpi1Orig + $kpi1PuntosApi);

            $miResumen = [
                'ruta' => (string) ($miEvaluacion['ruta'] ?? $rutaClean),
                'vendedor' => (string) ($miEvaluacion['vendedor'] ?? ''),
                'canal' => (string) ($miEvaluacion['canal'] ?? ''),
                'score_total' => $score,
                'aprobado' => ($score >= 80),
                'rank' => (int) ($miEvaluacion['rank'] ?? 1),
                'total_rutas' => $totalRutas,
                'kpis' => [
                    'kpi1_horario' => [
                        'nombre' => '1. Horario de Inicio',
                        'puntos' => $kpi1PuntosApi,
                        'puntos_max' => 10,
                        'cumple' => $kpi1CumpleApi,
                        'estado' => $kpi1EstadoApi,
                        'primer_checkin' => $primerCheckinApi,
                        'hora_web' => $horaWebApi,
                        'hora_movil' => $horaVisitasAppApi,
                        'umbral' => (string) ($miEvaluacion['kpi1_horario']['umbral'] ?? '08:10:00'),
                        'retraso_minutos' => $kpi1RetrasoApi,
                    ],
                    'kpi2_visitas' => [
                        'nombre' => '2. Cobertura de Visitas',
                        'puntos' => (int) ($miEvaluacion['kpi2_visitas']['puntos'] ?? 0),
                        'puntos_max' => 5,
                        'cumple' => (bool) ($miEvaluacion['kpi2_visitas']['cumple'] ?? false),
                        'cartera_plan' => (int) ($miEvaluacion['kpi2_visitas']['cartera_plan'] ?? 0),
                        'visitados_activos' => (int) ($miEvaluacion['kpi2_visitas']['visitados_activos'] ?? 0),
                        'visitados_web' => (int) ($miEvaluacion['kpi2_visitas']['visitados_web'] ?? 0),
                        'visitados_app' => (int) ($miEvaluacion['kpi2_visitas']['visitados_app'] ?? 0),
                        'total_visitados' => (int) ($miEvaluacion['kpi2_visitas']['total_visitados'] ?? 0),
                        'cobertura_pct' => round((float) ($miEvaluacion['kpi2_visitas']['cobertura_pct'] ?? 0.0), 1),
                    ],
                    'kpi3_objetivo' => [
                        'nombre' => '3. Objetivo Diario',
                        'puntos' => (int) ($miEvaluacion['kpi3_objetivo']['puntos'] ?? 0),
                        'puntos_max' => 10,
                        'cumple' => (bool) ($miEvaluacion['kpi3_objetivo']['cumple'] ?? false),
                        'cuota_diaria' => round((float) ($miEvaluacion['kpi3_objetivo']['cuota_diaria'] ?? 0.0), 2),
                        'objetivo_al_dia' => round((float) ($miEvaluacion['kpi3_objetivo']['objetivo_al_dia'] ?? 0.0), 2),
                        'venta_hoy' => round((float) ($miEvaluacion['kpi3_objetivo']['venta_hoy'] ?? 0.0), 2),
                        'alcance_pct' => round((float) ($miEvaluacion['kpi3_objetivo']['alcance_pct'] ?? 0.0), 1),
                        'meta_mensual' => round((float) ($miEvaluacion['kpi3_objetivo']['meta_mensual'] ?? 0.0), 2),
                        'facturado_previo' => round((float) ($miEvaluacion['kpi3_objetivo']['facturado_previo'] ?? 0.0), 2),
                        'brecha' => round((float) ($miEvaluacion['kpi3_objetivo']['brecha'] ?? 0.0), 2),
                        'dias_habiles_restantes' => (int) ($miEvaluacion['kpi3_objetivo']['dias_habiles_restantes'] ?? 0),
                    ],
                    'kpi4_efectividad' => [
                        'nombre' => '4. Efectividad de Venta',
                        'puntos' => (int) ($miEvaluacion['kpi4_efectividad']['puntos'] ?? 0),
                        'puntos_max' => 30,
                        'cumple' => (bool) ($miEvaluacion['kpi4_efectividad']['cumple'] ?? false),
                        'cartera_plan' => (int) ($miEvaluacion['kpi4_efectividad']['cartera_plan'] ?? 0),
                        'compradores' => (int) ($miEvaluacion['kpi4_efectividad']['compradores'] ?? 0),
                        'compradores_sobre_70' => (int) ($miEvaluacion['kpi4_efectividad']['compradores_sobre_70'] ?? 0),
                        'compradores_bajo_70' => (int) ($miEvaluacion['kpi4_efectividad']['compradores_bajo_70'] ?? 0),
                        'efectividad_pct' => round((float) ($miEvaluacion['kpi4_efectividad']['efectividad_pct'] ?? 0.0), 1),
                        'umbral_pct' => round((float) ($miEvaluacion['kpi4_efectividad']['umbral_pct'] ?? 80.0), 1),
                    ],
                    'kpi5_compra_minima' => [
                        'nombre' => '5. Compra Mínima (Drop Size)',
                        'puntos' => (int) ($miEvaluacion['kpi5_compra_minima']['puntos'] ?? 0),
                        'puntos_max' => 5,
                        'cumple' => (bool) ($miEvaluacion['kpi5_compra_minima']['cumple'] ?? false),
                        'compradores' => (int) ($miEvaluacion['kpi5_compra_minima']['compradores'] ?? 0),
                        'compradores_bajo_umbral' => (int) ($miEvaluacion['kpi5_compra_minima']['compradores_bajo_70'] ?? 0),
                        'compradores_sobre_umbral' => max(0, (int) ($miEvaluacion['kpi5_compra_minima']['compradores'] ?? 0) - (int) ($miEvaluacion['kpi5_compra_minima']['compradores_bajo_70'] ?? 0)),
                        'monto_minimo_estandar' => round((float) ($miEvaluacion['kpi5_compra_minima']['monto_minimo_estandar'] ?? 70.0), 2),
                    ],
                    'kpi6_reposicion' => [
                        'nombre' => '6. Reposición (Canasta Habitual)',
                        'puntos' => (int) ($miEvaluacion['kpi6_reposicion']['puntos'] ?? 0),
                        'puntos_max' => 15,
                        'cumple' => (bool) ($miEvaluacion['kpi6_reposicion']['cumple'] ?? false),
                        'evaluado' => (bool) ($miEvaluacion['kpi6_reposicion']['evaluado'] ?? true),
                        'compradores' => (int) ($miEvaluacion['kpi6_reposicion']['compradores'] ?? 0),
                        'evaluables' => (int) ($miEvaluacion['kpi6_reposicion']['evaluables'] ?? 0),
                        'tasa_pct' => round((float) ($miEvaluacion['kpi6_reposicion']['tasa_pct'] ?? 0.0), 1),
                        'umbral_pct' => round((float) ($miEvaluacion['kpi6_reposicion']['umbral_pct'] ?? 20.0), 1),
                        'skus_match' => (int) ($miEvaluacion['kpi6_reposicion']['skus_match'] ?? 0),
                        'skus_esperados' => (int) ($miEvaluacion['kpi6_reposicion']['skus_esperados'] ?? 0),
                    ],
                    'kpi7_ampliacion' => [
                        'nombre' => '7. Ampliación de Portafolio',
                        'puntos' => 0,
                        'puntos_max' => 20,
                        'cumple' => false,
                        'evaluado' => false,
                        'pendiente_desarrollo' => true,
                        'estado' => 'PENDIENTE_DESARROLLO',
                        'tasa_pct' => 0.0,
                        'umbral_pct' => 30.0,
                        'skus_ampliacion' => 0,
                        'total_skus' => 0,
                    ],
                    'kpi8_covers' => [
                        'nombre' => '8. Covers / Descuentos',
                        'puntos' => (int) ($miEvaluacion['kpi8_covers']['puntos'] ?? 0),
                        'puntos_max' => 5,
                        'cumple' => (bool) ($miEvaluacion['kpi8_covers']['cumple'] ?? false),
                        'evaluado' => (bool) ($miEvaluacion['kpi8_covers']['evaluado'] ?? true),
                        'total_compradores' => (int) ($miEvaluacion['kpi8_covers']['total_compradores'] ?? 0),
                        'cumplen' => (int) ($miEvaluacion['kpi8_covers']['cumplen'] ?? 0),
                        'tasa_pct' => round((float) ($miEvaluacion['kpi8_covers']['tasa_pct'] ?? 0.0), 1),
                        'umbral_pct' => round((float) ($miEvaluacion['kpi8_covers']['umbral_pct'] ?? 50.0), 1),
                    ],
                ],
            ];
        }

        // 6. Ranking exclusivo para vendedores del canal TDB
        $rutasTdb = array_values(array_filter(
            $rutasEvaluadas,
            fn ($r) => strtoupper(trim((string) ($r['canal'] ?? ''))) === 'TDB'
        ));

        // Reasignar posiciones de ranking (1, 2, 3...) dentro de TDB
        $ranking = [];
        $miRankTdb = null;
        foreach ($rutasTdb as $idx => $r) {
            $esMiRuta = (strtoupper(trim((string) ($r['ruta'] ?? ''))) === $rutaClean);
            $rankNum = $idx + 1;
            if ($esMiRuta) {
                $miRankTdb = $rankNum;
            }
            $ranking[] = [
                'rank' => $rankNum,
                'ruta' => (string) ($r['ruta'] ?? ''),
                'vendedor' => (string) ($r['vendedor'] ?? ''),
                'canal' => (string) ($r['canal'] ?? 'TDB'),
                'score_total' => (int) ($r['score_total'] ?? 0),
                'aprobado' => ((int) ($r['score_total'] ?? 0) >= 80),
                'es_mi_ruta' => $esMiRuta,
            ];
        }

        if ($miResumen !== null && $miRankTdb !== null) {
            $miResumen['rank'] = $miRankTdb;
            $miResumen['total_rutas'] = count($rutasTdb);
        }

        return response()->json([
            'status' => 'success',
            'fecha' => $data['fecha'] ?? $fecha,
            'dia_semana' => $data['dia_semana'] ?? '',
            'mi_ruta' => $miResumen,
            'kpis_globales' => $data['kpis_globales'] ?? [],
            'resumen_kpis' => $data['kpis_globales']['resumen_kpis'] ?? [],
            'ranking' => $ranking,
        ], 200);
    }

    /**
     * Obtiene la hora (HH:MM:SS) del primer registro del día en la tabla local `visitas`
     * para la ruta/usuario indicado (sin incluir user_workdays).
     */
    private function obtenerPrimeraHoraTablaVisitas(string $fecha, string $rutaUpper, ?int $userId): ?string
    {
        try {
            $rows = DB::connection('mysql')
                ->table('visitas as v')
                ->leftJoin('users as u', 'v.user_id', '=', 'u.id')
                ->where(function ($q) use ($fecha): void {
                    $q->whereDate('v.visited_at', $fecha)
                      ->orWhere(function ($sub) use ($fecha): void {
                          $sub->whereNull('v.visited_at')
                              ->whereDate('v.created_at', $fecha);
                      });
                })
                ->where(function ($q) use ($rutaUpper, $userId): void {
                    if ($rutaUpper !== '') {
                        $q->whereRaw("TRIM(UPPER(COALESCE(v.route, ''))) = ?", [$rutaUpper])
                          ->orWhereRaw("TRIM(UPPER(COALESCE(u.ruta, ''))) = ?", [$rutaUpper]);
                    }
                    if ($userId !== null && $userId > 0) {
                        $q->orWhere('v.user_id', $userId);
                    }
                })
                ->select(['v.visited_at', 'v.created_at'])
                ->get();

            $mejorSeg = null;
            $mejorHora = null;

            foreach ($rows as $row) {
                $ts = $row->visited_at ?: $row->created_at;
                if (!$ts) {
                    continue;
                }
                $horaStr = $this->extraerHoraString((string) $ts);
                if ($horaStr === null || $horaStr === '00:00:00') {
                    continue;
                }
                $sec = $this->horaASegundos($horaStr);
                if ($sec !== null && $sec >= 18000) { // >= 05:00:00
                    if ($mejorSeg === null || $sec < $mejorSeg) {
                        $mejorSeg = $sec;
                        $mejorHora = $horaStr;
                    }
                }
            }

            return $mejorHora;
        } catch (\Throwable $e) {
            Log::warning("PizarraController obtenerPrimeraHoraTablaVisitas error: " . $e->getMessage());
            return null;
        }
    }

    private function extraerHoraString(?string $raw): ?string
    {
        if (!$raw) {
            return null;
        }
        if (preg_match('/(\d{1,2}):(\d{2})(?::(\d{2}))?/', $raw, $m)) {
            $hh = str_pad($m[1], 2, '0', STR_PAD_LEFT);
            $mm = str_pad($m[2], 2, '0', STR_PAD_LEFT);
            $ss = isset($m[3]) ? str_pad($m[3], 2, '0', STR_PAD_LEFT) : '00';
            return "{$hh}:{$mm}:{$ss}";
        }
        return null;
    }

    private function horaASegundos(?string $hora): ?int
    {
        if (!$hora) {
            return null;
        }
        $parts = explode(':', $hora);
        if (count($parts) < 2) {
            return null;
        }
        return ((int) $parts[0]) * 3600 + ((int) $parts[1]) * 60 + (int) ($parts[2] ?? 0);
    }
}

