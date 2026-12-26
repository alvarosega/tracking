<?php

declare(strict_types=1);

namespace App\Actions\Api\Fronteras;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GetFronteraRutaAction
{
    /**
     * Retorna exclusivamente el polígono de frontera oficial activo registrado en dim_fronteras_rutas.
     * No consulta pan_ruteo ni genera polígonos automáticos de respaldo.
     *
     * @return array<string, mixed>|null
     */
    public function execute(User $user, ?string $rutaParam = null): ?array
    {
        $ruta = !empty($rutaParam) ? trim($rutaParam) : trim((string) ($user->ruta ?: $user->username));
        if ($ruta === '') {
            return null;
        }

        $cleanRuta = strtoupper(trim((string) preg_replace('/\s+/', ' ', $ruta)));

        try {
            $row = DB::connection('supervisor')
                ->table('dim_fronteras_rutas as f')
                ->leftJoin('dim_rutas as r', DB::raw('TRIM(UPPER(f.ruta))'), '=', DB::raw('TRIM(UPPER(r.ruta))'))
                ->whereRaw('TRIM(UPPER(f.ruta)) = ?', [$cleanRuta])
                ->where('f.estado', 'ACTIVO')
                ->select([
                    'f.id',
                    'f.ruta',
                    DB::raw("COALESCE(TRIM(r.canal), TRIM(f.canal), 'TDB') as canal"),
                    'f.version',
                    'f.origen',
                    DB::raw('ST_AsGeoJSON(f.poligono) as geojson_str'),
                ])
                ->first();

            if ($row && !empty($row->geojson_str)) {
                return $this->formatFronteraResponse(
                    ruta: (string) $row->ruta,
                    canal: (string) $row->canal,
                    version: (int) $row->version,
                    origen: (string) $row->origen,
                    geojsonStr: (string) $row->geojson_str
                );
            }
        } catch (\Throwable $e) {
            Log::error("GetFronteraRutaAction dim_fronteras_rutas error for {$cleanRuta}: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Formatea la estructura del polígono para Retrofit y Google Maps en Android.
     *
     * @return array<string, mixed>|null
     */
    protected function formatFronteraResponse(
        string $ruta,
        string $canal,
        int $version,
        string $origen,
        string $geojsonStr
    ): ?array {
        $gj = json_decode($geojsonStr, true);
        if (!$gj || empty($gj['coordinates'][0])) {
            return null;
        }

        $puntos = [];
        foreach ($gj['coordinates'][0] as $pt) {
            $puntos[] = [
                'latitud' => (float) $pt[1],
                'longitud' => (float) $pt[0],
            ];
        }

        return [
            'ruta' => $ruta,
            'canal' => $canal,
            'version' => $version,
            'origen' => $origen,
            'total_puntos' => count($puntos),
            'puntos' => $puntos,
        ];
    }
}
