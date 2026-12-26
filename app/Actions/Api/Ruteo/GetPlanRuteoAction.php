<?php

declare(strict_types=1);

namespace App\Actions\Api\Ruteo;

use App\Models\RouteVisitDay;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GetPlanRuteoAction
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
     * Retorna los pines ligeros (cliente_id, latitud, longitud, doble_visita, dias_visita) desde pan_ruteo
     * para dibujar el mapa en Android.
     * Por defecto filtra los clientes del día de visita actual; si $todos = true, retorna
     * todos los clientes activos de la ruta sin duplicar pines.
     *
     * @return Collection<int, array{cliente_id: int, latitud: float, longitud: float, doble_visita: bool, dias_visita: array<int, string>}>
     */
    public function execute(User $user, bool $todos = false): Collection
    {
        $rutaUsuario = trim((string) ($user->ruta ?: $user->username));
        if ($rutaUsuario === '') {
            return collect();
        }

        $cleanRuta = strtoupper(trim((string) preg_replace('/\s+/', ' ', $rutaUsuario)));

        // 1. Obtener todas las filas activas de la ruta en pan_ruteo con coordenadas válidas
        $rows = DB::connection('supervisor')
            ->table('pan_ruteo')
            ->whereRaw('TRIM(UPPER(ruta)) = ?', [$cleanRuta])
            ->where(function ($q): void {
                $q->whereNull('estado')
                  ->orWhere('estado', '')
                  ->orWhereRaw("UPPER(TRIM(estado)) NOT IN ('INACTIVO', 'INACTIVA', 'BAJA', 'ELIMINADO')");
            })
            ->whereNotNull('latitud')
            ->whereNotNull('longitud')
            ->where('latitud', '!=', 0)
            ->where('longitud', '!=', 0)
            ->select(['cliente_id', 'latitud', 'longitud', 'dia', 'dia_norm'])
            ->orderBy('cliente_id', 'asc')
            ->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        // 2. Agrupar días distintos por cliente_id para detectar doble_visita (>= 2 días)
        $diasPorCliente = [];
        $coordsPorCliente = [];

        foreach ($rows as $row) {
            $cid = (int) $row->cliente_id;
            if (!isset($coordsPorCliente[$cid])) {
                $coordsPorCliente[$cid] = [
                    'latitud' => (float) $row->latitud,
                    'longitud' => (float) $row->longitud,
                ];
            }

            $rawDia = trim((string) ($row->dia_norm ?: $row->dia ?: ''));
            foreach ($this->extraerDiasNormalizados($rawDia) as $dNorm) {
                $diasPorCliente[$cid][$dNorm] = true;
            }
        }

        // 3. Si no se pidieron todos, filtrar clientes cuyo día coincida con los días de visita de hoy
        $diasObjetivoNorm = null;
        if (!$todos) {
            $nowBolivia = Carbon::now('America/La_Paz');
            $dayOfWeekIso = (int) $nowBolivia->dayOfWeekIso;
            $diaActual = self::DIAS_MAP[$dayOfWeekIso] ?? 'Lunes';
            $diasVisitaObjetivo = $this->resolverDiasVisita($cleanRuta, $dayOfWeekIso, $diaActual);

            $diasObjetivoNorm = [];
            foreach ($diasVisitaObjetivo as $dia) {
                foreach ($this->extraerDiasNormalizados((string) $dia) as $dNorm) {
                    $diasObjetivoNorm[$dNorm] = true;
                }
            }
        }

        $resultado = [];
        foreach ($coordsPorCliente as $cid => $coords) {
            $diasCliente = array_keys($diasPorCliente[$cid] ?? []);

            if ($diasObjetivoNorm !== null) {
                $coincideHoy = false;
                foreach ($diasCliente as $dCli) {
                    if (isset($diasObjetivoNorm[$dCli])) {
                        $coincideHoy = true;
                        break;
                    }
                }
                if (!$coincideHoy) {
                    continue;
                }
            }

            $diasFormateados = $this->formatearDiasOrdenados($diasCliente);

            $resultado[] = [
                'cliente_id' => $cid,
                'latitud' => $coords['latitud'],
                'longitud' => $coords['longitud'],
                'doble_visita' => count($diasFormateados) >= 2,
                'dias_visita' => $diasFormateados,
            ];
        }

        return collect($resultado);
    }

    /**
     * Ordena los días de lunes a domingo y los devuelve con formato legible (con tildes).
     *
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

    /**
     * Extrae uno o más días normalizados (sin tildes, mayúsculas) de un texto de día.
     *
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
            $norm = strtoupper(str_replace(
                ['á', 'é', 'í', 'ó', 'ú', 'Á', 'É', 'Í', 'Ó', 'Ú'],
                ['A', 'E', 'I', 'O', 'U', 'A', 'E', 'I', 'O', 'U'],
                trim($parte)
            ));

            if (in_array($norm, ['LUNES', 'MARTES', 'MIERCOLES', 'JUEVES', 'VIERNES', 'SABADO', 'DOMINGO'], true)) {
                $dias[$norm] = true;
            }
        }

        return array_keys($dias);
    }

    /**
     * Resuelve los días de visita de pan_ruteo configurados para la ruta en el día actual.
     *
     * @return array<int, string>
     */
    protected function resolverDiasVisita(string $cleanRuta, int $dayOfWeekIso, string $diaActual): array
    {
        try {
            $config = RouteVisitDay::query()
                ->whereRaw('TRIM(UPPER(route)) = ?', [$cleanRuta])
                ->where('day_of_week', $dayOfWeekIso)
                ->where('is_active', true)
                ->first();

            if ($config && !empty($config->dias_visita) && is_array($config->dias_visita)) {
                $diasFiltrados = array_values(array_filter(
                    $config->dias_visita,
                    static fn ($d): bool => !empty(trim((string) $d))
                ));

                if (!empty($diasFiltrados)) {
                    return $diasFiltrados;
                }
            }
        } catch (\Throwable $e) {
            Log::warning("GetPlanRuteoAction: no se pudo consultar route_visit_days para ruta {$cleanRuta}: " . $e->getMessage());
        }

        return [$diaActual];
    }
}
