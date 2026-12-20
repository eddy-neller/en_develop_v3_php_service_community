<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Query;

use App\Application\Forum\UseCase\Query\DisplayCategory\DisplayCategoryQuery;
use App\Application\Forum\UseCase\Query\DisplayCategory\DisplayCategoryQueryHandler;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayCategoryTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testACategoryWithItsSubcategories(): void
    {
        $item = $this->handler()->handle(new DisplayCategoryQuery(ForumIds::GAMES));

        $this->assertSame('Games', $item->name);
        $this->assertCount(2, $item->children);
        $this->assertSame(ForumIds::GAMES, $item->children[0]->parentId);
    }

    public function testAnUnknownCategoryIsRefused(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->handler()->handle(new DisplayCategoryQuery(ForumIds::UNKNOWN));
    }

    public function testTheCategoryIsCachedUnderTheCategoryTag(): void
    {
        $query = new DisplayCategoryQuery(ForumIds::GAMES);

        $this->assertSame('forum-category-item-' . ForumIds::GAMES, $query->cacheKey());
        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['forum'], $query->cacheTags());
    }

    private function handler(): DisplayCategoryQueryHandler
    {
        return new DisplayCategoryQueryHandler($this->categories, $this->activity, $this->authors);
    }
}
