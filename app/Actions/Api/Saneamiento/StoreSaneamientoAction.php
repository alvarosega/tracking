<?php

declare(strict_types=1);

namespace App\Actions\Api\Saneamiento;

use App\Models\User;
use App\Services\Shared\PadronRegistroService;
use Illuminate\Http\UploadedFile;

class StoreSaneamientoAction
{
    public function __construct(
        protected PadronRegistroService $padronRegistroService
    ) {}

    /**
     * Procesa y almacena un registro de saneamiento (ALTA o EDICION) en la conexión supervisor.
     *
     * @param array<string, mixed> $validated
     * @return array<string, mixed>
     */
    public function execute(User $user, array $validated, ?UploadedFile $photo): array
    {
        return $this->padronRegistroService->store($user, $validated, $photo);
    }
}
