<?php

declare(strict_types=1);

namespace App\Actions\Api\Ediciones;

use App\Models\User;
use App\Services\Shared\PadronRegistroService;
use Illuminate\Http\UploadedFile;

class StoreEdicionAction
{
    public function __construct(
        protected PadronRegistroService $padronRegistroService
    ) {}

    /**
     * @param array<string, mixed> $validated
     * @return array<string, mixed>
     */
    public function execute(User $user, array $validated, ?UploadedFile $photo): array
    {
        $validated['tipo_registro'] = 'EDICION';

        return $this->padronRegistroService->store($user, $validated, $photo);
    }
}
