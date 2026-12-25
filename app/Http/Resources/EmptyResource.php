<?php

declare(strict_types=1);

namespace App\Http\Resources;

class EmptyResource extends AbstractResource
{
    /**
     * {@inheritDoc}
     */
    public function toArray($request): array
    {
        return [];
    }
}
