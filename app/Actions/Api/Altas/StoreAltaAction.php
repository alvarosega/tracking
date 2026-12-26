<?php

declare(strict_types=1);

namespace App\Actions\Api\Altas;

use App\Models\User;
use App\Services\Shared\PadronRegistroService;
use Illuminate\Http\UploadedFile;

class StoreAltaAction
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
        $validated['tipo_registro'] = 'ALTA';

        return $this->padronRegistroService->store($user, $validated, $photo);
    }
}
