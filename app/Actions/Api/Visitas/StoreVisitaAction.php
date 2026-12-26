<?php

declare(strict_types=1);

namespace App\Actions\Api\Visitas;

use App\Models\User;
use App\Models\Visita;
use App\Models\VisitEvidence;
use App\Services\GeoService;
use App\Services\ImageCompressionService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class StoreVisitaAction
{
    public function __construct(
        protected GeoService $geoService,
        protected ImageCompressionService $imageCompressionService
    ) {}

    /**
     * Procesa y almacena la visita en campo junto con sus evidencias fotográficas (1:N)
     * dentro de una transacción atómica, garantizando idempotencia por UUID.
     *
     * @param array<string, mixed> $data
     * @param array<int, array{photo: UploadedFile, activity_type: string, captured_at?: string|null}> $evidencesInput
     * @return array{idempotent: bool, status_code: int, message: string, id: int, uuid: string, evidences: array<int, array<string, mixed>>}
     */
    public function execute(User $user, array $data, array $evidencesInput): array
    {
        $uuid = trim((string) $data['uuid']);

        // 1. Verificación de Idempotencia por UUID (mysql) con eager loading de evidencias
        $existingVisita = Visita::with('evidences')->where('uuid', $uuid)->first();
        if ($existingVisita) {
            return [
                'idempotent' => true,
                'status_code' => 200,
                'message' => 'Visita previamente sincronizada',
                'id' => (int) $existingVisita->id,
                'uuid' => (string) $existingVisita->uuid,
                'evidences' => $existingVisita->evidences
                    ->map(static fn (VisitEvidence $ev): array => $ev->toApiArray())
                    ->values()
                    ->all(),
            ];
        }

        // 2. Auditoría y cálculo de distancia en servidor contra pan_ruteo (supervisor)
        $calculatedDistance = null;
        if (!empty($data['client_id'])) {
            $cliente = DB::connection('supervisor')
                ->table('pan_ruteo')
                ->select('latitud', 'longitud')
                ->where('cliente_id', $data['client_id'])
                ->first();

            if ($cliente && !is_null($cliente->latitud) && !is_null($cliente->longitud)) {
                $calculatedDistance = $this->geoService->calculateDistanceInMeters(
                    (float) $data['latitude'],
                    (float) $data['longitude'],
                    (float) $cliente->latitud,
                    (float) $cliente->longitud
                );
            }
        }

        if (is_null($calculatedDistance) && isset($data['distance_to_client'])) {
            $calculatedDistance = (float) $data['distance_to_client'];
        }

        $isOpportunity = filter_var($data['is_opportunity'], FILTER_VALIDATE_BOOLEAN);
        $isMock = filter_var($data['is_mock_location'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $nowBolivia = Carbon::now('America/La_Paz')->format('Y-m-d H:i:s');
        $visitedAt = (string) $data['visited_at'];

        // 3. Almacenar archivos físicos (con compresión sin redimensionar) antes de abrir transacción DB
        $storedPaths = [];
        $preparedEvidences = [];

        try {
            foreach ($evidencesInput as $evItem) {
                /** @var UploadedFile $photoFile */
                $photoFile = $evItem['photo'];
                $storedPath = $this->imageCompressionService->storeCompressed($photoFile, 'visitas', 'public');
                $storedPaths[] = $storedPath;

                $capturedAt = !empty($evItem['captured_at'])
                    ? trim((string) $evItem['captured_at'])
                    : $visitedAt;

                $preparedEvidences[] = [
                    'activity_type' => strtoupper(trim((string) $evItem['activity_type'])),
                    'photo_path' => $storedPath,
                    'captured_at' => $capturedAt,
                    'audit_status' => 'PENDIENTE',
                    'audit_notes' => null,
                ];
            }

            // 4. Persistencia atómica: visita + evidencias dentro de una única transacción
            /** @var array{visita: Visita, evidences: array<int, array<string, mixed>>} $persisted */
            $persisted = DB::connection('mysql')->transaction(function () use (
                $uuid,
                $user,
                $data,
                $isOpportunity,
                $calculatedDistance,
                $isMock,
                $visitedAt,
                $nowBolivia,
                $preparedEvidences
            ): array {
                $visita = new Visita([
                    'uuid' => $uuid,
                    'user_id' => $user->id,
                    'client_id' => !empty($data['client_id']) ? (int) $data['client_id'] : null,
                    'route' => trim((string) $data['route']),
                    'status' => trim((string) $data['status']),
                    'is_opportunity' => $isOpportunity,
                    'opportunity_client_name' => $data['opportunity_client_name'] ?? null,
                    'distance_to_client' => $calculatedDistance,
                    'is_mock' => $isMock,
                    'latitude' => (float) $data['latitude'],
                    'longitude' => (float) $data['longitude'],
                    'accuracy' => (float) $data['accuracy'],
                    'comments' => $data['comments'] ?? null,
                    'visited_at' => $visitedAt,
                ]);
                $visita->created_at = $nowBolivia;
                $visita->updated_at = $nowBolivia;
                $visita->save();

                $createdEvidences = [];
                foreach ($preparedEvidences as $evData) {
                    $evidence = new VisitEvidence([
                        'visit_id' => $visita->id,
                        'activity_type' => $evData['activity_type'],
                        'photo_path' => $evData['photo_path'],
                        'captured_at' => $evData['captured_at'],
                        'audit_status' => $evData['audit_status'],
                        'audit_notes' => $evData['audit_notes'],
                    ]);
                    $evidence->created_at = $nowBolivia;
                    $evidence->updated_at = $nowBolivia;
                    $evidence->save();

                    $createdEvidences[] = $evidence->toApiArray();
                }

                return [
                    'visita' => $visita,
                    'evidences' => $createdEvidences,
                ];
            });
        } catch (\Throwable $e) {
            foreach ($storedPaths as $pathToDelete) {
                Storage::disk('public')->delete($pathToDelete);
            }
            throw $e;
        }

        return [
            'idempotent' => false,
            'status_code' => 201,
            'message' => 'Visita procesada correctamente',
            'id' => (int) $persisted['visita']->id,
            'uuid' => $uuid,
            'evidences' => $persisted['evidences'],
        ];
    }
}
