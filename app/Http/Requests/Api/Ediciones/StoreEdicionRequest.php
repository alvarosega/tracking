<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Ediciones;

use App\Http\Requests\Api\Shared\BasePadronRegistroRequest;

class StoreEdicionRequest extends BasePadronRegistroRequest
{
    protected function defaultTipoRegistro(): ?string
    {
        return 'EDICION';
    }
}
