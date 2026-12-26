<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Ruteo;

use App\Models\Supervisor\Visita;
use App\Models\VisitEvidence;

class GetVisitasClienteAction
{
    /**
     * Obtiene el historial de visitas realizadas a un cliente con sus evidencias fotográficas (1:N).
     *
     * @param string|int $clienteId
     * @return array{cliente_id: string|int, total_visitas: int, visitas: array}
     */
    public function execute(string|int $clienteId): array
    {
        $visitas = Visita::query()
            ->with('evidences')
            ->where('client_id', $clienteId)
            ->orderByDesc('visited_at')
            ->get();

        $resultado = $visitas->map(function (Visita $v): array {
            $evidences = $v->evidences
                ->map(static fn (VisitEvidence $ev): array => $ev->toApiArray())
                ->values()
                ->all();

            return [
                'id' => (int) $v->id,
                'client_id' => $v->client_id,
                'route' => $v->route,
                'status' => $v->status,
                'comments' => $v->comments,
                'latitude' => $v->latitude !== null ? (float) $v->latitude : null,
                'longitude' => $v->longitude !== null ? (float) $v->longitude : null,
                'accuracy' => $v->accuracy !== null ? (float) $v->accuracy : null,
                'visited_at' => $v->visited_at ? $v->visited_at->format('Y-m-d H:i:s') : null,
                'fecha' => $v->visited_at ? $v->visited_at->format('d/m/Y') : null,
                'hora' => $v->visited_at ? $v->visited_at->format('H:i') : null,
                'activity_type' => $evidences[0]['activity_type'] ?? null,
                'photo_url' => $evidences[0]['photo_url'] ?? null,
                'evidences' => $evidences,
            ];
        });

        return [
            'cliente_id' => $clienteId,
            'total_visitas' => $resultado->count(),
            'visitas' => $resultado->values()->toArray(),
        ];
    }
}
