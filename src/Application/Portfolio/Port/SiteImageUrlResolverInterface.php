<?php

declare(strict_types=1);

namespace App\Application\Portfolio\Port;

interface SiteImageUrlResolverInterface
{
    public function resolve(?string $imageName): ?string;
}
