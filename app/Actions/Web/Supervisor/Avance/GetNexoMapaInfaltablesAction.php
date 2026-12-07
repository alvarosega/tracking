<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Avance;

use App\Services\Avance\ParetoGeograficoService;
use Carbon\Carbon;

class GetNexoMapaInfaltablesAction
{
    public function __construct(
        private readonly ParetoGeograficoService $paretoGeoService,
        private readonly GetAvanceClientesRutaAction $clientesRutaAction,
        private readonly GetAvanceClienteDetalleFechasAction $clienteDetalleAction
    ) {}

    /**
     * Lista clientes del padrón geocodificado (todos los canales) filtrados por canal/ruta/día/búsqueda
     * para el selector del Mapa de Infaltables.
     *
     * @param array<int, string> $canales
     * @param array<int, string> $rutas
     * @param array<int, string> $dias
     * @return array{
     *   total_match: int,
     *   clientes: array<int, array<string, mixed>>
     * }
     */
    public function listarClientes(
        array $canales = [],
        array $rutas = [],
        array $dias = [],
        string $busqueda = '',
        ?int $clienteIdPrioritario = null,
        int $limite = 400
    ): array {
        $geo = $this->paretoGeoService->getGeoIndex();
        $canalesNorm = array_values(array_filter(array_map(static fn ($c) => strtoupper(trim((string) $c)), $canales)));
        $rutasNorm = array_values(array_filter(array_map(static fn ($r) => strtoupper(trim((string) $r)), $rutas)));
        $diasNorm = array_values(array_filter(array_map(static fn ($d) => self::normalizarDia((string) $d), $dias)));
        $q = mb_strtolower(trim($busqueda));

        $filtrados = [];
        $prioritarioEncontrado = false;

        foreach ($geo['clientes'] as $cli) {
            $cid = (int) $cli['cliente_id'];
            $esPrioritario = ($clienteIdPrioritario !== null && $cid === $clienteIdPrioritario);

            if (!$esPrioritario) {
                if (!empty($canalesNorm) && !in_array(strtoupper((string) $cli['canal']), $canalesNorm, true)) {
                    continue;
                }
                if (!empty($rutasNorm) && !in_array(strtoupper((string) $cli['ruta']), $rutasNorm, true)) {
                    continue;
                }
                if (!empty($diasNorm) && !in_array(self::normalizarDia((string) $cli['dia_visita']), $diasNorm, true)) {
                    continue;
                }
                if ($q !== '') {
                    $matchId = str_contains((string) $cid, $q);
                    $matchNombre = str_contains(mb_strtolower((string) $cli['cliente']), $q);
                    $matchRuta = str_contains(mb_strtolower((string) $cli['ruta']), $q);
                    $matchVend = str_contains(mb_strtolower((string) $cli['vendedor']), $q);
                    if (!$matchId && !$matchNombre && !$matchRuta && !$matchVend) {
                        continue;
                    }
                }
            } else {
                $prioritarioEncontrado = true;
            }

            $filtrados[] = $cli;
        }

        usort($filtrados, static function ($a, $b) use ($clienteIdPrioritario): int {
            if ($clienteIdPrioritario !== null) {
                $aP = ((int) $a['cliente_id'] === $clienteIdPrioritario) ? 0 : 1;
                $bP = ((int) $b['cliente_id'] === $clienteIdPrioritario) ? 0 : 1;
                if ($aP !== $bP) {
                    return $aP <=> $bP;
                }
            }
            $cmpGeo = ((int) !empty($b['geo_valido'])) <=> ((int) !empty($a['geo_valido']));
            if ($cmpGeo !== 0) {
                return $cmpGeo;
            }
            $cmpRuta = strnatcasecmp((string) $a['ruta'], (string) $b['ruta']);
            if ($cmpRuta !== 0) {
                return $cmpRuta;
            }
            return strnatcasecmp((string) $a['cliente'], (string) $b['cliente']);
        });

        $totalMatch = count($filtrados);
        $slice = array_slice($filtrados, 0, max(50, $limite));

        if ($clienteIdPrioritario !== null && !$prioritarioEncontrado && isset($geo['clientes'][$clienteIdPrioritario])) {
            array_unshift($slice, $geo['clientes'][$clienteIdPrioritario]);
        }

        return [
            'total_match' => $totalMatch,
            'clientes' => $slice,
        ];
    }

    /**
     * Calcula el mapa justificativo completo de Infaltables para un cliente y radio dado:
     * - Coordenadas del cliente objetivo y círculo de radio (m)
     * - Vecinos de todos los canales dentro del radio con compras del mes anterior cerrado
     * - Ranking Pareto por penetración (clientes vecinos -> unidades -> monto Bs)
     * - Cruce exacto con el Hábito propio del cliente y su Cuota Objetivo para indicar qué SKUs entran como Infaltables
     *
     * @return array<string, mixed>
     */
    public function analizarCliente(
        int $clienteId,
        ?string $fechaCorte = null,
        int $radioMetros = ParetoGeograficoService::RADIO_DEFAULT_METROS,
        ?string $rutaOverride = null
    ): array {
        $fechaCorte = $fechaCorte && trim($fechaCorte) !== ''
            ? Carbon::parse($fechaCorte)->format('Y-m-d')
            : Carbon::now()->format('Y-m-d');
        $fechaInicio = Carbon::parse($fechaCorte)->startOfMonth()->format('Y-m-d');
        $radioMetros = max(200, min(5000, $radioMetros));

        $geo = $this->paretoGeoService->getGeoIndex();
        $cliGeo = $geo['clientes'][$clienteId] ?? null;
        $rutaCli = strtoupper(trim((string) ($rutaOverride ?: ($cliGeo['ruta'] ?? ''))));

        $paretoRes = $this->paretoGeoService->obtenerParetoCliente(
            clienteId: $clienteId,
            fechaCorte: $fechaCorte,
            rutaFallback: $rutaCli !== '' ? $rutaCli : null,
            radioMetros: $radioMetros,
            incluirDetalleVecinos: true
        );

        $ventasMesAnt = $this->paretoGeoService->getVentasMesAnterior($fechaCorte);
        $comprasCliMesAnt = $ventasMesAnt['por_cliente'][$clienteId] ?? [];
        $totCliMesAnt = $ventasMesAnt['totales_cliente'][$clienteId] ?? ['monto' => 0.0, 'cantidad' => 0, 'skus' => 0];

        // Obtener cuota_objetivo exacta del cliente y sus hábitos propios (igual que Coberturas Core)
        $cuotaObjetivo = 150.0;
        $habitosKeys = [];
        $subtotalHabito = 0.0;
        $totalSkusHabito = 0;
        $productosMatriz = [];

        if ($rutaCli !== '') {
            try {
                $rutaData = $this->clientesRutaAction->execute(
                    ruta: $rutaCli,
                    kpiClave: 'cob_core',
                    fechaInicio: $fechaInicio,
                    fechaCorte: $fechaCorte
                );
                foreach ($rutaData['clientes'] ?? [] as $cRow) {
                    if ((int) ($cRow['cliente_id'] ?? 0) === $clienteId) {
                        $cuotaObjetivo = max(0.0, (float) ($cRow['cuota_objetivo'] ?? 150.0));
                        break;
                    }
                }

                $detalleCli = $this->clienteDetalleAction->execute(
                    clienteId: $clienteId,
                    ruta: $rutaCli,
                    fechaInicio: $fechaInicio,
                    fechaCorte: $fechaCorte,
                    kpiClave: 'cob_core',
                    cuotaObjetivo: $cuotaObjetivo,
                    diaVisita: $cliGeo['dia_visita'] ?? null
                );

                $cantVecinosPorProducto = [];
                foreach ($paretoRes['vecinos'] ?? [] as $vecino) {
                    foreach ($vecino['productos_cantidades'] ?? [] as $vPk => $vCant) {
                        $cantVecinosPorProducto[$vPk] = ($cantVecinosPorProducto[$vPk] ?? 0) + (int) $vCant;
                    }
                }

                foreach ($detalleCli['productos'] ?? [] as $prod) {
                    $cantSug = (int) ($prod['cant_sugerida'] ?? 0);
                    $cantMtd = (int) ($prod['total_cantidad_mes_actual'] ?? 0);
                    $montoMtd = round((float) ($prod['total_bs_mes_actual'] ?? 0.0), 2);
                    $esPareto = (bool) ($prod['es_core_pareto'] ?? false);
                    $pNom = trim((string) ($prod['producto'] ?? ''));
                    $pk = $pNom !== '' ? mb_strtoupper($pNom) : mb_strtoupper(trim((string) ($prod['codigo'] ?? '')));
                    $montoSug = round((float) ($prod['monto_sugerido'] ?? 0.0), 2);

                    if ($cantSug > 0 && !$esPareto && $pk !== '') {
                        $habitosKeys[$pk] = [
                            'cant_sugerida' => $cantSug,
                            'monto_sugerido' => $montoSug,
                        ];
                        $subtotalHabito = round($subtotalHabito + $montoSug, 2);
                        $totalSkusHabito++;
                    }

                    if ($cantSug > 0 || $cantMtd > 0) {
                        if ($cantSug > 0) {
                            $tipo = $esPareto ? 'infaltable' : 'habito';
                            $estado = $esPareto ? 'Infaltable (PPA)' : 'Hábito de compra';
                            $ordenGrupo = $esPareto ? 2 : 1;
                            $pctAvance = $montoSug > 0.0
                                ? round((min($montoMtd, $montoSug) / $montoSug) * 100.0, 1)
                                : ($cantSug > 0 ? round(($cantMtd / $cantSug) * 100.0, 1) : 0.0);
                        } else {
                            $tipo = 'ampliacion';
                            $estado = 'Ampliación de Portafolio';
                            $ordenGrupo = 3;
                            $pctAvance = 0.0;
                        }

                        $paretoRef = ($pk !== '' && isset($paretoRes['pareto'][$pk])) ? $paretoRes['pareto'][$pk] : null;
                        $productosMatriz[] = [
                            '_orden' => $ordenGrupo,
                            'pKey' => $pk,
                            'producto' => $pNom !== '' ? $pNom : (string) ($prod['codigo'] ?? ''),
                            'tipo' => $tipo,
                            'estado' => $estado,
                            'cant_sugerida' => $cantSug,
                            'monto_sugerido' => $montoSug,
                            'cant_mtd' => $cantMtd,
                            'monto_mtd' => $montoMtd,
                            'pct_avance' => $pctAvance,
                            'en_pareto' => $paretoRef !== null,
                            'vecinos_count' => $paretoRef ? (int) ($paretoRef['clientes_count'] ?? 0) : 0,
                            'vecinos_cantidad' => $paretoRef
                                ? (int) ($paretoRef['total_cantidad'] ?? 0)
                                : (int) ($cantVecinosPorProducto[$pk] ?? 0),
                            'pct_penetracion' => $paretoRef ? (float) ($paretoRef['pct_penetracion'] ?? 0.0) : 0.0,
                        ];
                    }
                }

                usort($productosMatriz, static function (array $a, array $b): int {
                    if ($a['_orden'] !== $b['_orden']) {
                        return $a['_orden'] <=> $b['_orden'];
                    }
                    if ($a['monto_sugerido'] !== $b['monto_sugerido']) {
                        return $b['monto_sugerido'] <=> $a['monto_sugerido'];
                    }
                    if ($a['monto_mtd'] !== $b['monto_mtd']) {
                        return $b['monto_mtd'] <=> $a['monto_mtd'];
                    }
                    return strnatcasecmp($a['producto'], $b['producto']);
                });

                $productosMatriz = array_map(static function (array $item): array {
                    unset($item['_orden']);
                    return $item;
                }, $productosMatriz);
            } catch (\Throwable) {
                // Fallback seguro si no existe metadata de ruta
            }
        }

        // Simular asignación de Infaltable (PPA): cubrir hasta 115% de cuotaObjetivo (margen comercial +15%, mínimo 15% Infaltable)
        // Ajustando unidades (1 a 4 u) con techo estricto ~118%.
        $subtotalSimulado = $subtotalHabito;
        $metaSugeridaBs = round($cuotaObjetivo * 1.15, 2);
        $brechaAntesInfaltables = round(max($metaSugeridaBs - $subtotalHabito, $cuotaObjetivo * 0.15), 2);
        $techoTotalSugerido = round($cuotaObjetivo * 1.18, 2);
        $totalInfaltablesBs = 0.0;
        $totalInfaltablesSkus = 0;

        $paretoListado = [];
        foreach ($paretoRes['pareto'] as $pKey => $pInfo) {
            $precio = (float) ($pInfo['precio'] ?? 0.0);
            $compraPropia = $comprasCliMesAnt[$pKey] ?? null;
            $esHabito = isset($habitosKeys[$pKey]);

            $estadoEnPedido = 'CUBIERTO_CUOTA';
            $cantSugerida = 0;
            $montoSugerido = 0.0;

            if ($esHabito) {
                $estadoEnPedido = 'HABITO';
                $cantSugerida = (int) $habitosKeys[$pKey]['cant_sugerida'];
                $montoSugerido = (float) $habitosKeys[$pKey]['monto_sugerido'];
            } elseif ($totalInfaltablesBs < $brechaAntesInfaltables && $precio > 0.0) {
                $restanteInf = max(0.0, $brechaAntesInfaltables - $totalInfaltablesBs);
                $margenTecho = max(0.0, $techoTotalSugerido - $subtotalSimulado);
                $cantIdeal = min(4, max(1, (int) ceil($restanteInf / $precio)));
                $puedeAgregar = true;

                if (($cantIdeal * $precio) > $margenTecho) {
                    $cantEnTecho = (int) floor($margenTecho / $precio);
                    if ($cantEnTecho >= 1) {
                        $cantIdeal = min($cantIdeal, $cantEnTecho);
                    } elseif ($totalInfaltablesSkus > 0) {
                        $puedeAgregar = false;
                    } else {
                        $cantIdeal = 1;
                    }
                }

                if ($puedeAgregar) {
                    $estadoEnPedido = 'INFALTABLE';
                    $cantSugerida = $cantIdeal;
                    $montoSugerido = round($cantIdeal * $precio, 2);
                    $subtotalSimulado = round($subtotalSimulado + $montoSugerido, 2);
                    $totalInfaltablesBs = round($totalInfaltablesBs + $montoSugerido, 2);
                    $totalInfaltablesSkus++;
                }
            }

            $canalesProd = [];
            foreach (($pInfo['canales'] ?? []) as $canalCod => $cnt) {
                $canalesProd[] = ['canal' => (string) $canalCod, 'clientes' => (int) $cnt];
            }
            usort($canalesProd, static fn ($a, $b) => $b['clientes'] <=> $a['clientes']);

            $paretoListado[] = [
                'rank' => (int) ($pInfo['rank'] ?? 0),
                'pKey' => (string) $pKey,
                'producto' => (string) ($pInfo['producto'] ?? ''),
                'codigo' => (string) ($pInfo['codigo'] ?? ''),
                'categoria' => (string) ($pInfo['categoria'] ?? ''),
                'clientes_count' => (int) ($pInfo['clientes_count'] ?? 0),
                'pct_penetracion' => (float) ($pInfo['pct_penetracion'] ?? 0.0),
                'total_cantidad' => (int) ($pInfo['total_cantidad'] ?? 0),
                'total_monto' => round((float) ($pInfo['total_monto'] ?? 0.0), 2),
                'pct_monto' => (float) ($pInfo['pct_monto'] ?? 0.0),
                'pct_monto_acum' => (float) ($pInfo['pct_monto_acum'] ?? 0.0),
                'precio' => $precio,
                'canales' => $canalesProd,
                'cliente_compro_mes_anterior' => $compraPropia !== null,
                'cliente_monto_mes_anterior' => $compraPropia !== null ? round((float) $compraPropia['monto'], 2) : 0.0,
                'cliente_cantidad_mes_anterior' => $compraPropia !== null ? (int) $compraPropia['cantidad'] : 0,
                'estado_en_pedido' => $estadoEnPedido,
                'cant_sugerida' => $cantSugerida,
                'monto_sugerido' => $montoSugerido,
            ];
        }

        return [
            'fecha_corte' => $fechaCorte,
            'mes_anterior' => $paretoRes['mes_anterior'],
            'radio_metros' => $paretoRes['radio_metros'],
            'origen' => $paretoRes['origen'],
            'cliente' => $cliGeo ? array_merge($cliGeo, [
                'monto_mes_anterior' => round((float) $totCliMesAnt['monto'], 2),
                'cantidad_mes_anterior' => (int) $totCliMesAnt['cantidad'],
                'skus_mes_anterior' => (int) $totCliMesAnt['skus'],
            ]) : null,
            'resumen' => [
                'vecinos_total' => (int) $paretoRes['vecinos_total'],
                'vecinos_con_compra' => (int) $paretoRes['vecinos_con_compra'],
                'productos_pareto_total' => count($paretoListado),
                'cuota_objetivo' => round($cuotaObjetivo, 2),
                'habito_bs' => round($subtotalHabito, 2),
                'habito_skus' => $totalSkusHabito,
                'brecha_antes_infaltables' => $brechaAntesInfaltables,
                'infaltables_bs' => round($totalInfaltablesBs, 2),
                'infaltables_skus' => $totalInfaltablesSkus,
                'sugerido_total_bs' => round($subtotalSimulado, 2),
            ],
            'canales_resumen' => $paretoRes['canales_resumen'],
            'vecinos' => $paretoRes['vecinos'],
            'pareto' => $paretoListado,
            'productos_matriz' => $productosMatriz,
        ];
    }

    private static function normalizarDia(string $dia): string
    {
        $d = strtoupper(trim($dia));
        return strtr($d, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);
    }
}
