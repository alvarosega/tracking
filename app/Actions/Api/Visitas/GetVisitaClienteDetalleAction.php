<?php

declare(strict_types=1);

namespace App\Actions\Api\Visitas;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GetVisitaClienteDetalleAction
{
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
     * Retorna los datos específicos de un cliente puntual al seleccionarlo en el mapa,
     * combinando información básica de pan_ruteo con el estado de visita de hoy.
     *
     * @return array<string, mixed>|null
     */
    public function execute(?User $user, int $clienteId): ?array
    {
        $rows = DB::connection('supervisor')
            ->table('pan_ruteo')
            ->where('cliente_id', $clienteId)
            ->select([
                'cliente_id',
                'cliente',
                'cliente_norm',
                'ruta',
                'dia',
                'dia_norm',
                'direccion',
                'referencia',
                'telefono',
                'celular',
                'contacto',
                'tipo_negocio',
                'territorio',
                'zona_venta',
                'nombre_factura',
                'nit',
                'estado',
                'latitud',
                'longitud',
            ])
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $base = $rows->first();
        $diasSet = [];
        foreach ($rows as $r) {
            $rawDia = trim((string) ($r->dia_norm ?: $r->dia ?: ''));
            foreach ($this->extraerDiasNormalizados($rawDia) as $dn) {
                $diasSet[$dn] = true;
            }
        }
        $diasVisita = $this->formatearDiasOrdenados(array_keys($diasSet));

        // Verificar si el cliente ya fue visitado hoy
        $todayBolivia = Carbon::now('America/La_Paz')->toDateString();
        $visitaHoy = null;
        try {
            $visitaHoy = DB::connection('mysql')
                ->table('visitas')
                ->where('client_id', $clienteId)
                ->whereDate('visited_at', $todayBolivia)
                ->orderByDesc('visited_at')
                ->first(['id', 'status', 'visited_at', 'comments']);
        } catch (\Throwable $e) {
            Log::warning("GetVisitaClienteDetalleAction visitas ({$clienteId}): " . $e->getMessage());
        }

        $nombre = trim((string) ($base->cliente ?: ($base->cliente_norm ?: "Cliente #{$clienteId}")));
        $zona = trim((string) ($base->territorio ?: ($base->zona_venta ?: '')));

        $cleanOpt = static fn (?string $v): ?string => ($v !== null && trim($v) !== '') ? trim($v) : null;

        return [
            'cliente_id' => $clienteId,
            'nombre' => $nombre,
            'ruta' => trim((string) ($base->ruta ?? '')),
            'estado' => trim((string) ($base->estado ?: 'Activo')),
            'tipo_negocio' => $cleanOpt($base->tipo_negocio ?? null),
            'zona' => $cleanOpt($zona),
            'direccion' => $cleanOpt($base->direccion ?? null),
            'referencia' => $cleanOpt($base->referencia ?? null),
            'contacto' => $cleanOpt($base->contacto ?? null),
            'telefono' => $cleanOpt($base->telefono ?? null),
            'celular' => $cleanOpt($base->celular ?? null),
            'nombre_factura' => $cleanOpt($base->nombre_factura ?? null),
            'nit' => $cleanOpt($base->nit ?? null),
            'latitud' => $base->latitud !== null ? (float) $base->latitud : null,
            'longitud' => $base->longitud !== null ? (float) $base->longitud : null,
            'dias_visita' => $diasVisita,
            'doble_visita' => count($diasVisita) >= 2,
            'is_visited' => $visitaHoy !== null,
            'visita_estado' => $visitaHoy ? (string) ($visitaHoy->status ?: 'VISITADO') : 'PENDIENTE',
            'visited_at' => $visitaHoy ? (string) $visitaHoy->visited_at : null,
        ];
    }

    /**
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
            if (isset(self::DIAS_ORDEN[$norm])) {
                $dias[$norm] = true;
            }
        }

        return array_keys($dias);
    }

    /**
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
}
