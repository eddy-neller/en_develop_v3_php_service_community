<?php

declare(strict_types=1);

namespace App\Application\Mailbox\ReadModel;

/**
 * Ce qu'un lot a traité : tout le lot, ou rien.
 */
final readonly class ModerationResult
{
    /**
     * @param list<string> $processedIds
     */
    public function __construct(
        public int $count,
        public array $processedIds,
    ) {
    }
}
