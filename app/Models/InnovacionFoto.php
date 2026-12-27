<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class InnovacionFoto extends Model
{
    protected $connection = 'supervisor';

    protected $table = 'innovacion_fotos';

    protected $fillable = [
        'innovacion_id',
        'photo_path',
        'caption',
        'orden',
    ];

    protected function casts(): array
    {
        return [
            'innovacion_id' => 'integer',
            'orden' => 'integer',
        ];
    }

    public function innovacion(): BelongsTo
    {
        return $this->belongsTo(Innovacion::class, 'innovacion_id');
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if (empty($this->photo_path)) {
            return null;
        }
        $path = (string) $this->photo_path;
        return str_starts_with($path, 'http') ? $path : url(Storage::url($path));
    }

    /**
     * @return array{id: int, photo_url: string|null, caption: string|null, orden: int}
     */
    public function toApiArray(): array
    {
        return [
            'id' => (int) $this->id,
            'photo_url' => $this->photo_url,
            'caption' => $this->caption ?: null,
            'orden' => (int) $this->orden,
        ];
    }
}
