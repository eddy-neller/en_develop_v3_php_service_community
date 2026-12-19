<?php

declare(strict_types=1);

namespace App\Application\News\Port;

interface ArticleImageUrlResolverInterface
{
    public function resolve(?string $imageName): ?string;
}
