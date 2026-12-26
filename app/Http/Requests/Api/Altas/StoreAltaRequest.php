<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Altas;

use App\Http\Requests\Api\Shared\BasePadronRegistroRequest;

class StoreAltaRequest extends BasePadronRegistroRequest
{
    protected function defaultTipoRegistro(): ?string
    {
        return 'ALTA';
    }
}
