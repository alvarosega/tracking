<?php

declare(strict_types=1);

namespace App\Actions\Api\Saneamiento;

use App\Services\Shared\ClientePadronService;

class GetDetalleClienteSaneamientoAction
{
    public function __construct(
        protected ClientePadronService $clientePadronService
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function execute(int $clienteId): ?array
    {
        return $this->clientePadronService->getDetalle($clienteId);
    }
}
