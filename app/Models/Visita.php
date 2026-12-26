<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Visita extends Model
{
    use HasFactory;

    protected $connection = 'mysql';
    protected $table = 'visitas';

    protected $fillable = [
        'uuid',
        'user_id',
        'client_id',
        'route',
        'status',
        'is_opportunity',
        'opportunity_client_name',
        'distance_to_client',
        'is_mock',
        'latitude',
        'longitude',
        'accuracy',
        'comments',
        'visited_at',
    ];

    protected $casts = [
        'is_opportunity' => 'boolean',
        'is_mock' => 'boolean',
        'distance_to_client' => 'float',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(VisitEvidence::class, 'visit_id')->orderBy('captured_at')->orderBy('id');
    }
}
