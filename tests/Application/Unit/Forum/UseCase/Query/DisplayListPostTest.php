<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Query;

use App\Application\Forum\ReadModel\PostItem;
use App\Application\Forum\UseCase\Query\DisplayListPost\DisplayListPostQuery;
use App\Application\Forum\UseCase\Query\DisplayListPost\DisplayListPostQueryHandler;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayListPostTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testThePostsOfATopicWithTheirAuthors(): void
    {
        $this->storeTopic();
        $this->storePost();

        $list = $this->handler()->handle(new DisplayListPostQuery(ForumIds::TOPIC, '1', '20'));

        $this->assertSame([ForumIds::INITIAL_POST, ForumIds::REPLY], array_map(static fn (PostItem $item): string => $item->id, $list->items));
        $this->assertSame(['member', 'other'], array_map(static fn (PostItem $item): ?string => $item->author?->username, $list->items));
        $this->assertSame(2, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
        $this->assertSame(['topicId' => ForumIds::TOPIC, 'page' => 1, 'itemsPerPage' => 20], $this->posts->lastListArguments);
        $this->assertCount(1, $this->authors->calls);
    }

    public function testAnUnknownTopicIsRefused(): void
    {
        $this->expectException(TopicNotFoundException::class);

        $this->handler()->handle(new DisplayListPostQuery(ForumIds::UNKNOWN));
    }

    public function testTheCacheKeyFollowsTheTopicAndThePage(): void
    {
        $query = new DisplayListPostQuery(ForumIds::TOPIC, '1');

        $this->assertStringStartsWith('forum-post-list-', $query->cacheKey());
        $this->assertNotSame($query->cacheKey(), new DisplayListPostQuery(ForumIds::TOPIC, '2')->cacheKey());
        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['forum-topics'], $query->cacheTags());
    }

    private function handler(): DisplayListPostQueryHandler
    {
        return new DisplayListPostQueryHandler($this->topics, $this->posts, $this->authors);
    }
}
