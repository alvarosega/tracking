<?php

declare(strict_types=1);

namespace App\Models\Supervisor;

use App\Models\VisitEvidence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Visita extends Model
{
    // Conexión a la base de datos de Visitas y Evidencias en producción (alva)
    protected $connection = 'mysql';
    protected $table = 'visitas';

    protected $casts = [
        'is_opportunity' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
        'accuracy' => 'float',
        'visited_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Visita $visita): void {
            $evidences = $visita->evidences()->get(['id', 'photo_path']);
            foreach ($evidences as $ev) {
                $clean = ltrim(str_replace('\\', '/', (string) $ev->photo_path), '/');
                if (str_starts_with($clean, 'storage/')) {
                    $clean = substr($clean, 8);
                }
                if ($clean !== '' && !str_starts_with($clean, 'http://') && !str_starts_with($clean, 'https://')) {
                    Storage::disk('public')->delete($clean);
                }
            }
        });
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(VisitEvidence::class, 'visit_id')->orderBy('captured_at')->orderBy('id');
    }
}
