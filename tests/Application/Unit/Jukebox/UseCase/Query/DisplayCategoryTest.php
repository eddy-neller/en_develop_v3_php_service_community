<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox\UseCase\Query;

use App\Application\Jukebox\ReadModel\CategoryRef;
use App\Application\Jukebox\UseCase\Query\DisplayCategory\DisplayCategoryQuery;
use App\Application\Jukebox\UseCase\Query\DisplayCategory\DisplayCategoryQueryHandler;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Tests\Application\Unit\Jukebox\JukeboxIds;
use App\Tests\Application\Unit\Jukebox\JukeboxTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayCategoryTest extends TestCase
{
    use JukeboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpJukebox();
    }

    /**
     * Le total d'une catégorie est la somme des compteurs stockés de toute sa branche : Art (1),
     * Painting (2) et Oil (4).
     */
    public function testHandleDescribesTheCategoryInItsTree(): void
    {
        $art = $this->handler()->handle(new DisplayCategoryQuery(JukeboxIds::ROCK));

        $this->assertSame(0, $art->level);
        $this->assertSame(1, $art->songCount);
        $this->assertSame(7, $art->totalSongCount);
        $this->assertSame([], $art->ancestors);
        $this->assertEquals([new CategoryRef(JukeboxIds::METAL, 'Metal', 'metal')], $art->children);
    }

    public function testHandleGivesTheBreadcrumbFromTheRoot(): void
    {
        $oil = $this->handler()->handle(new DisplayCategoryQuery(JukeboxIds::HEAVY));

        $this->assertSame(2, $oil->level);
        $this->assertSame(4, $oil->totalSongCount);
        $this->assertEquals(
            [new CategoryRef(JukeboxIds::ROCK, 'Rock', 'rock'), new CategoryRef(JukeboxIds::METAL, 'Metal', 'metal')],
            $oil->ancestors,
        );
        $this->assertSame([], $oil->children);
        $this->assertSame(JukeboxIds::METAL, $oil->parentId);
    }

    public function testHandleRefusesAnUnknownCategory(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->handler()->handle(new DisplayCategoryQuery(JukeboxIds::UNKNOWN));
    }

    public function testCacheMetadata(): void
    {
        $query = new DisplayCategoryQuery(JukeboxIds::HEAVY);

        $this->assertSame('jukebox-category-item-' . JukeboxIds::HEAVY, $query->cacheKey());
        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['jukebox'], $query->cacheTags());
    }

    private function handler(): DisplayCategoryQueryHandler
    {
        return new DisplayCategoryQueryHandler($this->categories);
    }
}
