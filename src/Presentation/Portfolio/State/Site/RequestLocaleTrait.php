<?php

declare(strict_types=1);

namespace App\Presentation\Portfolio\State\Site;

use App\Domain\SharedKernel\ValueObject\LocalizedText;
use Symfony\Component\HttpFoundation\Request;

trait RequestLocaleTrait
{
    /**
     * @param array<string, mixed> $context
     */
    private function requestLocale(array $context): string
    {
        $request = $context['request'] ?? null;

        return $request instanceof Request ? $request->getLocale() : LocalizedText::DEFAULT_LOCALE;
    }
}
