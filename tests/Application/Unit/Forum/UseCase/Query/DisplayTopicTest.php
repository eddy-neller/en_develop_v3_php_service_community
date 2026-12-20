<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Query;

use App\Application\Forum\UseCase\Query\DisplayTopic\DisplayTopicQuery;
use App\Application\Forum\UseCase\Query\DisplayTopic\DisplayTopicQueryHandler;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayTopicTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testATopicWithItsInitialPost(): void
    {
        $this->storeTopic();

        $item = $this->handler()->handle(new DisplayTopicQuery(ForumIds::TOPIC));

        $this->assertSame('Welcome to the forum', $item->title);
        $this->assertSame(7, $item->viewCount);
        $this->assertSame(ForumIds::INITIAL_POST, $item->initialPost?->id);
        $this->assertSame('member', $item->initialPost->author?->username);
    }

    public function testAnAnonymizedTopicHasNoAuthor(): void
    {
        $this->storeTopic(authorId: null);

        $item = $this->handler()->handle(new DisplayTopicQuery(ForumIds::TOPIC));

        $this->assertNull($item->authorId);
        $this->assertNull($item->author);
        $this->assertNull($item->initialPost?->author);
    }

    public function testATopicWhoseInitialPostIsGoneStillReads(): void
    {
        $this->storeTopic();
        $this->posts->posts = [];

        $this->assertNull($this->handler()->handle(new DisplayTopicQuery(ForumIds::TOPIC))->initialPost);
    }

    public function testAnUnknownTopicIsRefused(): void
    {
        $this->expectException(TopicNotFoundException::class);

        $this->handler()->handle(new DisplayTopicQuery(ForumIds::UNKNOWN));
    }

    public function testTheTopicIsCachedUnderTheTopicTag(): void
    {
        $query = new DisplayTopicQuery(ForumIds::TOPIC);

        $this->assertSame('forum-topic-item-' . ForumIds::TOPIC, $query->cacheKey());
        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['forum-topics'], $query->cacheTags());
    }

    private function handler(): DisplayTopicQueryHandler
    {
        return new DisplayTopicQueryHandler($this->topics, $this->posts, $this->activity, $this->authors);
    }
}
