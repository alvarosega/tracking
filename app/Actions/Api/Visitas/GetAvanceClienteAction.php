<?php

declare(strict_types=1);

namespace App\Actions\Api\Visitas;

use App\Models\User;
use App\Services\Shared\AvanceComercialService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class GetAvanceClienteAction
{
    public function __construct(
        protected AvanceComercialService $avanceComercialService
    ) {}

    /**
     * Devuelve objetivo_al_dia y venta_acumulada de un cliente específico usando la Web Action oficial.
     *
     * @return array{status: string, cliente_id: int, objetivo_al_dia: float, venta_acumulada: float}
     */
    public function execute(?User $user, int $clienteId, ?string $rutaReq = null, ?string $fechaCorteParam = null): array
    {
        $clienteRow = DB::connection('supervisor')
            ->table('pan_ruteo')
            ->where('cliente_id', $clienteId)
            ->select(['ruta'])
            ->first();

        $rutaOficial = ($clienteRow && !empty($clienteRow->ruta)) ? strtoupper(trim((string) $clienteRow->ruta)) : null;
        $rutaUsuarioFallback = $user ? strtoupper(trim((string) ($user->ruta ?: $user->username))) : '';
        $rutaClean = !empty($rutaReq)
            ? strtoupper(trim($rutaReq))
            : ($rutaOficial ?: $rutaUsuarioFallback);

        $fechaCorte = !empty($fechaCorteParam)
            ? $fechaCorteParam
            : Carbon::now('America/La_Paz')->toDateString();

        $objetivoAlDia = 0.0;
        $ventaAcumulada = 0.0;

        if ($rutaClean !== '') {
            $rutaData = $this->avanceComercialService->getAvanceClientesRuta(
                ruta: $rutaClean,
                kpiClave: 'cob_core',
                fechaInicio: null,
                fechaCorte: $fechaCorte
            );

            foreach ($rutaData['clientes'] ?? [] as $cli) {
                if ((int) ($cli['cliente_id'] ?? 0) === $clienteId) {
                    $cuotaCli = (float) ($cli['cuota_objetivo'] ?? 150.0);
                    $objCorte = (float) ($cli['cuota_objetivo_al_corte'] ?? 0.0);
                    $objJornada = (float) ($cli['cuota_objetivo_jornada'] ?? 0.0);
                    $objetivoAlDia = $objCorte > 0 ? $objCorte : ($objJornada > 0 ? $objJornada : $cuotaCli);
                    $ventaAcumulada = (float) ($cli['venta_acumulada'] ?? 0.0);
                    break;
                }
            }
        }

        return [
            'status' => 'success',
            'cliente_id' => $clienteId,
            'objetivo_al_dia' => round($objetivoAlDia, 2),
            'venta_acumulada' => round($ventaAcumulada, 2),
        ];
    }
}
