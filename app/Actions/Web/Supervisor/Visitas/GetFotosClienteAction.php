<?php

declare(strict_types=1);

namespace App\Actions\Web\Supervisor\Visitas;

use App\Models\VisitEvidence;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GetFotosClienteAction
{
    /**
     * Obtiene el histórico cronológico de evidencias fotográficas de visitas de un cliente
     * desde visit_evidences (relación 1:N con visitas).
     *
     * @param int $clienteId
     * @return Collection
     */
    public function execute(int $clienteId): Collection
    {
        return DB::connection('mysql')->table('visit_evidences as ve')
            ->join('visitas as v', 've.visit_id', '=', 'v.id')
            ->leftJoin('users as u', 'v.user_id', '=', 'u.id')
            ->where('v.client_id', $clienteId)
            ->whereNotNull('ve.photo_path')
            ->where('ve.photo_path', '!=', '')
            ->select([
                've.id',
                've.visit_id',
                've.activity_type',
                've.photo_path',
                've.captured_at',
                've.audit_status',
                've.audit_notes',
                'v.route',
                'v.status',
                'v.comments',
                'v.visited_at',
                'u.username as vendedor',
            ])
            ->orderByDesc(DB::raw('COALESCE(ve.captured_at, v.visited_at)'))
            ->orderByDesc('ve.id')
            ->get()
            ->map(function ($row) {
                $url = VisitEvidence::resolvePublicUrl((string) $row->photo_path, true) ?? '';
                $timestamp = (string) ($row->captured_at ?: $row->visited_at);

                return [
                    'id' => (int) $row->id,
                    'visit_id' => (int) $row->visit_id,
                    'ruta' => $row->route,
                    'status' => $row->status,
                    'comments' => $row->comments,
                    'activity_type' => (string) ($row->activity_type ?: VisitEvidence::ACTIVITY_TYPE_HISTORICO),
                    'audit_status' => (string) ($row->audit_status ?: 'PENDIENTE'),
                    'audit_notes' => $row->audit_notes,
                    'captured_at' => $row->captured_at ? (string) $row->captured_at : (string) $row->visited_at,
                    'fecha' => $timestamp !== '' ? date('d/m/Y', strtotime($timestamp)) : '-',
                    'hora' => $timestamp !== '' ? date('H:i', strtotime($timestamp)) : '-',
                    'vendedor' => $row->vendedor ?: 'Sin asignar',
                    'photo_path' => (string) $row->photo_path,
                    'url' => $url,
                    'photo_url' => $url,
                ];
            });
    }
}
