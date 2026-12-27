<?php

declare(strict_types=1);

namespace App\Services\Shared;

use App\Models\User;
use App\Services\ImageCompressionService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PadronRegistroService
{
    public function __construct(
        protected ImageCompressionService $imageCompressionService
    ) {}

    /**
     * Persiste un registro de padrón (ALTA o EDICION) en saneamiento_base
     * y sincroniza cliente_ubicaciones_visita cuando corresponde.
     *
     * @param array<string, mixed> $validated
     * @return array<string, mixed>
     */
    public function store(User $user, array $validated, ?UploadedFile $photo): array
    {
        $tipoRegistro = strtoupper(trim((string) $validated['tipo_registro']));
        $esAlta = ($tipoRegistro === 'ALTA');

        $nowBoliviaCarbon = Carbon::now('America/La_Paz');
        $nowBolivia = $nowBoliviaCarbon->format('Y-m-d H:i:s');
        $fechaCreacion = $validated['created_at'] ?? $nowBolivia;
        $zona = !empty($validated['territorio'])
            ? trim((string) $validated['territorio'])
            : (!empty($validated['zona_comercial'])
                ? trim((string) $validated['zona_comercial'])
                : (!empty($validated['zona']) ? trim((string) $validated['zona']) : ''));

        $nombres = !empty($validated['nombres']) ? trim((string) $validated['nombres']) : null;
        $apellidoPaterno = !empty($validated['apellido_paterno']) ? trim((string) $validated['apellido_paterno']) : null;
        $apellidoMaterno = !empty($validated['apellido_materno']) ? trim((string) $validated['apellido_materno']) : null;

        $clienteFinal = !empty($validated['cliente'])
            ? trim((string) $validated['cliente'])
            : trim("{$nombres} {$apellidoPaterno} {$apellidoMaterno}");

        $clienteId = $esAlta ? null : (isset($validated['cliente_id']) ? (int) $validated['cliente_id'] : null);
        $routeClean = trim((string) $validated['route']);
        $celularClean = !empty($validated['celular']) ? trim((string) $validated['celular']) : null;

        // Protección anti-duplicados offline (idempotencia):
        // 1) Si viene created_at explícito del dispositivo (cola offline), coincide exactamente sin importar cuántas horas después se sincronice.
        // 2) Si no viene created_at, usa ventana de 5 minutos contra doble envío accidental.
        $tieneCreatedAtCliente = !empty($validated['created_at']);
        $duplicadoQuery = DB::connection('supervisor')
            ->table('saneamiento_base')
            ->where('user_id', $user->id)
            ->where('tipo_registro', $tipoRegistro)
            ->where('route', $routeClean);

        if ($tieneCreatedAtCliente) {
            $duplicadoQuery->where('created_at', (string) $validated['created_at']);
        } else {
            $ventanaDesde = $nowBoliviaCarbon->copy()->subMinutes(5)->format('Y-m-d H:i:s');
            $duplicadoQuery->where('created_at', '>=', $ventanaDesde);
        }

        if ($esAlta) {
            $duplicadoQuery->where('cliente', $clienteFinal);
            if ($celularClean !== null) {
                $duplicadoQuery->where('celular', $celularClean);
            }
        } elseif ($clienteId !== null) {
            $duplicadoQuery->where('cliente_id', $clienteId)
                ->where('cliente', $clienteFinal);
        }

        $existente = $duplicadoQuery->orderByDesc('id')->first();
        if ($existente) {
            return [
                'id' => (int) $existente->id,
                'cliente_id' => $existente->cliente_id ? (int) $existente->cliente_id : null,
                'tipo_registro' => (string) $existente->tipo_registro,
                'zona' => (string) ($existente->zona ?? ''),
                'photo_url' => !empty($existente->photo_path) ? Storage::disk('public')->url((string) $existente->photo_path) : null,
                'idempotent' => true,
            ];
        }

        $photoPath = null;
        if ($photo) {
            $photoPath = $this->imageCompressionService->storeCompressed($photo, 'saneamiento', 'public');
        }

        $latitudVisita = isset($validated['latitud_visita']) && is_numeric($validated['latitud_visita'])
            ? (float) $validated['latitud_visita']
            : null;
        $longitudVisita = isset($validated['longitud_visita']) && is_numeric($validated['longitud_visita'])
            ? (float) $validated['longitud_visita']
            : null;
        $direccionVisita = !empty($validated['direccion_visita']) ? trim((string) $validated['direccion_visita']) : null;
        $referenciaVisita = !empty($validated['referencia_visita']) ? trim((string) $validated['referencia_visita']) : null;

        $insertData = [
            'user_id' => $user->id,
            'cliente_id' => $clienteId,
            'tipo_registro' => $tipoRegistro,
            'route' => trim((string) $validated['route']),
            'cliente' => $clienteFinal,
            'apellido_paterno' => $apellidoPaterno,
            'apellido_materno' => $apellidoMaterno,
            'nombres' => $nombres,
            'tipo_negocio' => trim((string) $validated['tipo_negocio']),
            'zona' => $zona,
            'lista_precios' => !empty($validated['lista_precios']) ? trim((string) $validated['lista_precios']) : null,
            'telefono' => !empty($validated['telefono']) ? trim((string) $validated['telefono']) : null,
            'celular' => !empty($validated['celular']) ? trim((string) $validated['celular']) : null,
            'direccion' => !empty($validated['direccion']) ? trim((string) $validated['direccion']) : null,
            'referencia' => !empty($validated['referencia']) ? trim((string) $validated['referencia']) : null,
            'documento_identidad' => !empty($validated['documento_identidad']) ? trim((string) $validated['documento_identidad']) : null,
            'expedido' => !empty($validated['expedido']) ? trim((string) $validated['expedido']) : null,
            'complemento' => !empty($validated['complemento']) ? trim((string) $validated['complemento']) : null,
            'tipo_documento' => !empty($validated['tipo_documento']) ? trim((string) $validated['tipo_documento']) : null,
            'tipo_nit' => !empty($validated['tipo_nit']) ? trim((string) $validated['tipo_nit']) : null,
            'nombre_factura' => !empty($validated['nombre_factura']) ? trim((string) $validated['nombre_factura']) : null,
            'nit' => !empty($validated['nit']) ? trim((string) $validated['nit']) : null,
            'razon_social' => !empty($validated['razon_social']) ? trim((string) $validated['razon_social']) : null,
            'latitude' => isset($validated['latitude']) ? (float) $validated['latitude'] : null,
            'longitude' => isset($validated['longitude']) ? (float) $validated['longitude'] : null,
            'latitud_visita' => $latitudVisita,
            'longitud_visita' => $longitudVisita,
            'direccion_visita' => $direccionVisita,
            'referencia_visita' => $referenciaVisita,
            'accuracy' => isset($validated['accuracy']) ? (float) $validated['accuracy'] : 0.0,
            'photo_path' => $photoPath,
            'estado_revision' => 'PENDIENTE',
            'created_at' => $fechaCreacion,
            'updated_at' => $nowBolivia,
        ];

        try {
            $saneamientoId = (int) DB::connection('supervisor')
                ->table('saneamiento_base')
                ->insertGetId($insertData);

            if (!$esAlta && $clienteId) {
                $rawTieneDiferente = $validated['tiene_ubicacion_visita_diferente'] ?? null;
                $tieneVisitaDiferente = ($rawTieneDiferente === true || $rawTieneDiferente === 'true' || $rawTieneDiferente === 1 || $rawTieneDiferente === '1')
                    ? true
                    : (($rawTieneDiferente === false || $rawTieneDiferente === 'false' || $rawTieneDiferente === 0 || $rawTieneDiferente === '0') ? false : null);

                if ($latitudVisita !== null && $longitudVisita !== null) {
                    DB::connection('supervisor')->table('cliente_ubicaciones_visita')->updateOrInsert(
                        ['cliente_id' => $clienteId],
                        [
                            'latitud' => $latitudVisita,
                            'longitud' => $longitudVisita,
                            'accuracy' => (float) ($validated['accuracy'] ?? 0.0),
                            'direccion_visita' => $direccionVisita,
                            'referencia_visita' => $referenciaVisita,
                            'user_id' => $user->id,
                            'updated_at' => $nowBolivia,
                        ]
                    );
                } elseif ($tieneVisitaDiferente === false) {
                    DB::connection('supervisor')->table('cliente_ubicaciones_visita')
                        ->where('cliente_id', $clienteId)
                        ->delete();
                }
            }
        } catch (\Throwable $e) {
            if ($photoPath) {
                Storage::disk('public')->delete((string) $photoPath);
            }
            throw $e;
        }

        return [
            'id' => $saneamientoId,
            'cliente_id' => $clienteId,
            'tipo_registro' => $tipoRegistro,
            'zona' => $zona,
            'photo_url' => $photoPath ? Storage::disk('public')->url($photoPath) : null,
            'idempotent' => false,
        ];
    }
}
