<?php

declare(strict_types=1);

namespace App\Actions\Api\Ediciones;

use App\Models\User;
use App\Services\SaneamientoAuditService;
use Illuminate\Support\Facades\DB;

class GetClientesEdicionAction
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

    public function __construct(
        protected SaneamientoAuditService $saneamientoAuditService
    ) {}

    /**
     * Retorna el listado ligero de clientes para el módulo de Ediciones.
     * Por defecto incluye únicamente clientes con alertas (datos incorrectos) o con alguna
     * edición registrada (PENDIENTE/APROBADO/RECHAZADO), excluyendo clientes sanos sin edición.
     *
     * @return array<int, array{
     *   cliente_id: int,
     *   nombre: string,
     *   dias_visita: array<int, string>,
     *   doble_visita: bool,
     *   latitud: float|null,
     *   longitud: float|null,
     *   estado_edicion: string,
     *   alertas: array<int, string>
     * }>
     */
    public function execute(User $user, ?string $diaParam = null, bool $incluirTodos = false): array
    {
        $rutaUsuario = trim((string) ($user->ruta ?: $user->username));
        if ($rutaUsuario === '') {
            return [];
        }

        $cleanRuta = strtoupper(trim((string) preg_replace('/\s+/', ' ', $rutaUsuario)));

        // Última edición registrada en saneamiento_base por cliente_id
        $latestEdits = DB::connection('supervisor')
            ->table('saneamiento_base')
            ->select('cliente_id', DB::raw('MAX(id) as max_id'))
            ->where('tipo_registro', 'EDICION')
            ->whereNotNull('cliente_id')
            ->groupBy('cliente_id');

        $rows = DB::connection('supervisor')
            ->table('pan_ruteo as p')
            ->leftJoinSub($latestEdits, 'latest_sb', function ($join): void {
                $join->on('p.cliente_id', '=', 'latest_sb.cliente_id');
            })
            ->leftJoin('saneamiento_base as sb', 'sb.id', '=', 'latest_sb.max_id')
            ->whereRaw('TRIM(UPPER(p.ruta)) = ?', [$cleanRuta])
            ->where(function ($q): void {
                $q->whereNull('p.estado')
                  ->orWhere('p.estado', '')
                  ->orWhereRaw("UPPER(TRIM(p.estado)) NOT IN ('INACTIVO', 'INACTIVA', 'BAJA', 'ELIMINADO')");
            })
            ->where('p.cliente_id', '>', 0)
            ->select([
                'p.cliente_id',
                'p.cliente',
                'p.cliente_norm',
                'p.dia',
                'p.dia_norm',
                'p.direccion',
                'p.celular',
                'p.telefono',
                'p.nit',
                'p.latitud',
                'p.longitud',
                'sb.id as sb_id',
                'sb.estado_revision as sb_estado',
                'sb.cliente as sb_cliente',
                'sb.direccion as sb_direccion',
                'sb.celular as sb_celular',
                'sb.telefono as sb_telefono',
                'sb.nit as sb_nit',
                'sb.latitude as sb_latitud',
                'sb.longitude as sb_longitud',
            ])
            ->orderBy('p.cliente_id', 'asc')
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $diaFiltroNorm = $diaParam !== null && trim($diaParam) !== ''
            ? $this->normalizarDia($diaParam)
            : null;

        // Agrupar filas por cliente_id para consolidar días de visita sin duplicar clientes
        $clientesMap = [];
        foreach ($rows as $row) {
            $cid = (int) $row->cliente_id;
            if (!isset($clientesMap[$cid])) {
                $estadoEdicion = !empty($row->sb_id)
                    ? strtoupper(trim((string) ($row->sb_estado ?: 'PENDIENTE')))
                    : 'SIN_EDICION';

                // Si la edición está PENDIENTE o APROBADA, evaluar alertas sobre los datos corregidos
                $usarEdicion = in_array($estadoEdicion, ['PENDIENTE', 'APROBADO', 'APROBADA'], true);

                $nombreFinal = ($usarEdicion && !empty(trim((string) ($row->sb_cliente ?? ''))))
                    ? trim((string) $row->sb_cliente)
                    : trim((string) ($row->cliente ?: ($row->cliente_norm ?: "Cliente #{$cid}")));

                $latFinal = ($usarEdicion && $row->sb_latitud !== null)
                    ? (float) $row->sb_latitud
                    : ($row->latitud !== null && (float) $row->latitud !== 0.0 ? (float) $row->latitud : null);

                $lngFinal = ($usarEdicion && $row->sb_longitud !== null)
                    ? (float) $row->sb_longitud
                    : ($row->longitud !== null && (float) $row->longitud !== 0.0 ? (float) $row->longitud : null);

                $auditInput = (object) [
                    'cliente' => $nombreFinal,
                    'direccion' => ($usarEdicion && $row->sb_direccion !== null) ? (string) $row->sb_direccion : (string) ($row->direccion ?? ''),
                    'celular' => ($usarEdicion && $row->sb_celular !== null) ? (string) $row->sb_celular : (string) ($row->celular ?? ''),
                    'telefono' => ($usarEdicion && $row->sb_telefono !== null) ? (string) $row->sb_telefono : (string) ($row->telefono ?? ''),
                    'nit' => ($usarEdicion && $row->sb_nit !== null) ? (string) $row->sb_nit : (string) ($row->nit ?? ''),
                    'latitud' => $latFinal,
                    'longitud' => $lngFinal,
                ];

                $audit = $this->saneamientoAuditService->audit($auditInput);

                $clientesMap[$cid] = [
                    'cliente_id' => $cid,
                    'nombre' => $nombreFinal,
                    'latitud' => $latFinal,
                    'longitud' => $lngFinal,
                    'estado_edicion' => $estadoEdicion,
                    'alertas' => $audit['alertas'],
                    'dias_set' => [],
                ];
            }

            $rawDia = trim((string) ($row->dia_norm ?: $row->dia ?: ''));
            foreach ($this->extraerDiasNormalizados($rawDia) as $dn) {
                $clientesMap[$cid]['dias_set'][$dn] = true;
            }
        }

        $resultado = [];
        foreach ($clientesMap as $info) {
            if ($diaFiltroNorm !== null && !isset($info['dias_set'][$diaFiltroNorm])) {
                continue;
            }
            $tieneAlertas = !empty($info['alertas']);
            $fueEditado = ($info['estado_edicion'] !== 'SIN_EDICION');
            if (!$incluirTodos && !$tieneAlertas && !$fueEditado) {
                continue;
            }

            $diasVisita = $this->formatearDiasOrdenados(array_keys($info['dias_set']));

            $resultado[] = [
                'cliente_id' => $info['cliente_id'],
                'nombre' => $info['nombre'],
                'dias_visita' => $diasVisita,
                'doble_visita' => count($diasVisita) >= 2,
                'latitud' => $info['latitud'],
                'longitud' => $info['longitud'],
                'estado_edicion' => $info['estado_edicion'],
                'alertas' => $info['alertas'],
            ];
        }

        return $resultado;
    }

    /**
     * Nivel 1 (pantalla principal): devuelve únicamente contadores para el badge/alerta.
     *
     * @return array{total_con_alertas: int, total_pendientes: int, total_aprobados: int, total_rechazados: int}
     */
    public function resumen(User $user): array
    {
        $clientes = $this->execute($user, null, false);

        $conAlertas = 0;
        $pendientes = 0;
        $aprobados = 0;
        $rechazados = 0;

        foreach ($clientes as $c) {
            if (!empty($c['alertas'])) {
                $conAlertas++;
            }
            match ($c['estado_edicion']) {
                'PENDIENTE' => $pendientes++,
                'APROBADO', 'APROBADA' => $aprobados++,
                'RECHAZADO', 'RECHAZADA' => $rechazados++,
                default => null,
            };
        }

        return [
            'total_con_alertas' => $conAlertas,
            'total_pendientes' => $pendientes,
            'total_aprobados' => $aprobados,
            'total_rechazados' => $rechazados,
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
            $norm = $this->normalizarDia($parte);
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

    protected function normalizarDia(string $dia): string
    {
        return strtoupper(str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'Á', 'É', 'Í', 'Ó', 'Ú'],
            ['A', 'E', 'I', 'O', 'U', 'A', 'E', 'I', 'O', 'U'],
            trim($dia)
        ));
    }
}
