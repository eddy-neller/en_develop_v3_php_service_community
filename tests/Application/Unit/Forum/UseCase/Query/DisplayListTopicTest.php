<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Query;

use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Forum\UseCase\Query\DisplayListTopic\DisplayListTopicQuery;
use App\Application\Forum\UseCase\Query\DisplayListTopic\DisplayListTopicQueryHandler;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayListTopicTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testTheWholeForumWithAuthorsAndLastPosts(): void
    {
        $this->storeTopic();
        $this->storeTopic(ForumIds::OTHER_TOPIC, ForumIds::MISC, ForumIds::OTHER_MEMBER, initialPostId: ForumIds::OTHER_INITIAL_POST);
        $this->activity->topics[ForumIds::TOPIC] = $this->lastPost(ForumIds::REPLY, ForumIds::TOPIC, ForumIds::OTHER_MEMBER, '2026-01-03 10:00:00');

        $list = $this->handler()->handle(new DisplayListTopicQuery(page: '2', itemsPerPage: '10'));

        $this->assertSame([ForumIds::TOPIC, ForumIds::OTHER_TOPIC], array_map(static fn (TopicItem $item): string => $item->id, $list->items));
        $this->assertSame('member', $list->items[0]->author?->username);
        $this->assertSame('other', $list->items[0]->lastPost?->author?->username);
        $this->assertNull($list->items[1]->lastPost);
        $this->assertNull($list->items[0]->initialPost, 'a list carries no initial post');
        $this->assertSame(2, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
        $this->assertSame(['categoryIds' => null, 'pinned' => null, 'closed' => null, 'search' => null, 'page' => 2, 'itemsPerPage' => 10], $this->topics->lastListArguments);
        $this->assertCount(1, $this->authors->calls, 'one directory call for the whole page');
    }

    public function testACategoryListsItsOwnTopicsOnly(): void
    {
        $this->handler()->handle(new DisplayListTopicQuery(categoryId: ForumIds::GAMES));

        $this->assertSame(
            ['categoryIds' => [ForumIds::GAMES], 'pinned' => null, 'closed' => null, 'search' => null, 'page' => 1, 'itemsPerPage' => 30],
            $this->topics->lastListArguments,
        );
    }

    public function testARootListsItsSubcategoriesTopicsTooOnDemand(): void
    {
        $this->handler()->handle(new DisplayListTopicQuery(categoryId: ForumIds::GAMES, pinned: true, closed: false, includeSubcategories: true));

        $this->assertSame(
            ['categoryIds' => [ForumIds::GAMES, ForumIds::PC, ForumIds::CONSOLES], 'pinned' => true, 'closed' => false, 'search' => null, 'page' => 1, 'itemsPerPage' => 30],
            $this->topics->lastListArguments,
        );
    }

    public function testTheSearchIsTrimmedAndABlankOneIgnored(): void
    {
        $this->handler()->handle(new DisplayListTopicQuery(search: ' Café '));
        $this->assertSame('Café', $this->topics->lastListArguments['search'] ?? null);

        $this->handler()->handle(new DisplayListTopicQuery(search: '  '));
        $this->assertSame(
            ['categoryIds' => null, 'pinned' => null, 'closed' => null, 'search' => null, 'page' => 1, 'itemsPerPage' => 30],
            $this->topics->lastListArguments,
        );
    }

    public function testAnUnknownCategoryIsRefused(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->handler()->handle(new DisplayListTopicQuery(categoryId: ForumIds::UNKNOWN));
    }

    public function testTheCacheKeyFollowsEveryFilter(): void
    {
        $query = new DisplayListTopicQuery('1', '30', ForumIds::GAMES, true);

        $this->assertStringStartsWith('forum-topic-list-', $query->cacheKey());
        $this->assertNotSame($query->cacheKey(), new DisplayListTopicQuery('1', '30', ForumIds::GAMES, true, false)->cacheKey());
        $this->assertNotSame($query->cacheKey(), new DisplayListTopicQuery('1', '30', ForumIds::GAMES, true, includeSubcategories: true)->cacheKey());
        $this->assertNotSame($query->cacheKey(), new DisplayListTopicQuery('1', '30', ForumIds::GAMES, true, search: 'café')->cacheKey());
        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['forum-topics'], $query->cacheTags());
    }

    private function handler(): DisplayListTopicQueryHandler
    {
        return new DisplayListTopicQueryHandler($this->categories, $this->topics, $this->activity, $this->authors);
    }
}
