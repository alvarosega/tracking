<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\AltasEdiciones;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class GetClientesCercanosAltasAction
{
    private const DEFAULT_RADIO_METROS = 200;
    private const DISTANCIA_PROXIMIDAD_CRITICA = 20.0;

    /**
     * Busca todos los clientes existentes en pan_ruteo (de cualquier ruta) y altas pendientes en 200m a la redonda,
     * detectando coincidencias de nombre, teléfono, NIT o proximidad extrema para evitar clientes duplicados.
     *
     * @param array<string, mixed> $params
     * @return array{
     *     success: bool,
     *     centro: array{latitud: float, longitud: float, radio: int},
     *     total_cercanos: int,
     *     tiene_duplicados: bool,
     *     alertas_duplicidad: array<int, string>,
     *     clientes_cercanos: array<int, array<string, mixed>>
     * }
     */
    public function execute(array $params): array
    {
        $lat = (float) $params['latitud'];
        $lng = (float) $params['longitud'];
        $radio = isset($params['radio']) ? max(10, min(1000, (int) $params['radio'])) : self::DEFAULT_RADIO_METROS;
        $excludeId = isset($params['exclude_id']) ? (int) $params['exclude_id'] : null;
        $canalFiltro = strtoupper(trim((string) ($params['canal'] ?? '')));
        if ($canalFiltro === 'TODOS') {
            $canalFiltro = '';
        }

        $candidatoNombre = isset($params['cliente']) ? trim((string) $params['cliente']) : '';
        $candidatoCelular = $this->cleanDigits($params['celular'] ?? null);
        $candidatoTelefono = $this->cleanDigits($params['telefono'] ?? null);
        $candidatoNit = $this->cleanDigits($params['nit'] ?? null);

        // Mapa ruta -> canal desde dim_rutas para etiquetar todos los resultados
        $rutaCanalMap = [];
        try {
            $dimRows = DB::connection('supervisor')->table('dim_rutas')
                ->whereNotNull('ruta')
                ->select(['ruta', 'canal'])
                ->get();
            foreach ($dimRows as $dr) {
                $rKey = strtoupper(trim((string) $dr->ruta));
                $cVal = strtoupper(trim((string) ($dr->canal ?? '')));
                if ($rKey !== '' && $cVal !== '') {
                    $rutaCanalMap[$rKey] = $cVal;
                }
            }
        } catch (\Throwable) {
            // Continuar con mapa vacío
        }

        $resolverCanal = static function (?string $ruta) use ($rutaCanalMap): string {
            $rKey = strtoupper(trim((string) $ruta));
            if ($rKey === '') {
                return 'SIN CANAL';
            }
            if (isset($rutaCanalMap[$rKey])) {
                return $rutaCanalMap[$rKey];
            }
            foreach (['TDB', 'MAY', 'PRT', 'HOR', 'MOD', 'SUP'] as $pref) {
                if (str_starts_with($rKey, $pref)) {
                    return $pref;
                }
            }
            return 'OTRO';
        };

        // 1. Optimización por Caja Delimitadora (Bounding Box) antes de Haversine
        $deltaLat = ($radio + 150) / 111139.0;
        $cosLat = cos(deg2rad($lat));
        $deltaLng = ($radio + 150) / (111139.0 * ($cosLat != 0 ? abs($cosLat) : 1));

        $haversineFormula = "(6371000 * 2 * ASIN(SQRT(
            POWER(SIN(RADIANS(latitud - {$lat}) / 2), 2) +
            COS(RADIANS({$lat})) * COS(RADIANS(latitud)) *
            POWER(SIN(RADIANS(longitud - {$lng}) / 2), 2)
        )))";

        // 2. Consulta en pan_ruteo: TODOS LOS CLIENTES DE CUALQUIER RUTA
        $clientesRaw = DB::connection('supervisor')
            ->table('pan_ruteo')
            ->whereNotNull('latitud')
            ->whereNotNull('longitud')
            ->where('latitud', '!=', 0)
            ->whereBetween('latitud', [$lat - $deltaLat, $lat + $deltaLat])
            ->whereBetween('longitud', [$lng - $deltaLng, $lng + $deltaLng])
            ->select([
                'id',
                'cliente_id',
                DB::raw("COALESCE(NULLIF(cliente, ''), cliente_norm, 'Cliente Sin Nombre') as cliente"),
                'cliente_norm',
                'nombre_factura',
                'nit',
                'ci',
                'ruta',
                'vendedor',
                DB::raw("COALESCE(TRIM(dia_norm), TRIM(dia), 'SIN DIA') as dia"),
                'direccion',
                'referencia',
                'tipo_negocio',
                DB::raw("COALESCE(NULLIF(celular, ''), telefono) as celular"),
                'telefono',
                DB::raw("COALESCE(NULLIF(estado, ''), 'Activo') as estado"),
                'latitud',
                'longitud',
                DB::raw("ROUND({$haversineFormula}) AS distancia_metros"),
            ])
            ->having('distancia_metros', '<=', $radio)
            ->orderBy('distancia_metros', 'ASC')
            ->get();

        // Deduplicar en memoria por cliente_id para soportar clientes con múltiples días de visita
        $clientesQuery = $clientesRaw->unique('cliente_id');
        $cidsEnRadio = $clientesQuery->pluck('cliente_id')->filter()->map(fn ($id) => (int) $id)->all();

        // 2.5. Búsqueda GLOBAL en todo pan_ruteo (todos los canales, fuera del radio de 200m)
        // para detectar coincidencias de NIT/CI o Teléfono/Celular sin importar distancia ni canal
        $clientesGlobalesFueraRadio = collect();
        $telsBuscar = array_values(array_unique(array_filter([
            ($candidatoCelular && strlen($candidatoCelular) >= 7) ? substr($candidatoCelular, -7) : null,
            ($candidatoTelefono && strlen($candidatoTelefono) >= 7) ? substr($candidatoTelefono, -7) : null,
        ])));
        $nitBuscar = ($candidatoNit && strlen($candidatoNit) >= 5 && !preg_match('/^0+$/', $candidatoNit))
            ? $candidatoNit
            : null;

        if (!empty($telsBuscar) || $nitBuscar !== null) {
            try {
                $globalQuery = DB::connection('supervisor')
                    ->table('pan_ruteo')
                    ->where(function ($q) use ($telsBuscar, $nitBuscar): void {
                        if ($nitBuscar !== null) {
                            $q->orWhere('nit', 'LIKE', "%{$nitBuscar}%")
                              ->orWhere('ci', 'LIKE', "%{$nitBuscar}%");
                        }
                        foreach ($telsBuscar as $tel7) {
                            $q->orWhere('celular', 'LIKE', "%{$tel7}%")
                              ->orWhere('telefono', 'LIKE', "%{$tel7}%");
                        }
                    });

                if (!empty($cidsEnRadio)) {
                    $globalQuery->whereNotIn('cliente_id', $cidsEnRadio);
                }

                $clientesGlobalesFueraRadio = $globalQuery
                    ->select([
                        'id',
                        'cliente_id',
                        DB::raw("COALESCE(NULLIF(cliente, ''), cliente_norm, 'Cliente Sin Nombre') as cliente"),
                        'cliente_norm',
                        'nombre_factura',
                        'nit',
                        'ci',
                        'ruta',
                        'vendedor',
                        DB::raw("COALESCE(TRIM(dia_norm), TRIM(dia), 'SIN DIA') as dia"),
                        'direccion',
                        'referencia',
                        'tipo_negocio',
                        DB::raw("COALESCE(NULLIF(celular, ''), telefono) as celular"),
                        'telefono',
                        DB::raw("COALESCE(NULLIF(estado, ''), 'Activo') as estado"),
                        'latitud',
                        'longitud',
                    ])
                    ->limit(60)
                    ->get()
                    ->unique('cliente_id');
            } catch (\Throwable) {
                $clientesGlobalesFueraRadio = collect();
            }
        }

        // Consultar fotografías registradas en visitas para todos los clientes encontrados (en radio + globales)
        $clienteIds = $clientesQuery->pluck('cliente_id')
            ->merge($clientesGlobalesFueraRadio->pluck('cliente_id'))
            ->filter()
            ->unique()
            ->toArray();
        $fotosVisitasMap = [];
        if (!empty($clienteIds)) {
            try {
                $visitasFotos = DB::connection('mysql')->table('visit_evidences as ve')
                    ->join('visitas as v', 've.visit_id', '=', 'v.id')
                    ->whereIn('v.client_id', $clienteIds)
                    ->whereNotNull('ve.photo_path')
                    ->where('ve.photo_path', '!=', '')
                    ->select([
                        'v.client_id',
                        DB::raw('COUNT(ve.id) as total_fotos'),
                        DB::raw("SUBSTRING_INDEX(GROUP_CONCAT(ve.photo_path ORDER BY COALESCE(ve.captured_at, v.visited_at) DESC, ve.id DESC SEPARATOR '###'), '###', 1) as ultima_foto"),
                        DB::raw('MAX(COALESCE(ve.captured_at, v.visited_at)) as ultima_fecha'),
                    ])
                    ->groupBy('v.client_id')
                    ->get();

                foreach ($visitasFotos as $vf) {
                    $rawPath = ltrim(str_replace('\\', '/', (string) $vf->ultima_foto), '/');
                    $url = '';
                    if ($rawPath !== '') {
                        if (str_starts_with($rawPath, 'http://') || str_starts_with($rawPath, 'https://')) {
                            $url = $rawPath;
                        } elseif (str_starts_with($rawPath, 'storage/')) {
                            $url = '/' . $rawPath;
                        } else {
                            $url = '/storage/' . $rawPath;
                        }
                    }

                    $fotosVisitasMap[(int) $vf->client_id] = [
                        'total_fotos' => (int) $vf->total_fotos,
                        'ultima_foto' => $url,
                        'ultima_fecha' => $vf->ultima_fecha ? date('d/m/Y H:i', strtotime((string) $vf->ultima_fecha)) : null,
                    ];
                }
            } catch (\Throwable $e) {
                // Silencioso si visitas no está accesible
            }
        }

        // 3. Consulta de Altas pendientes en saneamiento_base
        $haversineAltas = "(6371000 * 2 * ASIN(SQRT(
            POWER(SIN(RADIANS(latitude - {$lat}) / 2), 2) +
            COS(RADIANS({$lat})) * COS(RADIANS(latitude)) *
            POWER(SIN(RADIANS(longitude - {$lng}) / 2), 2)
        )))";

        $altasPendientesQuery = DB::connection('supervisor')
            ->table('saneamiento_base')
            ->where(function ($q): void {
                $q->where('tipo_registro', 'ALTA')
                  ->orWhere('tipo_registro', 'Alta');
            })
            ->where(function ($q): void {
                $q->where('estado_revision', 'PENDIENTE')
                  ->orWhere('estado_revision', 'Pendiente');
            })
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where('latitude', '!=', 0)
            ->whereBetween('latitude', [$lat - $deltaLat, $lat + $deltaLat])
            ->whereBetween('longitude', [$lng - $deltaLng, $lng + $deltaLng]);

        if ($excludeId) {
            $altasPendientesQuery->where('id', '!=', $excludeId);
        }

        $altasPendientes = $altasPendientesQuery
            ->select([
                DB::raw("NULL as cliente_id"),
                'id as saneamiento_id',
                'cliente',
                'route as ruta',
                'direccion',
                'referencia',
                'tipo_negocio',
                'celular',
                'telefono',
                'contacto',
                'nit',
                'nombre_factura',
                'zona',
                'lista_precios',
                'photo_path',
                'latitude as latitud',
                'longitude as longitud',
                DB::raw("ROUND({$haversineAltas}) AS distancia_metros"),
            ])
            ->having('distancia_metros', '<=', $radio)
            ->orderBy('distancia_metros', 'ASC')
            ->get();

        // 4. Comparación y Diagnóstico de Duplicidad
        $clientesCercanos = [];
        $alertasGlobales = [];

        foreach ($clientesQuery as $c) {
            $analisis = $this->analizarCoincidencias(
                candidatoNombre: $candidatoNombre,
                candidatoCelular: $candidatoCelular,
                candidatoTelefono: $candidatoTelefono,
                candidatoNit: $candidatoNit,
                clienteNombre: (string) $c->cliente,
                clienteCelular: (string) ($c->celular ?? ''),
                clienteTelefono: (string) ($c->telefono ?? ''),
                clienteNit: (string) ($c->nit ?? ''),
                distanciaMetros: (float) $c->distancia_metros,
                ruta: (string) $c->ruta
            );

            foreach ($analisis['alertas'] as $alerta) {
                $alertasGlobales[] = $alerta;
            }

            $cidInt = (int) $c->cliente_id;
            $fotoInfo = $fotosVisitasMap[$cidInt] ?? null;
            $canalCli = $resolverCanal((string) $c->ruta);

            $clientesCercanos[] = [
                'id' => (int) $c->id,
                'cliente_id' => $cidInt,
                'saneamiento_id' => null,
                'es_alta_pendiente' => false,
                'fuera_de_radio' => false,
                'cliente' => trim((string) $c->cliente),
                'cliente_norm' => trim((string) ($c->cliente_norm ?? '')),
                'nombre_factura' => trim((string) ($c->nombre_factura ?? '')),
                'nit' => trim((string) ($c->nit ?? '')),
                'ci' => trim((string) ($c->ci ?? '')),
                'ruta' => trim((string) $c->ruta),
                'canal' => $canalCli,
                'vendedor' => trim((string) ($c->vendedor ?? '')),
                'dia' => trim((string) ($c->dia ?? 'SIN DIA')),
                'tipo_negocio' => trim((string) ($c->tipo_negocio ?? '')),
                'direccion' => trim((string) ($c->direccion ?? '')),
                'referencia' => trim((string) ($c->referencia ?? '')),
                'celular' => trim((string) ($c->celular ?? '')),
                'telefono' => trim((string) ($c->telefono ?? '')),
                'contacto' => '',
                'zona' => '',
                'lista_precios' => '',
                'estado' => trim((string) ($c->estado ?? 'Activo')),
                'latitud' => (float) $c->latitud,
                'longitud' => (float) $c->longitud,
                'distancia_metros' => (int) $c->distancia_metros,
                'tiene_duplicidad' => !empty($analisis['coincidencias']),
                'coincidencias' => $analisis['coincidencias'],
                'alertas' => $analisis['alertas'],
                'fotos_count' => $fotoInfo ? (int) $fotoInfo['total_fotos'] : 0,
                'ultima_foto' => $fotoInfo['ultima_foto'] ?? null,
                'photo_url' => $fotoInfo['ultima_foto'] ?? null,
                'foto_fecha' => $fotoInfo['ultima_fecha'] ?? null,
            ];
        }

        // 4.5. Evaluar coincidencias GLOBALES fuera de radio (solo agregar si confirman NIT o Teléfono duplicado)
        foreach ($clientesGlobalesFueraRadio as $cg) {
            $latG = (float) ($cg->latitud ?? 0);
            $lngG = (float) ($cg->longitud ?? 0);
            $tieneGpsG = ($latG != 0.0 && $lngG != 0.0);
            $distG = $tieneGpsG ? $this->calcularDistanciaMetros($lat, $lng, $latG, $lngG) : 999999.0;

            $canalCliG = $resolverCanal((string) $cg->ruta);
            $nitRealG = trim((string) ($cg->nit ?: ($cg->ci ?? '')));
            $analisisG = $this->analizarCoincidencias(
                candidatoNombre: '',
                candidatoCelular: $candidatoCelular,
                candidatoTelefono: $candidatoTelefono,
                candidatoNit: $candidatoNit,
                clienteNombre: (string) $cg->cliente,
                clienteCelular: (string) ($cg->celular ?? ''),
                clienteTelefono: (string) ($cg->telefono ?? ''),
                clienteNit: $nitRealG,
                distanciaMetros: $distG,
                ruta: trim((string) $cg->ruta) . " ({$canalCliG})",
                esAltaPendiente: false,
                fueraDeRadio: true
            );

            if (empty($analisisG['coincidencias'])) {
                continue;
            }

            foreach ($analisisG['alertas'] as $alerta) {
                $alertasGlobales[] = $alerta;
            }

            $cidIntG = (int) $cg->cliente_id;
            $fotoInfoG = $fotosVisitasMap[$cidIntG] ?? null;

            $clientesCercanos[] = [
                'id' => (int) $cg->id,
                'cliente_id' => $cidIntG,
                'saneamiento_id' => null,
                'es_alta_pendiente' => false,
                'fuera_de_radio' => true,
                'cliente' => trim((string) $cg->cliente),
                'cliente_norm' => trim((string) ($cg->cliente_norm ?? '')),
                'nombre_factura' => trim((string) ($cg->nombre_factura ?? '')),
                'nit' => trim((string) ($cg->nit ?? '')),
                'ci' => trim((string) ($cg->ci ?? '')),
                'ruta' => trim((string) $cg->ruta),
                'canal' => $canalCliG,
                'vendedor' => trim((string) ($cg->vendedor ?? '')),
                'dia' => trim((string) ($cg->dia ?? 'SIN DIA')),
                'tipo_negocio' => trim((string) ($cg->tipo_negocio ?? '')),
                'direccion' => trim((string) ($cg->direccion ?? '')),
                'referencia' => trim((string) ($cg->referencia ?? '')),
                'celular' => trim((string) ($cg->celular ?? '')),
                'telefono' => trim((string) ($cg->telefono ?? '')),
                'contacto' => '',
                'zona' => '',
                'lista_precios' => '',
                'estado' => trim((string) ($cg->estado ?? 'Activo')),
                'latitud' => $latG,
                'longitud' => $lngG,
                'distancia_metros' => $tieneGpsG ? (int) round($distG) : null,
                'tiene_duplicidad' => true,
                'coincidencias' => $analisisG['coincidencias'],
                'alertas' => $analisisG['alertas'],
                'fotos_count' => $fotoInfoG ? (int) $fotoInfoG['total_fotos'] : 0,
                'ultima_foto' => $fotoInfoG['ultima_foto'] ?? null,
                'photo_url' => $fotoInfoG['ultima_foto'] ?? null,
                'foto_fecha' => $fotoInfoG['ultima_fecha'] ?? null,
            ];
        }

        foreach ($altasPendientes as $a) {
            $analisis = $this->analizarCoincidencias(
                candidatoNombre: $candidatoNombre,
                candidatoCelular: $candidatoCelular,
                candidatoTelefono: $candidatoTelefono,
                candidatoNit: $candidatoNit,
                clienteNombre: (string) $a->cliente,
                clienteCelular: (string) ($a->celular ?? ''),
                clienteTelefono: (string) ($a->telefono ?? ''),
                clienteNit: (string) ($a->nit ?? ''),
                distanciaMetros: (float) $a->distancia_metros,
                ruta: (string) $a->ruta,
                esAltaPendiente: true
            );

            foreach ($analisis['alertas'] as $alerta) {
                $alertasGlobales[] = $alerta;
            }

            $fotoUrl = null;
            if (!empty($a->photo_path)) {
                $rawPath = ltrim(str_replace('\\', '/', (string) $a->photo_path), '/');
                if (str_starts_with($rawPath, 'http://') || str_starts_with($rawPath, 'https://')) {
                    $fotoUrl = $rawPath;
                } elseif (str_starts_with($rawPath, 'storage/')) {
                    $fotoUrl = '/' . $rawPath;
                } else {
                    $fotoUrl = '/storage/' . $rawPath;
                }
            }

            $clientesCercanos[] = [
                'id' => (int) $a->saneamiento_id,
                'cliente_id' => null,
                'saneamiento_id' => (int) $a->saneamiento_id,
                'es_alta_pendiente' => true,
                'fuera_de_radio' => false,
                'cliente' => trim((string) $a->cliente) . ' (Alta en revisión)',
                'cliente_norm' => '',
                'nombre_factura' => trim((string) ($a->nombre_factura ?? '')),
                'nit' => trim((string) ($a->nit ?? '')),
                'ci' => '',
                'ruta' => trim((string) $a->ruta),
                'canal' => $resolverCanal((string) $a->ruta),
                'vendedor' => '',
                'dia' => 'PENDIENTE',
                'tipo_negocio' => trim((string) ($a->tipo_negocio ?? '')),
                'direccion' => trim((string) ($a->direccion ?? '')),
                'referencia' => trim((string) ($a->referencia ?? '')),
                'celular' => trim((string) ($a->celular ?? '')),
                'telefono' => trim((string) ($a->telefono ?? '')),
                'contacto' => trim((string) ($a->contacto ?? '')),
                'zona' => trim((string) ($a->zona ?? '')),
                'lista_precios' => trim((string) ($a->lista_precios ?? '')),
                'estado' => 'Alta en revisión',
                'latitud' => (float) $a->latitud,
                'longitud' => (float) $a->longitud,
                'distancia_metros' => (int) $a->distancia_metros,
                'tiene_duplicidad' => !empty($analisis['coincidencias']),
                'coincidencias' => $analisis['coincidencias'],
                'alertas' => $analisis['alertas'],
                'photo_path' => $a->photo_path,
                'photo_url' => $fotoUrl,
                'fotos_count' => $fotoUrl ? 1 : 0,
                'ultima_foto' => $fotoUrl,
                'foto_fecha' => null,
            ];
        }

        // Canales presentes en los resultados globales
        $canalesEncontrados = array_values(array_unique(array_filter(
            array_map(fn ($x) => (string) ($x['canal'] ?? ''), $clientesCercanos),
            fn ($c) => $c !== ''
        )));
        sort($canalesEncontrados);

        // Filtro opcional por canal (si el usuario decide acotar; por defecto es global)
        if ($canalFiltro !== '') {
            $clientesCercanos = array_values(array_filter(
                $clientesCercanos,
                fn ($x) => strtoupper((string) ($x['canal'] ?? '')) === $canalFiltro
            ));
            $alertasGlobales = [];
            foreach ($clientesCercanos as $item) {
                foreach ($item['alertas'] ?? [] as $al) {
                    $alertasGlobales[] = $al;
                }
            }
        }

        // Ordenar: primero los que tienen duplicidad, luego por distancia ascendente
        usort($clientesCercanos, function ($x, $y) {
            $dupX = !empty($x['tiene_duplicidad']) ? 0 : 1;
            $dupY = !empty($y['tiene_duplicidad']) ? 0 : 1;
            if ($dupX !== $dupY) {
                return $dupX <=> $dupY;
            }
            $dX = $x['distancia_metros'] ?? 9999999;
            $dY = $y['distancia_metros'] ?? 9999999;
            return $dX <=> $dY;
        });

        $totalGlobales = count(array_filter($clientesCercanos, fn ($x) => !empty($x['fuera_de_radio'])));
        $totalEnRadio = count($clientesCercanos) - $totalGlobales;

        return [
            'success' => true,
            'centro' => [
                'latitud' => $lat,
                'longitud' => $lng,
                'radio' => $radio,
            ],
            'alcance' => $canalFiltro === '' ? 'GLOBAL' : $canalFiltro,
            'total_cercanos' => count($clientesCercanos),
            'total_en_radio' => $totalEnRadio,
            'total_globales' => $totalGlobales,
            'canales_encontrados' => $canalesEncontrados,
            'tiene_duplicados' => !empty($alertasGlobales),
            'alertas_duplicidad' => array_values(array_unique($alertasGlobales)),
            'clientes_cercanos' => $clientesCercanos,
        ];
    }

    /**
     * @return array{coincidencias: array<int, string>, alertas: array<int, string>}
     */
    public function analizarCoincidencias(
        string $candidatoNombre,
        ?string $candidatoCelular,
        ?string $candidatoTelefono,
        ?string $candidatoNit,
        string $clienteNombre,
        string $clienteCelular,
        string $clienteTelefono,
        string $clienteNit,
        float $distanciaMetros,
        string $ruta,
        bool $esAltaPendiente = false,
        bool $fueraDeRadio = false
    ): array {
        $coincidencias = [];
        $alertas = [];
        $tipoPunto = $esAltaPendiente ? 'alta en revisión' : 'cliente registrado';

        // 1. Proximidad crítica (menos de 20 metros)
        if (!$fueraDeRadio && $distanciaMetros <= self::DISTANCIA_PROXIMIDAD_CRITICA) {
            $coincidencias[] = 'proximidad_extrema';
            $alertas[] = "Proximidad crítica: Hay un {$tipoPunto} ('{$clienteNombre}', Ruta {$ruta}) a solo " . round($distanciaMetros) . "m.";
        }

        // 2. Coincidencia de Nombre (solo dentro del radio)
        if (!$fueraDeRadio && $candidatoNombre !== '') {
            $similitud = $this->calcularSimilitudNombres($candidatoNombre, $clienteNombre);
            if ($similitud >= 80.0) {
                $coincidencias[] = 'nombre_similar';
                $alertas[] = "Nombre coincidente ({$similitud}%): Muy similar a '{$clienteNombre}' (Ruta {$ruta}, a " . round($distanciaMetros) . "m).";
            }
        }

        // 3. Coincidencia de Teléfono o Celular
        $targetCelular = $this->cleanDigits($clienteCelular);
        $targetTelefono = $this->cleanDigits($clienteTelefono);

        $matchCelular = false;
        if ($candidatoCelular && strlen($candidatoCelular) >= 7) {
            if ($candidatoCelular === $targetCelular || $candidatoCelular === $targetTelefono) {
                $matchCelular = true;
            }
        }
        if ($candidatoTelefono && strlen($candidatoTelefono) >= 7) {
            if ($candidatoTelefono === $targetCelular || $candidatoTelefono === $targetTelefono) {
                $matchCelular = true;
            }
        }

        if ($matchCelular) {
            $coincidencias[] = 'telefono_duplicado';
            $alertas[] = "Teléfono repetido: El contacto ya pertenece a '{$clienteNombre}' (Ruta {$ruta}).";
        }

        // 4. Coincidencia de NIT
        $targetNit = $this->cleanDigits($clienteNit);
        if ($candidatoNit && strlen($candidatoNit) >= 5 && $targetNit && strlen($targetNit) >= 5) {
            if ($candidatoNit === $targetNit && $candidatoNit !== '0') {
                $coincidencias[] = 'nit_duplicado';
                $alertas[] = "NIT repetido: El NIT {$candidatoNit} ya está registrado para '{$clienteNombre}' (Ruta {$ruta}).";
            }
        }

        return [
            'coincidencias' => $coincidencias,
            'alertas' => $alertas,
        ];
    }

    public function calcularSimilitudNombres(string $nombreA, string $nombreB): float
    {
        $normA = $this->normalizarTexto($nombreA);
        $normB = $this->normalizarTexto($nombreB);

        if ($normA === '' || $normB === '') {
            return 0.0;
        }

        if ($normA === $normB) {
            return 100.0;
        }

        similar_text($normA, $normB, $percent);

        $palabrasA = array_filter(explode(' ', $normA), fn($p) => mb_strlen($p) >= 3);
        $palabrasB = array_filter(explode(' ', $normB), fn($p) => mb_strlen($p) >= 3);

        if (!empty($palabrasA) && !empty($palabrasB)) {
            $interseccion = array_intersect($palabrasA, $palabrasB);
            $ratioA = count($interseccion) / count($palabrasA);
            $ratioB = count($interseccion) / count($palabrasB);

            if ($ratioA >= 0.75 || $ratioB >= 0.75) {
                $percent = max($percent, 85.0);
            }
        }

        return round((float) $percent, 1);
    }

    private function normalizarTexto(string $texto): string
    {
        $texto = mb_strtolower(trim($texto), 'UTF-8');
        $map = [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ä' => 'a', 'ë' => 'e', 'ï' => 'i', 'ö' => 'o', 'ü' => 'u',
            'ñ' => 'n',
        ];
        $texto = strtr($texto, $map);
        $texto = preg_replace('/[^a-z0-9\s]/', ' ', $texto) ?? '';
        return trim((string) preg_replace('/\s+/', ' ', $texto));
    }

    private function cleanDigits(?string $val): ?string
    {
        if ($val === null) {
            return null;
        }
        $digits = preg_replace('/[^0-9]/', '', $val);
        return ($digits !== '' && $digits !== null) ? $digits : null;
    }

    private function calcularDistanciaMetros(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        return $r * 2 * asin(min(1.0, sqrt($a)));
    }
}

