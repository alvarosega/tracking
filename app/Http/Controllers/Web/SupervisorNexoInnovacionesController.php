<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Innovacion;
use App\Models\InnovacionFoto;
use App\Services\ImageCompressionService;
use App\Services\Shared\ProductNormalizerService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SupervisorNexoInnovacionesController extends Controller
{
    public function __construct(
        protected ImageCompressionService $imageCompressionService
    ) {}

    /**
     * Vista principal del submódulo NEXO > Innovaciones.
     */
    public function index(): Response
    {
        Innovacion::ensureTablesExist();

        return Inertia::render('Supervisor/Nexo/Innovaciones', [
            'mesDefault' => Carbon::now('America/La_Paz')->format('Y-m'),
        ]);
    }

    /**
     * Listado de innovaciones enriquecidas desde dim_productos/dim_productos_precios
     * junto con el catálogo de productos unificados activos para el selector.
     */
    public function data(Request $request): JsonResponse
    {
        Innovacion::ensureTablesExist();

        $mes = trim((string) $request->input('mes', ''));
        $search = trim((string) $request->input('search', ''));
        $soloActivas = filter_var($request->input('solo_activas', false), FILTER_VALIDATE_BOOLEAN);

        $query = Innovacion::with('fotos');

        if ($mes !== '' && $mes !== 'TODOS') {
            $query->where('mes_campana', $mes);
        }

        if ($soloActivas) {
            $query->where('is_active', true);
        }

        if ($search !== '') {
            $like = '%' . mb_strtolower($search, 'UTF-8') . '%';
            $query->where(function ($q) use ($like): void {
                $q->whereRaw('LOWER(titulo) LIKE ?', [$like])
                  ->orWhereRaw('LOWER(COALESCE(producto_norm, "")) LIKE ?', [$like])
                  ->orWhereRaw('LOWER(COALESCE(descripcion, "")) LIKE ?', [$like]);
            });
        }

        $records = $query
            ->orderByDesc('mes_campana')
            ->orderByDesc('destacado')
            ->orderBy('orden', 'asc')
            ->orderByDesc('id')
            ->get();

        $norms = $records->pluck('producto_norm')->filter()->values()->all();
        $catalogoMap = Innovacion::fetchCatalogoEnriquecido($norms);

        $items = $records
            ->map(static fn (Innovacion $item): array => $item->toApiArray(
                $item->producto_norm ? ($catalogoMap[$item->producto_norm] ?? null) : null
            ))
            ->values()
            ->all();

        $mesesDisponibles = Innovacion::query()
            ->select('mes_campana')
            ->distinct()
            ->orderByDesc('mes_campana')
            ->pluck('mes_campana')
            ->values()
            ->all();

        // Catálogo de productos unificados activos para vincular sin duplicar datos
        $productosCatalogo = [];
        try {
            $rowsProd = DB::connection('supervisor')
                ->table('dim_productos as dp')
                ->leftJoin('dim_productos_precios as pp', 'dp.producto_norm', '=', 'pp.producto_norm')
                ->whereRaw("UPPER(TRIM(dp.activo)) = 'SI'")
                ->select([
                    'dp.producto_norm',
                    DB::raw('MIN(dp.producto_unificado) as producto'),
                    DB::raw("MAX(NULLIF(TRIM(dp.marca), '')) as marca"),
                    DB::raw("MAX(NULLIF(TRIM(dp.categoria), '')) as categoria"),
                    DB::raw("MAX(NULLIF(TRIM(dp.codigo_barra), '')) as codigo_barra"),
                    DB::raw('MAX(pp.precio_lista) as precio_lista'),
                    DB::raw('MAX(pp.precio_marcaje) as precio_marcaje'),
                ])
                ->groupBy('dp.producto_norm')
                ->orderBy('producto', 'asc')
                ->get();

            foreach ($rowsProd as $rp) {
                $productosCatalogo[] = [
                    'producto_norm' => (string) $rp->producto_norm,
                    'producto' => (string) $rp->producto,
                    'marca' => $rp->marca ? (string) $rp->marca : null,
                    'categoria' => $rp->categoria ? (string) $rp->categoria : null,
                    'codigo_barra' => $rp->codigo_barra ? (string) $rp->codigo_barra : null,
                    'precio_lista' => $rp->precio_lista !== null ? round((float) $rp->precio_lista, 2) : null,
                    'precio_marcaje' => $rp->precio_marcaje !== null ? round((float) $rp->precio_marcaje, 2) : null,
                ];
            }
        } catch (Throwable) {
            // Si aún no existe dim_productos, devolver catálogo vacío sin fallar
        }

        return response()->json([
            'status' => 'success',
            'total' => count($items),
            'meses' => $mesesDisponibles,
            'productos_catalogo' => $productosCatalogo,
            'data' => $items,
        ], 200);
    }

    /**
     * Crea una nueva innovación vinculada a producto_norm con una o múltiples fotografías.
     */
    public function store(Request $request): JsonResponse
    {
        Innovacion::ensureTablesExist();

        $validated = $request->validate([
            'producto_norm' => ['nullable', 'string', 'max:255'],
            'titulo' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'mes_campana' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'destacado' => ['nullable'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable'],
            'fotos' => ['required', 'array', 'min:1'],
            'fotos.*' => ['required', 'image', 'max:15360'],
            'captions' => ['nullable', 'array'],
            'captions.*' => ['nullable', 'string', 'max:150'],
        ], [
            'fotos.required' => 'Debes subir al menos una fotografía para la innovación.',
            'fotos.min' => 'Debes subir al menos una fotografía para la innovación.',
        ]);

        $productoNorm = !empty($validated['producto_norm'])
            ? ProductNormalizerService::normalizeProductName((string) $validated['producto_norm'])
            : ProductNormalizerService::normalizeProductName((string) $validated['titulo']);

        $uploadedFiles = $request->file('fotos', []);
        $captions = (array) $request->input('captions', []);
        $storedPaths = [];

        try {
            $preparedFotos = [];
            foreach ($uploadedFiles as $idx => $file) {
                $path = $this->imageCompressionService->storeCompressed(
                    $file,
                    'innovaciones/fotos',
                    'public'
                );
                $storedPaths[] = $path;
                $cap = isset($captions[$idx]) ? trim((string) $captions[$idx]) : '';
                $preparedFotos[] = [
                    'photo_path' => $path,
                    'caption' => $cap !== '' ? $cap : null,
                    'orden' => (int) $idx,
                ];
            }

            $innovacion = DB::connection('supervisor')->transaction(function () use (
                $validated,
                $productoNorm,
                $request,
                $preparedFotos
            ): Innovacion {
                $item = Innovacion::create([
                    'producto_norm' => $productoNorm,
                    'titulo' => trim((string) $validated['titulo']),
                    'descripcion' => !empty($validated['descripcion']) ? trim((string) $validated['descripcion']) : null,
                    'mes_campana' => (string) $validated['mes_campana'],
                    'fecha_inicio' => $validated['fecha_inicio'] ?? null,
                    'fecha_fin' => $validated['fecha_fin'] ?? null,
                    'destacado' => filter_var($request->input('destacado', false), FILTER_VALIDATE_BOOLEAN),
                    'orden' => isset($validated['orden']) ? (int) $validated['orden'] : 0,
                    'is_active' => filter_var($request->input('is_active', true), FILTER_VALIDATE_BOOLEAN),
                    'created_by' => $request->user()?->id,
                ]);

                foreach ($preparedFotos as $f) {
                    $item->fotos()->create($f);
                }

                return $item->load('fotos');
            });

            $catalogoMap = Innovacion::fetchCatalogoEnriquecido([$productoNorm]);

            return response()->json([
                'status' => 'success',
                'message' => 'Innovación publicada correctamente.',
                'data' => $innovacion->toApiArray($catalogoMap[$productoNorm] ?? null),
            ], 201);
        } catch (Throwable $e) {
            foreach ($storedPaths as $p) {
                Storage::disk('public')->delete($p);
            }
            Log::error('SupervisorNexoInnovacionesController@store error: ' . $e->getMessage(), ['exception' => $e]);

            return response()->json([
                'message' => 'Error al guardar la innovación.',
            ], 500);
        }
    }

    /**
     * Actualiza una innovación existente, permitiendo agregar nuevas fotos y eliminar fotos seleccionadas.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        Innovacion::ensureTablesExist();

        $innovacion = Innovacion::with('fotos')->find($id);
        if (!$innovacion) {
            return response()->json(['message' => 'Innovación no encontrada.'], 404);
        }

        $validated = $request->validate([
            'producto_norm' => ['nullable', 'string', 'max:255'],
            'titulo' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'mes_campana' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'destacado' => ['nullable'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable'],
            'fotos' => ['nullable', 'array'],
            'fotos.*' => ['required', 'image', 'max:15360'],
            'captions' => ['nullable', 'array'],
            'captions.*' => ['nullable', 'string', 'max:150'],
            'remove_foto_ids' => ['nullable', 'array'],
            'remove_foto_ids.*' => ['integer'],
        ]);

        $removeIds = array_map('intval', (array) $request->input('remove_foto_ids', []));
        $uploadedFiles = $request->file('fotos', []);
        $remainingCount = $innovacion->fotos->whereNotIn('id', $removeIds)->count();

        if ($remainingCount + count($uploadedFiles) < 1) {
            return response()->json([
                'message' => 'La innovación debe conservar al menos una fotografía.',
            ], 422);
        }

        $productoNorm = !empty($validated['producto_norm'])
            ? ProductNormalizerService::normalizeProductName((string) $validated['producto_norm'])
            : ProductNormalizerService::normalizeProductName((string) $validated['titulo']);

        $captions = (array) $request->input('captions', []);
        $storedPaths = [];
        $pathsToDelete = [];

        try {
            $nextOrden = ((int) ($innovacion->fotos->max('orden') ?? -1)) + 1;
            $preparedNewFotos = [];
            foreach ($uploadedFiles as $idx => $file) {
                $path = $this->imageCompressionService->storeCompressed(
                    $file,
                    'innovaciones/fotos',
                    'public'
                );
                $storedPaths[] = $path;
                $cap = isset($captions[$idx]) ? trim((string) $captions[$idx]) : '';
                $preparedNewFotos[] = [
                    'photo_path' => $path,
                    'caption' => $cap !== '' ? $cap : null,
                    'orden' => $nextOrden + (int) $idx,
                ];
            }

            DB::connection('supervisor')->transaction(function () use (
                $innovacion,
                $validated,
                $productoNorm,
                $request,
                $removeIds,
                $preparedNewFotos,
                &$pathsToDelete
            ): void {
                $innovacion->update([
                    'producto_norm' => $productoNorm,
                    'titulo' => trim((string) $validated['titulo']),
                    'descripcion' => !empty($validated['descripcion']) ? trim((string) $validated['descripcion']) : null,
                    'mes_campana' => (string) $validated['mes_campana'],
                    'fecha_inicio' => $validated['fecha_inicio'] ?? null,
                    'fecha_fin' => $validated['fecha_fin'] ?? null,
                    'destacado' => filter_var($request->input('destacado', $innovacion->destacado), FILTER_VALIDATE_BOOLEAN),
                    'orden' => isset($validated['orden']) ? (int) $validated['orden'] : $innovacion->orden,
                    'is_active' => filter_var($request->input('is_active', $innovacion->is_active), FILTER_VALIDATE_BOOLEAN),
                ]);

                if (!empty($removeIds)) {
                    $toRemove = InnovacionFoto::where('innovacion_id', $innovacion->id)
                        ->whereIn('id', $removeIds)
                        ->get();
                    foreach ($toRemove as $f) {
                        if (!empty($f->photo_path)) {
                            $pathsToDelete[] = (string) $f->photo_path;
                        }
                        $f->delete();
                    }
                }

                foreach ($preparedNewFotos as $nf) {
                    $innovacion->fotos()->create($nf);
                }
            });

            foreach ($pathsToDelete as $p) {
                Storage::disk('public')->delete($p);
            }

            $fresh = $innovacion->fresh(['fotos']);
            $catalogoMap = Innovacion::fetchCatalogoEnriquecido([$productoNorm]);

            return response()->json([
                'status' => 'success',
                'message' => 'Innovación actualizada correctamente.',
                'data' => $fresh->toApiArray($catalogoMap[$productoNorm] ?? null),
            ], 200);
        } catch (Throwable $e) {
            foreach ($storedPaths as $p) {
                Storage::disk('public')->delete($p);
            }
            Log::error("SupervisorNexoInnovacionesController@update ({$id}) error: " . $e->getMessage(), ['exception' => $e]);

            return response()->json([
                'message' => 'Error al actualizar la innovación.',
            ], 500);
        }
    }

    /**
     * Activa o desactiva una innovación rápidamente.
     */
    public function toggle(int $id): JsonResponse
    {
        Innovacion::ensureTablesExist();

        $innovacion = Innovacion::with('fotos')->find($id);
        if (!$innovacion) {
            return response()->json(['message' => 'Innovación no encontrada.'], 404);
        }

        $innovacion->is_active = !$innovacion->is_active;
        $innovacion->save();

        $catalogoMap = $innovacion->producto_norm
            ? Innovacion::fetchCatalogoEnriquecido([$innovacion->producto_norm])
            : [];

        return response()->json([
            'status' => 'success',
            'message' => $innovacion->is_active ? 'Innovación activada.' : 'Innovación desactivada.',
            'data' => $innovacion->toApiArray($innovacion->producto_norm ? ($catalogoMap[$innovacion->producto_norm] ?? null) : null),
        ], 200);
    }

    /**
     * Elimina una innovación y borra todas sus fotografías físicas del disco.
     */
    public function destroy(int $id): JsonResponse
    {
        Innovacion::ensureTablesExist();

        $innovacion = Innovacion::with('fotos')->find($id);
        if (!$innovacion) {
            return response()->json(['message' => 'Innovación no encontrada.'], 404);
        }

        $photoPaths = $innovacion->fotos->pluck('photo_path')->filter()->values()->all();

        $innovacion->delete();

        foreach ($photoPaths as $p) {
            Storage::disk('public')->delete((string) $p);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Innovación eliminada correctamente.',
        ], 200);
    }
}
