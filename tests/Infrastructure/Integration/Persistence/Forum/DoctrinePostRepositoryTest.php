<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Forum;

use App\Domain\Forum\Exception\PostNotFoundException;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\PostContent;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Infrastructure\Persistence\Doctrine\Forum\CategoryEntity;
use App\Infrastructure\Persistence\Doctrine\Forum\MemberStatsEntity;
use App\Infrastructure\Persistence\Doctrine\Forum\TopicEntity;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrinePostRepositoryTest extends KernelTestCase
{
    use ForumRepositoryTestTrait;

    private const string UNKNOWN = '88888888-8888-4888-8888-888888888888';

    protected function setUp(): void
    {
        $this->bootRepositories();
        $this->seedCategories();
    }

    public function testAReplyIsReadBackAndCountedEverywhere(): void
    {
        $topicId = $this->openTopic(self::PC);
        $replyId = $this->reply($topicId, self::BOB, '2026-12-20 11:00:00');
        $this->em->clear();

        $reply = $this->loadPost($replyId);

        $this->assertSame($topicId, $reply->getTopicId()->toString());
        $this->assertSame(self::BOB, $reply->getAuthorId()?->toString());
        $this->assertSame('Merci pour la réponse.', $reply->getContent()->toString());
        $this->assertFalse($reply->isInitial());
        $this->assertSame(2, $this->row('forum_topic', $topicId)['post_count']);
        $this->assertSame($replyId, $this->row('forum_topic', $topicId)['last_post_id']);
        $this->assertSame('2026-12-20 11:00:00', $this->row('forum_topic', $topicId)['last_post_at']);
        $this->assertSame(2, $this->row('forum_category', self::PC)['post_count']);
        $this->assertSame($replyId, $this->row('forum_category', self::PC)['last_post_id']);
        $this->assertSame(1, $this->memberPostCount(self::BOB));
        $this->assertNull($this->posts->findById(PostId::fromString(self::UNKNOWN)));
        $this->assertCountersMatchTheContent();
    }

    public function testTheCategoryLastPostIsTheMostRecentOfItsTopics(): void
    {
        $recent = $this->openTopic(self::PC, at: '2026-12-20 10:00:00');
        $old = $this->openTopic(self::PC, at: '2026-12-20 09:00:00');
        $this->reply($old, at: '2026-12-20 09:30:00');

        $this->assertSame($this->loadTopic($recent)->getInitialPostId()->toString(), $this->row('forum_category', self::PC)['last_post_id']);
        $this->assertCountersMatchTheContent();
    }

    public function testAReplyToADeletedTopicIsRefused(): void
    {
        $this->expectException(TopicNotFoundException::class);

        $this->reply(self::UNKNOWN);
    }

    public function testDeletingTheLastReplyGivesBackThePreviousLastPost(): void
    {
        $topicId = $this->openTopic(self::PC);
        $kept = $this->reply($topicId, self::BOB, '2026-12-20 11:00:00');
        $deleted = $this->reply($topicId, self::BOB, '2026-12-20 12:00:00');
        $post = $this->loadPost($deleted);
        $post->delete(new DateTimeImmutable());

        $this->posts->delete($post);

        $this->assertNull($this->posts->findById(PostId::fromString($deleted)));
        $this->assertSame(2, $this->row('forum_topic', $topicId)['post_count']);
        $this->assertSame($kept, $this->row('forum_topic', $topicId)['last_post_id']);
        $this->assertSame($kept, $this->row('forum_category', self::PC)['last_post_id']);
        $this->assertSame(1, $this->memberPostCount(self::BOB));
        $this->assertCountersMatchTheContent();
    }

    public function testDeletingTwiceUncountsOnce(): void
    {
        $topicId = $this->openTopic(self::PC);
        $post = $this->loadPost($this->reply($topicId));

        $this->posts->delete($post);
        $this->posts->delete($post);

        $this->assertSame(1, $this->row('forum_topic', $topicId)['post_count']);
        $this->assertCountersMatchTheContent();
    }

    public function testDeletingAnAnonymousReplyUncountsNoMember(): void
    {
        $topicId = $this->openTopic(self::PC);
        $post = $this->loadPost($this->reply($topicId, self::BOB));
        $post->forgetAuthor(new DateTimeImmutable());

        $this->posts->save($post);
        $this->posts->forgetAuthorStats(AuthorId::fromString(self::BOB));

        $this->posts->delete($post);

        $this->assertNull($this->memberPostCount(self::BOB));
        $this->assertSame(1, $this->row('forum_topic', $topicId)['post_count']);
        $this->assertCountersMatchTheContent();
    }

    public function testEditingChangesOnlyTheContent(): void
    {
        $topicId = $this->openTopic(self::PC);
        $postId = $this->reply($topicId);
        $post = $this->loadPost($postId);

        $post->edit(PostContent::fromString('Réponse corrigée.'), new DateTimeImmutable('2026-12-21 10:00:00'));

        $this->posts->save($post);
        $this->em->clear();

        $read = $this->loadPost($postId);
        $this->assertSame('Réponse corrigée.', $read->getContent()->toString());
        $this->assertEquals(new DateTimeImmutable('2026-12-21 10:00:00'), $read->getUpdatedAt());
        $this->assertSame(2, $this->row('forum_topic', $topicId)['post_count']);
    }

    public function testSavingAnUnknownPostFails(): void
    {
        $this->expectException(PostNotFoundException::class);

        $this->posts->save(Post::reply(
            PostId::fromString(self::UNKNOWN),
            TopicId::fromString(self::UNKNOWN),
            AuthorId::fromString(self::BOB),
            PostContent::fromString('Merci pour la réponse.'),
            new DateTimeImmutable(),
        ));
    }

    public function testListByTopicPagesFromTheInitialPost(): void
    {
        $topicId = $this->openTopic(self::PC, at: '2026-12-20 10:00:00');
        $first = $this->reply($topicId, at: '2026-12-20 11:00:00');
        $second = $this->reply($topicId, at: '2026-12-20 12:00:00');
        $initial = $this->loadTopic($topicId)->getInitialPostId()->toString();

        $page1 = $this->posts->listByTopic(TopicId::fromString($topicId), 1, 2);
        $page2 = $this->posts->listByTopic(TopicId::fromString($topicId), 2, 2);

        $this->assertSame([$initial, $first], array_map(static fn (Post $post): string => $post->getId()->toString(), $page1['items']));
        $this->assertSame([$second], array_map(static fn (Post $post): string => $post->getId()->toString(), $page2['items']));
        $this->assertSame(3, $page1['totalItems']);
        $this->assertSame(2, $page1['totalPages']);
    }

    public function testFindByAuthorReturnsOnlyTheirPosts(): void
    {
        $topicId = $this->openTopic(self::PC, self::ALICE);
        $bobs = $this->reply($topicId, self::BOB);

        $posts = $this->posts->findByAuthor(AuthorId::fromString(self::BOB));

        $this->assertSame([$bobs], array_map(static fn (Post $post): string => $post->getId()->toString(), $posts));
    }

    /**
     * Les compteurs, écrits en SQL, se relisent par les entités que les lectures de l'étape suivante
     * chargeront.
     */
    public function testTheEntitiesExposeTheStoredCounters(): void
    {
        $topicId = $this->openTopic(self::PC);
        $replyId = $this->reply($topicId, self::BOB, '2026-12-20 11:00:00');
        $this->em->clear();

        $category = $this->em->find(CategoryEntity::class, self::PC);
        $topic = $this->em->find(TopicEntity::class, $topicId);
        $stats = $this->em->find(MemberStatsEntity::class, self::BOB);

        $this->assertInstanceOf(CategoryEntity::class, $category);
        $this->assertInstanceOf(TopicEntity::class, $topic);
        $this->assertInstanceOf(MemberStatsEntity::class, $stats);
        $this->assertSame(2, $category->getPostCount());
        $this->assertSame($replyId, $category->getLastPostId()?->toString());
        $this->assertSame($replyId, $topic->getLastPostId()?->toString());
        $this->assertEquals(new DateTimeImmutable('2026-12-20 11:00:00'), $topic->getLastPostAt());
        $this->assertSame(self::BOB, $stats->getUserAccountId()->toString());
        $this->assertSame(1, $stats->getPostCount());
    }

    public function testForgetAuthorStatsRemovesTheirCount(): void
    {
        $this->openTopic(self::PC, self::ALICE);

        $this->posts->forgetAuthorStats(AuthorId::fromString(self::ALICE));

        $this->assertNull($this->memberPostCount(self::ALICE));
    }
}
