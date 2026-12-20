<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Query;

use App\Application\Forum\UseCase\Query\DisplayPost\DisplayPostQuery;
use App\Application\Forum\UseCase\Query\DisplayPost\DisplayPostQueryHandler;
use App\Domain\Forum\Exception\PostNotFoundException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayPostTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testAPostWithItsAuthor(): void
    {
        $this->storePost();

        $item = $this->handler()->handle(new DisplayPostQuery(ForumIds::REPLY));

        $this->assertSame('Thanks for the welcome.', $item->content);
        $this->assertSame('other', $item->author?->username);
        $this->assertSame(3, $item->author->postCount);
    }

    public function testAnUnknownPostIsRefused(): void
    {
        $this->expectException(PostNotFoundException::class);

        $this->handler()->handle(new DisplayPostQuery(ForumIds::UNKNOWN));
    }

    public function testThePostIsCachedUnderTheTopicTag(): void
    {
        $query = new DisplayPostQuery(ForumIds::REPLY);

        $this->assertSame('forum-post-item-' . ForumIds::REPLY, $query->cacheKey());
        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['forum-topics'], $query->cacheTags());
    }

    private function handler(): DisplayPostQueryHandler
    {
        return new DisplayPostQueryHandler($this->posts, $this->authors);
    }
}
