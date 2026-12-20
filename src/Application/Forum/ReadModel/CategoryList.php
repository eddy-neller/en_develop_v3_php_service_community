<?php

declare(strict_types=1);

namespace App\Application\Forum\ReadModel;

final readonly class CategoryList
{
    /**
     * @param list<CategoryItem> $items les racines, par rang, chacune avec ses sous-catégories
     */
    public function __construct(
        public array $items,
    ) {
    }
}
