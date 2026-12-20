<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Forum;

use App\Domain\Forum\ValueObject\TopicId;
use App\Infrastructure\Persistence\Doctrine\Forum\DoctrineForumActivityReader;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineForumActivityReaderTest extends KernelTestCase
{
    use ForumRepositoryTestTrait;

    private DoctrineForumActivityReader $reader;

    protected function setUp(): void
    {
        $this->bootRepositories();
        $this->seedCategories();
        $this->reader = new DoctrineForumActivityReader($this->em);
    }

    public function testCategoriesGiveEachItsOwnPostCountAndLastPost(): void
    {
        $topicId = $this->openTopic(self::PC, self::ALICE, '2026-12-20 10:00:00');
        $replyId = $this->reply($topicId, self::BOB, '2026-12-20 11:00:00');

        $activity = $this->reader->categories();

        $this->assertCount(4, $activity);
        $this->assertSame(2, $activity[self::PC]->postCount);
        $this->assertSame($replyId, $activity[self::PC]->lastPost?->postId);
        $this->assertSame($topicId, $activity[self::PC]->lastPost->topicId);
        $this->assertSame('Bienvenue sur le forum', $activity[self::PC]->lastPost->topicTitle);
        $this->assertSame(self::BOB, $activity[self::PC]->lastPost->authorId);
        $this->assertEquals(new DateTimeImmutable('2026-12-20 11:00:00'), $activity[self::PC]->lastPost->createdAt);
        $this->assertSame(0, $activity[self::GAMES]->postCount, 'a root counts only its own topics');
        $this->assertNull($activity[self::GAMES]->lastPost);
    }

    public function testLastPostsOfTopicsSkipsUnknownTopics(): void
    {
        $topicId = $this->openTopic(self::PC, self::ALICE, '2026-12-20 10:00:00');
        $initialPostId = $this->loadTopic($topicId)->getInitialPostId()->toString();

        $lastPosts = $this->reader->lastPostsOfTopics([TopicId::fromString($topicId), TopicId::fromString('88888888-8888-4888-8888-888888888888')]);

        $this->assertSame([$topicId], array_keys($lastPosts));
        $this->assertSame($initialPostId, $lastPosts[$topicId]->postId);
        $this->assertSame(self::ALICE, $lastPosts[$topicId]->authorId);
        $this->assertSame([], $this->reader->lastPostsOfTopics([]));
    }
}
