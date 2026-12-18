<?php

declare(strict_types=1);

namespace App\Application\Survey\ReadModel;

final readonly class QuestionList
{
    /**
     * @param list<QuestionItem> $items
     */
    public function __construct(
        public array $items,
        public int $totalItems,
        public int $totalPages,
    ) {
    }
}
