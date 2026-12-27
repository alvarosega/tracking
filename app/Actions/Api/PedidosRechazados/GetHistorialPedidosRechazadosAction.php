<?php

declare(strict_types=1);

namespace App\Actions\Api\PedidosRechazados;

use App\Models\PedidoRechazado;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class GetHistorialPedidosRechazadosAction
{
    /**
     * Consulta el historial de pedidos rechazados del usuario autenticado.
     * Si no se indica fecha puntual, aplica una ventana por defecto de 30 días.
     *
     * @return Collection<int, PedidoRechazado>
     */
    public function execute(
        User $user,
        ?string $fecha = null,
        int|string|null $clienteId = null,
        ?int $dias = null
    ): Collection {
        $query = PedidoRechazado::with('items')
            ->where('user_id', $user->id);

        if (!empty($fecha) && $fecha !== 'null') {
            $query->whereDate('fecha_rechazo', $fecha);
        } else {
            $ventanaDias = ($dias !== null && $dias > 0) ? min(365, $dias) : 30;
            $desde = Carbon::now('America/La_Paz')->subDays($ventanaDias)->startOfDay()->format('Y-m-d H:i:s');
            $query->where('fecha_rechazo', '>=', $desde);
        }

        if (!empty($clienteId) && $clienteId !== 'null') {
            $query->where('cliente_id', $clienteId);
        }

        return $query->orderByDesc('fecha_rechazo')->get();
    }
}
