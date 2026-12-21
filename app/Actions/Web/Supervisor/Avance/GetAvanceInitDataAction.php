<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Avance;

use App\Actions\Web\Supervisor\Ruteo\GetCatalogoRutasAction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class GetAvanceInitDataAction
{
    public function __construct(
        private readonly GetCatalogoRutasAction $catalogoAction
    ) {}

    /**
     * Devuelve el catálogo inicial para los filtros del módulo de Avance / Cumplimiento.
     * Tanto rutas como vendedores se extraen de fact_ventas; dim_rutas solo se usa
     * para asignar canal y agrupar la relación ruta <-> vendedor.
     *
     * @return array{
     *     catalogo_rutas: \Illuminate\Support\Collection,
     *     catalogo_vendedores: array<int, array{vendedor: string, canal: string, canales: array<int, string>, rutas: array<int, string>}>,
     *     canales: array<int, string>,
     *     meses: array<int, array{valor: string, etiqueta: string}>,
     *     fecha_inicio: string,
     *     fecha_corte: string,
     *     mes: string,
     *     dias_calendario: array<string, mixed>
     * }
     */
    public function execute(): array
    {
        $catalogoData = $this->catalogoAction->execute();
        $catalogoDim = $catalogoData['catalogo'];

        // Canales oficiales limpios desde dim_rutas (excluyendo números y asegurando 'SC')
        $canalesRaw = $catalogoData['canales'] ?? [];
        $canalesLimpios = [];
        foreach ($canalesRaw as $c) {
            $cNorm = strtoupper(trim((string) $c));
            if ($cNorm !== '' && !is_numeric($cNorm)) {
                $canalesLimpios[$cNorm] = true;
            }
        }
        $canalesLimpios['SC'] = true;
        $canales = array_keys($canalesLimpios);
        sort($canales);

        // Mapa auxiliar desde dim_rutas: solo para asignar canal y agrupar vendedor <-> ruta
        $dimPorRuta = [];
        $dimPorVendedor = [];
        foreach ($catalogoDim as $item) {
            $rUpper = strtoupper(trim((string) ($item['ruta'] ?? '')));
            $cUpper = strtoupper(trim((string) ($item['canal'] ?? 'SC')));
            if ($cUpper === '' || is_numeric($cUpper)) {
                $cUpper = 'SC';
            }
            $vClean = trim((string) preg_replace('/\s+/', ' ', (string) ($item['vendedor'] ?? '')));
            if ($rUpper !== '') {
                $dimPorRuta[$rUpper] = [
                    'canal' => $cUpper,
                    'vendedor' => $vClean !== '' ? $vClean : 'No Asignado',
                ];
            }
            if ($vClean !== '' && strtoupper($vClean) !== 'NO ASIGNADO') {
                $vKey = mb_strtolower($vClean);
                if (!isset($dimPorVendedor[$vKey])) {
                    $dimPorVendedor[$vKey] = ['canales' => [], 'rutas' => []];
                }
                $dimPorVendedor[$vKey]['canales'][$cUpper] = true;
                if ($rUpper !== '') {
                    $dimPorVendedor[$vKey]['rutas'][$rUpper] = true;
                }
            }
        }

        // Extraer rutas y vendedores estrictamente desde fact_ventas
        $catalogoArray = [];
        $catalogoVendedores = [];
        try {
            $paresFactVentas = DB::connection('supervisor')->table('fact_ventas')
                ->where(function ($q): void {
                    $q->where(function ($q1): void {
                        $q1->whereNotNull('ruta')->where(DB::raw("TRIM(ruta)"), '!=', '');
                    })->orWhere(function ($q2): void {
                        $q2->whereNotNull('vendedor')->where(DB::raw("TRIM(vendedor)"), '!=', '');
                    });
                })
                ->select([
                    DB::raw("TRIM(UPPER(COALESCE(ruta, ''))) as ruta"),
                    DB::raw("TRIM(COALESCE(vendedor, '')) as vendedor"),
                ])
                ->distinct()
                ->get();

            $rutasMap = [];
            $vendedoresMap = [];

            foreach ($paresFactVentas as $pf) {
                $rUpper = trim((string) ($pf->ruta ?? ''));
                $vClean = trim((string) preg_replace('/\s+/', ' ', (string) ($pf->vendedor ?? '')));
                $dimInfo = $rUpper !== '' ? ($dimPorRuta[$rUpper] ?? null) : null;
                $canalRuta = $dimInfo['canal'] ?? 'SC';

                if ($rUpper !== '') {
                    if (!isset($rutasMap[$rUpper])) {
                        $vRuta = ($dimInfo && $dimInfo['vendedor'] !== 'No Asignado')
                            ? $dimInfo['vendedor']
                            : ($vClean !== '' ? $vClean : 'No Asignado');
                        $rutasMap[$rUpper] = [
                            'ruta' => $rUpper,
                            'canal' => $canalRuta,
                            'vendedor' => $vRuta,
                        ];
                    } elseif ($rutasMap[$rUpper]['vendedor'] === 'No Asignado' && $vClean !== '') {
                        $rutasMap[$rUpper]['vendedor'] = $vClean;
                    }
                }

                if ($vClean !== '') {
                    $vKey = mb_strtolower($vClean);
                    if (!isset($vendedoresMap[$vKey])) {
                        $vendedoresMap[$vKey] = [
                            'vendedor' => $vClean,
                            'canales' => $dimPorVendedor[$vKey]['canales'] ?? [],
                            'rutas' => $dimPorVendedor[$vKey]['rutas'] ?? [],
                        ];
                    }
                    if ($rUpper !== '') {
                        $vendedoresMap[$vKey]['rutas'][$rUpper] = true;
                        $vendedoresMap[$vKey]['canales'][$canalRuta] = true;
                    }
                }
            }

            $catalogoArray = array_values($rutasMap);
            usort($catalogoArray, fn ($a, $b) => strcmp((string) ($a['ruta'] ?? ''), (string) ($b['ruta'] ?? '')));

            foreach ($vendedoresMap as $vItem) {
                $canalesV = array_keys($vItem['canales']);
                if (empty($canalesV)) {
                    $canalesV = ['SC'];
                } else {
                    sort($canalesV);
                }
                $rutasV = array_keys($vItem['rutas']);
                sort($rutasV);

                $catalogoVendedores[] = [
                    'vendedor' => $vItem['vendedor'],
                    'canal' => $canalesV[0] ?? 'SC',
                    'canales' => $canalesV,
                    'rutas' => $rutasV,
                ];
            }
            usort($catalogoVendedores, fn ($a, $b) => strcasecmp($a['vendedor'], $b['vendedor']));
        } catch (\Throwable $e) {
            // Fallback seguro en caso de error temporal de conexión
            $catalogoArray = $catalogoDim->toArray();
        }

        $catalogoRutas = collect($catalogoArray);

        // Última fecha registrada en fact_ventas con venta neta
        $maxFechaRaw = DB::connection('supervisor')->table('fact_ventas')
            ->where('monto_final', '!=', 0)
            ->max('fecha_norm');

        $maxFecha = $maxFechaRaw ?: date('Y-m-d');
        $carbonMax = Carbon::parse($maxFecha);
        $fechaCorte = $carbonMax->format('Y-m-d');
        $fechaInicio = $carbonMax->copy()->startOfMonth()->format('Y-m-d');
        $mesYm = $carbonMax->format('Y-m');

        // Meses disponibles
        $meses = $this->obtenerMesesDisponibles();

        // Días calendario y hábiles
        $diasCalendario = $this->calcularDiasHabiles($mesYm, $fechaCorte);

        return [
            'catalogo_rutas' => $catalogoRutas,
            'catalogo_vendedores' => $catalogoVendedores,
            'canales' => $canales,
            'meses' => $meses,
            'fecha_inicio' => $fechaInicio,
            'fecha_corte' => $fechaCorte,
            'mes' => $mesYm,
            'dias_calendario' => $diasCalendario,
        ];
    }

    /**
     * Obtiene la lista de meses disponibles a partir de fact_ventas y fact_metas.
     *
     * @return array<int, array{valor: string, etiqueta: string}>
     */
    private function obtenerMesesDisponibles(): array
    {
        $mesesNombres = [
            '01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril',
            '05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto',
            '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre',
        ];

        try {
            $ymVentas = DB::connection('supervisor')->table('fact_ventas')
                ->whereNotNull('fecha_norm')
                ->where('fecha_norm', '!=', '1900-01-01')
                ->selectRaw("DISTINCT DATE_FORMAT(fecha_norm, '%Y-%m') as ym")
                ->pluck('ym')
                ->filter()
                ->toArray();

            $mesesSet = array_unique($ymVentas);
            rsort($mesesSet);

            $resultado = [];
            foreach ($mesesSet as $ym) {
                $partes = explode('-', (string) $ym);
                if (count($partes) === 2) {
                    $nom = $mesesNombres[$partes[1]] ?? $partes[1];
                    $resultado[] = [
                        'valor' => $ym,
                        'etiqueta' => "{$nom} {$partes[0]}",
                    ];
                }
            }

            return $resultado;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Calcula los días hábiles del mes según dim_calendario_mensual y transcurridos.
     *
     * @param string $mesYm
     * @param string|null $fechaCorte
     * @return array{totales: int, transcurridos: int, restantes: int, cerrado: bool}
     */
    public function calcularDiasHabiles(string $mesYm, ?string $fechaCorte = null): array
    {
        try {
            $partes = explode('-', $mesYm);
            $anio = (int) ($partes[0] ?? date('Y'));
            $mes = (int) ($partes[1] ?? date('m'));
        } catch (\Throwable) {
            $anio = (int) date('Y');
            $mes = (int) date('m');
            $mesYm = sprintf('%04d-%02d', $anio, $mes);
        }

        $hoy = Carbon::today();
        $esMesCerrado = ($anio < $hoy->year) || ($anio === $hoy->year && $mes < $hoy->month);
        $esDiciembre2026 = ($mesYm === '2026-12');

        if ($esDiciembre2026) {
            // Excepción operativa Diciembre 2026: se trabaja hasta el 23 de diciembre (Lun-Sáb = 20 días hábiles)
            $inicioMesCal = Carbon::create($anio, $mes, 1);
            $finOperativoDic = Carbon::create($anio, $mes, 23);
            $diasTotales = 0;
            $cursorCal = $inicioMesCal->copy();
            while ($cursorCal->lte($finOperativoDic)) {
                if ($cursorCal->dayOfWeek !== Carbon::SUNDAY) {
                    $diasTotales++;
                }
                $cursorCal->addDay();
            }
            $diasTotales = max(1, $diasTotales);
        } else {
            $rowCal = DB::connection('supervisor')->table('dim_calendario_mensual')
                ->where('year', $anio)
                ->where('month', $mes)
                ->first();

            $diasTotalesRaw = $rowCal ? (int) ($rowCal->dias_habiles ?? 26) : 26;
            // Regla de negocio estándar del módulo: restar 2 días de contingencia
            $diasTotales = max(1, $diasTotalesRaw - 2);
        }

        $corteFiltro = $fechaCorte ?: $hoy->format('Y-m-d');
        $fInicio = "{$mesYm}-01";
        $fechaCierreMes = $esDiciembre2026 ? "{$mesYm}-23" : "{$mesYm}-28";

        if ($esMesCerrado && (!$fechaCorte || $fechaCorte >= $fechaCierreMes)) {
            $diasTranscurridos = $diasTotales;
            $diasRestantes = 0;
            $cerrado = true;
        } else {
            $rowOp = DB::connection('supervisor')->table('fact_ventas')
                ->where('fecha_norm', '>=', $fInicio)
                ->where('fecha_norm', '<=', $corteFiltro)
                ->where('monto_final', '>', 0)
                ->where(function ($q): void {
                    $q->whereNull('revertida')->orWhere('revertida', '!=', 'Si');
                })
                ->selectRaw('COUNT(DISTINCT fecha_norm) as dias_operados')
                ->first();

            $diasOperados = $rowOp ? (int) ($rowOp->dias_operados ?? 1) : 1;
            $diasTranscurridos = max(1, min($diasTotales, $diasOperados));
            $diasRestantes = max(0, $diasTotales - $diasTranscurridos);
            $cerrado = $esMesCerrado && ($diasRestantes === 0);
        }

        $pctLineal = $diasTotales > 0 ? round(($diasTranscurridos / $diasTotales) * 100, 1) : 0.0;

        return [
            'totales' => $diasTotales,
            'transcurridos' => $diasTranscurridos,
            'restantes' => $diasRestantes,
            'pct_lineal' => $pctLineal,
            'cerrado' => $cerrado,
        ];
    }
}

