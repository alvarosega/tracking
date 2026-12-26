<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class VisitEvidence extends Model
{
    public const ACTIVITY_TYPE_HISTORICO = 'HISTORICO';

    /**
     * Valores permitidos para activity_type en nuevos registros vía API.
     *
     * @var array<int, string>
     */
    public const ALLOWED_API_ACTIVITY_TYPES = [
        'EXHIBICION_POP',
        'MARCAPRECIOS',
        'STICKER',
        'TIENDA_CERRADA',
    ];

    protected $connection = 'mysql';
    protected $table = 'visit_evidences';

    protected $fillable = [
        'visit_id',
        'activity_type',
        'photo_path',
        'captured_at',
        'audit_status',
        'audit_notes',
    ];

    protected $casts = [
        'visit_id' => 'integer',
        'captured_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function (VisitEvidence $evidence): void {
            if (!empty($evidence->photo_path)) {
                $clean = ltrim(str_replace('\\', '/', (string) $evidence->photo_path), '/');
                if (str_starts_with($clean, 'storage/')) {
                    $clean = substr($clean, 8);
                }
                if ($clean !== '' && !str_starts_with($clean, 'http://') && !str_starts_with($clean, 'https://')) {
                    Storage::disk('public')->delete($clean);
                }
            }
        });
    }

    public function visita(): BelongsTo
    {
        return $this->belongsTo(Visita::class, 'visit_id');
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return self::resolvePublicUrl($this->photo_path);
    }

    /**
     * Resuelve una ruta almacenada en visit_evidences.photo_path a URL absoluta/pública.
     */
    public static function resolvePublicUrl(?string $rawPath, bool $relative = false): ?string
    {
        $clean = ltrim(str_replace('\\', '/', trim((string) $rawPath)), '/');
        if ($clean === '') {
            return null;
        }

        if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://')) {
            return $clean;
        }

        if (str_starts_with($clean, 'storage/')) {
            $clean = substr($clean, 8);
        }

        if ($relative) {
            return '/storage/' . $clean;
        }

        $baseUrl = rtrim((string) env('STORAGE_BASE_URL', Storage::disk('public')->url('')), '/');
        if ($baseUrl === '') {
            return '/storage/' . $clean;
        }

        return "{$baseUrl}/{$clean}";
    }

    /**
     * Serializa la evidencia con el formato estándar de respuesta.
     *
     * @return array<string, mixed>
     */
    public function toApiArray(bool $relativeUrl = false): array
    {
        $url = self::resolvePublicUrl($this->photo_path, $relativeUrl);

        return [
            'id' => (int) $this->id,
            'visit_id' => (int) $this->visit_id,
            'activity_type' => (string) $this->activity_type,
            'photo_path' => (string) $this->photo_path,
            'photo_url' => $url,
            'url' => $url,
            'captured_at' => $this->captured_at ? $this->captured_at->format('Y-m-d H:i:s') : null,
            'audit_status' => (string) ($this->audit_status ?: 'PENDIENTE'),
            'audit_notes' => $this->audit_notes,
        ];
    }
}
