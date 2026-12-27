<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Innovacion;
use App\Services\ImageCompressionService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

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
        Innovacion::ensureTableExists();

        return Inertia::render('Supervisor/Nexo/Innovaciones', [
            'mesDefault' => Carbon::now('America/La_Paz')->format('Y-m'),
        ]);
    }

    /**
     * Listado de innovaciones para la tabla/grilla de administración Web.
     */
    public function data(Request $request): JsonResponse
    {
        Innovacion::ensureTableExists();

        $mes = trim((string) $request->input('mes', ''));
        $search = trim((string) $request->input('search', ''));
        $soloActivas = filter_var($request->input('solo_activas', false), FILTER_VALIDATE_BOOLEAN);

        $query = Innovacion::query();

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
                  ->orWhereRaw('LOWER(COALESCE(marca, "")) LIKE ?', [$like])
                  ->orWhereRaw('LOWER(COALESCE(categoria, "")) LIKE ?', [$like])
                  ->orWhereRaw('LOWER(COALESCE(descripcion, "")) LIKE ?', [$like]);
            });
        }

        $items = $query
            ->orderByDesc('mes_campana')
            ->orderByDesc('destacado')
            ->orderBy('orden', 'asc')
            ->orderByDesc('id')
            ->get()
            ->map(static fn (Innovacion $item): array => $item->toApiArray())
            ->values()
            ->all();

        $mesesDisponibles = Innovacion::query()
            ->select('mes_campana')
            ->distinct()
            ->orderByDesc('mes_campana')
            ->pluck('mes_campana')
            ->values()
            ->all();

        return response()->json([
            'status' => 'success',
            'total' => count($items),
            'meses' => $mesesDisponibles,
            'data' => $items,
        ], 200);
    }

    /**
     * Crea una nueva innovación (acepta solo imagen, solo modelo 3D .glb, o ambos).
     */
    public function store(Request $request): JsonResponse
    {
        Innovacion::ensureTableExists();

        $validated = $request->validate([
            'titulo' => ['required', 'string', 'max:180'],
            'marca' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'precio_lista' => ['nullable', 'numeric', 'min:0'],
            'precio_marcaje' => ['nullable', 'numeric', 'min:0'],
            'mes_campana' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'destacado' => ['nullable'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable'],
            'imagen' => ['nullable', 'image', 'max:15360'],
            'modelo_3d' => ['nullable', 'file', 'max:25600'],
        ]);

        if (!$request->hasFile('imagen') && !$request->hasFile('modelo_3d')) {
            return response()->json([
                'message' => 'Debes subir al menos una fotografía o un modelo 3D (.glb).',
            ], 422);
        }

        if ($request->hasFile('modelo_3d')) {
            $ext = strtolower((string) $request->file('modelo_3d')->getClientOriginalExtension());
            if (!in_array($ext, ['glb', 'gltf'], true)) {
                return response()->json([
                    'message' => 'El modelo 3D debe tener extensión .glb (recomendado) o .gltf.',
                ], 422);
            }
        }

        $imagenPath = null;
        $modeloPath = null;
        $modeloSize = null;

        try {
            if ($request->hasFile('imagen')) {
                $imagenPath = $this->imageCompressionService->storeCompressed(
                    $request->file('imagen'),
                    'innovaciones/imagenes',
                    'public'
                );
            }

            if ($request->hasFile('modelo_3d')) {
                $file3d = $request->file('modelo_3d');
                $ext = strtolower((string) $file3d->getClientOriginalExtension());
                $filename = uniqid('mod3d_', true) . '.' . $ext;
                $modeloPath = (string) $file3d->storeAs('innovaciones/modelos', $filename, 'public');
                $modeloSize = (int) $file3d->getSize();
            }

            $innovacion = Innovacion::create([
                'titulo' => trim((string) $validated['titulo']),
                'marca' => !empty($validated['marca']) ? trim((string) $validated['marca']) : null,
                'categoria' => !empty($validated['categoria']) ? trim((string) $validated['categoria']) : null,
                'descripcion' => !empty($validated['descripcion']) ? trim((string) $validated['descripcion']) : null,
                'precio_lista' => isset($validated['precio_lista']) && $validated['precio_lista'] !== '' ? round((float) $validated['precio_lista'], 2) : null,
                'precio_marcaje' => isset($validated['precio_marcaje']) && $validated['precio_marcaje'] !== '' ? round((float) $validated['precio_marcaje'], 2) : null,
                'mes_campana' => (string) $validated['mes_campana'],
                'fecha_inicio' => $validated['fecha_inicio'] ?? null,
                'fecha_fin' => $validated['fecha_fin'] ?? null,
                'imagen_path' => $imagenPath,
                'modelo_3d_path' => $modeloPath,
                'modelo_3d_size_bytes' => $modeloSize,
                'destacado' => filter_var($request->input('destacado', false), FILTER_VALIDATE_BOOLEAN),
                'orden' => isset($validated['orden']) ? (int) $validated['orden'] : 0,
                'is_active' => filter_var($request->input('is_active', true), FILTER_VALIDATE_BOOLEAN),
                'created_by' => $request->user()?->id,
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Innovación creada correctamente.',
                'data' => $innovacion->toApiArray(),
            ], 201);
        } catch (\Throwable $e) {
            if ($imagenPath) {
                Storage::disk('public')->delete($imagenPath);
            }
            if ($modeloPath) {
                Storage::disk('public')->delete($modeloPath);
            }
            Log::error('SupervisorNexoInnovacionesController@store error: ' . $e->getMessage(), ['exception' => $e]);

            return response()->json([
                'message' => 'Error al guardar la innovación.',
            ], 500);
        }
    }

    /**
     * Actualiza una innovación existente y opcionalmente reemplaza o elimina su imagen/modelo 3D.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        Innovacion::ensureTableExists();

        $innovacion = Innovacion::find($id);
        if (!$innovacion) {
            return response()->json(['message' => 'Innovación no encontrada.'], 404);
        }

        $validated = $request->validate([
            'titulo' => ['required', 'string', 'max:180'],
            'marca' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'precio_lista' => ['nullable', 'numeric', 'min:0'],
            'precio_marcaje' => ['nullable', 'numeric', 'min:0'],
            'mes_campana' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'destacado' => ['nullable'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable'],
            'imagen' => ['nullable', 'image', 'max:15360'],
            'modelo_3d' => ['nullable', 'file', 'max:25600'],
        ]);

        if ($request->hasFile('modelo_3d')) {
            $ext = strtolower((string) $request->file('modelo_3d')->getClientOriginalExtension());
            if (!in_array($ext, ['glb', 'gltf'], true)) {
                return response()->json([
                    'message' => 'El modelo 3D debe tener extensión .glb (recomendado) o .gltf.',
                ], 422);
            }
        }

        $removeImagen = filter_var($request->input('remove_imagen', false), FILTER_VALIDATE_BOOLEAN);
        $removeModelo = filter_var($request->input('remove_modelo_3d', false), FILTER_VALIDATE_BOOLEAN);

        $willHaveImagen = $request->hasFile('imagen') || (!$removeImagen && !empty($innovacion->imagen_path));
        $willHaveModelo = $request->hasFile('modelo_3d') || (!$removeModelo && !empty($innovacion->modelo_3d_path));

        if (!$willHaveImagen && !$willHaveModelo) {
            return response()->json([
                'message' => 'La innovación debe conservar al menos una fotografía o un modelo 3D (.glb).',
            ], 422);
        }

        $oldImagen = $innovacion->imagen_path;
        $oldModelo = $innovacion->modelo_3d_path;
        $newImagen = $oldImagen;
        $newModelo = $oldModelo;
        $newModeloSize = $innovacion->modelo_3d_size_bytes;

        try {
            if ($request->hasFile('imagen')) {
                $newImagen = $this->imageCompressionService->storeCompressed(
                    $request->file('imagen'),
                    'innovaciones/imagenes',
                    'public'
                );
            } elseif ($removeImagen) {
                $newImagen = null;
            }

            if ($request->hasFile('modelo_3d')) {
                $file3d = $request->file('modelo_3d');
                $ext = strtolower((string) $file3d->getClientOriginalExtension());
                $filename = uniqid('mod3d_', true) . '.' . $ext;
                $newModelo = (string) $file3d->storeAs('innovaciones/modelos', $filename, 'public');
                $newModeloSize = (int) $file3d->getSize();
            } elseif ($removeModelo) {
                $newModelo = null;
                $newModeloSize = null;
            }

            $innovacion->update([
                'titulo' => trim((string) $validated['titulo']),
                'marca' => !empty($validated['marca']) ? trim((string) $validated['marca']) : null,
                'categoria' => !empty($validated['categoria']) ? trim((string) $validated['categoria']) : null,
                'descripcion' => !empty($validated['descripcion']) ? trim((string) $validated['descripcion']) : null,
                'precio_lista' => isset($validated['precio_lista']) && $validated['precio_lista'] !== '' ? round((float) $validated['precio_lista'], 2) : null,
                'precio_marcaje' => isset($validated['precio_marcaje']) && $validated['precio_marcaje'] !== '' ? round((float) $validated['precio_marcaje'], 2) : null,
                'mes_campana' => (string) $validated['mes_campana'],
                'fecha_inicio' => $validated['fecha_inicio'] ?? null,
                'fecha_fin' => $validated['fecha_fin'] ?? null,
                'imagen_path' => $newImagen,
                'modelo_3d_path' => $newModelo,
                'modelo_3d_size_bytes' => $newModeloSize,
                'destacado' => filter_var($request->input('destacado', $innovacion->destacado), FILTER_VALIDATE_BOOLEAN),
                'orden' => isset($validated['orden']) ? (int) $validated['orden'] : $innovacion->orden,
                'is_active' => filter_var($request->input('is_active', $innovacion->is_active), FILTER_VALIDATE_BOOLEAN),
            ]);

            if ($oldImagen && $oldImagen !== $newImagen) {
                Storage::disk('public')->delete($oldImagen);
            }
            if ($oldModelo && $oldModelo !== $newModelo) {
                Storage::disk('public')->delete($oldModelo);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Innovación actualizada correctamente.',
                'data' => $innovacion->fresh()->toApiArray(),
            ], 200);
        } catch (\Throwable $e) {
            if ($newImagen && $newImagen !== $oldImagen) {
                Storage::disk('public')->delete($newImagen);
            }
            if ($newModelo && $newModelo !== $oldModelo) {
                Storage::disk('public')->delete($newModelo);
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
        Innovacion::ensureTableExists();

        $innovacion = Innovacion::find($id);
        if (!$innovacion) {
            return response()->json(['message' => 'Innovación no encontrada.'], 404);
        }

        $innovacion->is_active = !$innovacion->is_active;
        $innovacion->save();

        return response()->json([
            'status' => 'success',
            'message' => $innovacion->is_active ? 'Innovación activada.' : 'Innovación desactivada.',
            'data' => $innovacion->toApiArray(),
        ], 200);
    }

    /**
     * Elimina una innovación y borra sus archivos físicos del disco.
     */
    public function destroy(int $id): JsonResponse
    {
        Innovacion::ensureTableExists();

        $innovacion = Innovacion::find($id);
        if (!$innovacion) {
            return response()->json(['message' => 'Innovación no encontrada.'], 404);
        }

        $imagenPath = $innovacion->imagen_path;
        $modeloPath = $innovacion->modelo_3d_path;

        $innovacion->delete();

        if ($imagenPath) {
            Storage::disk('public')->delete($imagenPath);
        }
        if ($modeloPath) {
            Storage::disk('public')->delete($modeloPath);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Innovación eliminada correctamente.',
        ], 200);
    }
}
