<?php

declare(strict_types=1);

namespace App\Application\Gallery\Port;

interface GalleryImageUrlResolverInterface
{
    public function resolve(string $imageName): string;
}
