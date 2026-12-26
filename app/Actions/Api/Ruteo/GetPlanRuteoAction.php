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

    /**
     * Retorna únicamente los pines ligeros (cliente_id, latitud, longitud) de pan_ruteo
     * para dibujar el mapa en Android.
     * Por defecto filtra los clientes del día de visita actual; si $todos = true, retorna
     * todos los clientes activos de la ruta.
     *
     * @return Collection<int, array{cliente_id: int, latitud: float, longitud: float}>
     */
    public function execute(User $user, bool $todos = false): Collection
    {
        $rutaUsuario = trim((string) ($user->ruta ?: $user->username));
        if ($rutaUsuario === '') {
            return collect();
        }

        $cleanRuta = strtoupper(trim((string) preg_replace('/\s+/', ' ', $rutaUsuario)));

        $query = DB::connection('supervisor')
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
            ->where('longitud', '!=', 0);

        if (!$todos) {
            $nowBolivia = Carbon::now('America/La_Paz');
            $dayOfWeekIso = (int) $nowBolivia->dayOfWeekIso;
            $diaActual = self::DIAS_MAP[$dayOfWeekIso] ?? 'Lunes';
            $diasVisitaObjetivo = $this->resolverDiasVisita($cleanRuta, $dayOfWeekIso, $diaActual);

            $variantesTodas = [];
            foreach ($diasVisitaObjetivo as $dia) {
                foreach ($this->obtenerVariantesDia((string) $dia) as $v) {
                    $variantesTodas[$v] = true;
                }
            }
            $variantesLista = array_keys($variantesTodas);

            if (!empty($variantesLista)) {
                $query->where(function ($q) use ($variantesLista): void {
                    $q->whereIn('dia_norm', $variantesLista)
                      ->orWhereIn('dia', $variantesLista);
                });
            }
        }

        return $query
            ->select(['cliente_id', 'latitud', 'longitud'])
            ->distinct()
            ->orderBy('cliente_id', 'asc')
            ->get()
            ->map(static fn (object $row): array => [
                'cliente_id' => (int) $row->cliente_id,
                'latitud' => (float) $row->latitud,
                'longitud' => (float) $row->longitud,
            ])
            ->values();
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

    /**
     * Retorna variantes con/sin tildes y mayúsculas/minúsculas para cotejar en pan_ruteo.
     *
     * @return array<int, string>
     */
    protected function obtenerVariantesDia(string $dia): array
    {
        $diaCanonical = ucfirst(mb_strtolower(trim($dia), 'UTF-8'));

        return match ($diaCanonical) {
            'Lunes' => ['Lunes', 'LUNES', 'lunes'],
            'Martes' => ['Martes', 'MARTES', 'martes'],
            'Miércoles', 'Miercoles' => ['Miercoles', 'Miércoles', 'MIERCOLES', 'MIÉRCOLES', 'miercoles', 'miércoles'],
            'Jueves' => ['Jueves', 'JUEVES', 'jueves'],
            'Viernes' => ['Viernes', 'VIERNES', 'viernes'],
            'Sábado', 'Sabado' => ['Sabado', 'Sábado', 'SABADO', 'SÁBADO', 'sabado', 'sábado'],
            'Domingo' => ['Domingo', 'DOMINGO', 'domingo'],
            default => [$dia, mb_strtoupper($dia, 'UTF-8'), mb_strtolower($dia, 'UTF-8')],
        };
    }
}
