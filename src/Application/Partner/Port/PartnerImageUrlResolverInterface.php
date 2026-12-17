<?php

declare(strict_types=1);

namespace App\Application\Partner\Port;

interface PartnerImageUrlResolverInterface
{
    public function resolve(?string $imageName): ?string;
}
