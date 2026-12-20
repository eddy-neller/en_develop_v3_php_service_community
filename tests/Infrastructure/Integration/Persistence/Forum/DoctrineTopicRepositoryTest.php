<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Forum;

use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\PostContent;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\Forum\ValueObject\TopicModeration;
use App\Domain\Forum\ValueObject\TopicTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineTopicRepositoryTest extends KernelTestCase
{
    use ForumRepositoryTestTrait;

    private const string UNKNOWN = '88888888-8888-4888-8888-888888888888';

    protected function setUp(): void
    {
        $this->bootRepositories();
        $this->seedCategories();
    }

    public function testOpenedTopicIsReadBackWithItsInitialPost(): void
    {
        $topicId = $this->openTopic(self::PC);
        $this->em->clear();

        $topic = $this->loadTopic($topicId);
        $initialPost = $this->loadPost($topic->getInitialPostId()->toString());

        $this->assertSame(self::PC, $topic->getCategoryId()->toString());
        $this->assertSame(self::ALICE, $topic->getAuthorId()?->toString());
        $this->assertSame('Bienvenue sur le forum', $topic->getTitle()->toString());
        $this->assertFalse($topic->isPinned());
        $this->assertFalse($topic->isClosed());
        $this->assertSame(1, $topic->getPostCount());
        $this->assertSame(0, $topic->getViewCount());
        $this->assertTrue($initialPost->isInitial());
        $this->assertSame($topicId, $initialPost->getTopicId()->toString());
        $this->assertNull($this->topics->findById(TopicId::fromString(self::UNKNOWN)));
    }

    public function testOpeningATopicCountsItEverywhere(): void
    {
        $topicId = $this->openTopic(self::PC);
        $initialPostId = $this->loadTopic($topicId)->getInitialPostId()->toString();

        $category = $this->row('forum_category', self::PC);
        $topic = $this->row('forum_topic', $topicId);

        $this->assertSame(1, $category['topic_count']);
        $this->assertSame(1, $category['post_count']);
        $this->assertSame($initialPostId, $category['last_post_id']);
        $this->assertSame($initialPostId, $topic['last_post_id']);
        $this->assertSame('2026-12-20 10:00:00', $topic['last_post_at']);
        $this->assertSame(1, $this->memberPostCount(self::ALICE));
        $this->assertSame(0, $this->row('forum_category', self::GAMES)['topic_count'], 'a root counts only its own topics');
        $this->assertCountersMatchTheContent();
    }

    public function testATopicInADeletedCategoryIsRefused(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->openTopic(self::UNKNOWN);
    }

    public function testMovingATopicCarriesItsCountersAndLastPosts(): void
    {
        $older = $this->openTopic(self::PC, at: '2026-12-20 09:00:00');
        $moved = $this->openTopic(self::PC, at: '2026-12-20 10:00:00');
        $this->reply($moved, at: '2026-12-20 12:00:00');
        $topic = $this->loadTopic($moved);

        $topic->moveTo(CategoryId::fromString(self::CONSOLES), new DateTimeImmutable());

        $this->topics->save($topic);

        $this->assertSame(1, $this->row('forum_category', self::PC)['topic_count']);
        $this->assertSame(1, $this->row('forum_category', self::PC)['post_count']);
        $this->assertSame($this->loadTopic($older)->getInitialPostId()->toString(), $this->row('forum_category', self::PC)['last_post_id']);
        $this->assertSame(1, $this->row('forum_category', self::CONSOLES)['topic_count']);
        $this->assertSame(2, $this->row('forum_category', self::CONSOLES)['post_count']);
        $this->assertCountersMatchTheContent();
    }

    public function testSavingWithoutMovingLeavesTheCountersAlone(): void
    {
        $topicId = $this->openTopic(self::PC);
        $topic = $this->loadTopic($topicId);

        $topic->retitle(TopicTitle::fromString('Règles de vie'), Slug::fromString('regles-de-vie'), new DateTimeImmutable());
        $topic->moderate(TopicModeration::Pin, new DateTimeImmutable());
        $topic->moderate(TopicModeration::Close, new DateTimeImmutable());

        $this->topics->save($topic);
        $this->em->clear();

        $read = $this->loadTopic($topicId);
        $this->assertSame('Règles de vie', $read->getTitle()->toString());
        $this->assertTrue($read->isPinned());
        $this->assertTrue($read->isClosed());
        $this->assertSame(1, $this->row('forum_category', self::PC)['topic_count']);
        $this->assertCountersMatchTheContent();
    }

    public function testForgettingTheAuthorAnonymizesTheTopic(): void
    {
        $topicId = $this->openTopic(self::PC);
        $topic = $this->loadTopic($topicId);

        $topic->forgetAuthor(new DateTimeImmutable());

        $this->topics->save($topic);
        $this->em->clear();

        $this->assertNull($this->loadTopic($topicId)->getAuthorId());
    }

    public function testMovingIntoADeletedCategoryIsRefused(): void
    {
        $topic = $this->loadTopic($this->openTopic(self::PC));
        $topic->moveTo(CategoryId::fromString(self::UNKNOWN), new DateTimeImmutable());

        $this->expectException(CategoryNotFoundException::class);

        $this->topics->save($topic);
    }

    public function testSavingAnUnknownTopicFails(): void
    {
        $this->expectException(TopicNotFoundException::class);

        $this->topics->save($this->unsavedTopic());
    }

    public function testDeletingATopicTakesItsPostsAndUncountsThem(): void
    {
        $kept = $this->openTopic(self::PC, at: '2026-12-20 09:00:00');
        $deleted = $this->openTopic(self::PC, self::ALICE, '2026-12-20 10:00:00');
        $this->reply($deleted, self::BOB, '2026-12-20 11:00:00');
        $this->reply($deleted, self::ALICE, '2026-12-20 12:00:00');

        $this->topics->delete($this->loadTopic($deleted));

        $this->assertNull($this->topics->findById(TopicId::fromString($deleted)));
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM forum_post WHERE topic_id = :id', ['id' => $deleted]));
        $this->assertSame(1, $this->row('forum_category', self::PC)['topic_count']);
        $this->assertSame(1, $this->row('forum_category', self::PC)['post_count']);
        $this->assertSame($this->loadTopic($kept)->getInitialPostId()->toString(), $this->row('forum_category', self::PC)['last_post_id']);
        $this->assertSame(1, $this->memberPostCount(self::ALICE));
        $this->assertSame(0, $this->memberPostCount(self::BOB));
        $this->assertCountersMatchTheContent();
    }

    public function testDeletingAnAlreadyDeletedTopicDoesNothing(): void
    {
        $this->topics->delete($this->unsavedTopic());

        $this->assertSame(0, $this->row('forum_category', self::PC)['topic_count']);
    }

    public function testFindByIdForUpdateReadsTheTopicInsideATransaction(): void
    {
        $topicId = $this->openTopic(self::PC);

        $topic = $this->em->getConnection()->transactional(fn (): ?Topic => $this->topics->findByIdForUpdate(TopicId::fromString($topicId)));

        $this->assertInstanceOf(Topic::class, $topic);
        $this->assertNull($this->em->getConnection()->transactional(fn (): ?Topic => $this->topics->findByIdForUpdate(TopicId::fromString(self::UNKNOWN))));
    }

    public function testFindByIdsKeepsTheRequestedOrderAndSkipsUnknownIds(): void
    {
        $first = $this->openTopic(self::PC);
        $second = $this->openTopic(self::MISC);

        $topics = $this->topics->findByIds([TopicId::fromString($second), TopicId::fromString(self::UNKNOWN), TopicId::fromString($first)]);

        $this->assertSame([$second, $first], array_map(static fn (Topic $topic): string => $topic->getId()->toString(), $topics));
        $this->assertSame([], $this->topics->findByIds([]));
    }

    public function testFindByAuthorReturnsOnlyTheirTopics(): void
    {
        $alices = $this->openTopic(self::PC, self::ALICE);
        $this->openTopic(self::PC, self::BOB);

        $topics = $this->topics->findByAuthor(AuthorId::fromString(self::ALICE));

        $this->assertSame([$alices], array_map(static fn (Topic $topic): string => $topic->getId()->toString(), $topics));
    }

    public function testIncrementViewCountAddsOneView(): void
    {
        $topicId = $this->openTopic(self::PC);

        $this->assertTrue($this->topics->incrementViewCount(TopicId::fromString($topicId)));
        $this->assertTrue($this->topics->incrementViewCount(TopicId::fromString($topicId)));

        $this->assertSame(2, $this->row('forum_topic', $topicId)['view_count']);
        $this->assertFalse($this->topics->incrementViewCount(TopicId::fromString(self::UNKNOWN)));
    }

    private function unsavedTopic(): Topic
    {
        $topicId = TopicId::fromString(self::UNKNOWN);
        $post = Post::writeInitial(PostId::fromString(self::UNKNOWN), $topicId, AuthorId::fromString(self::ALICE), PostContent::fromString('Bonjour à tous !'), new DateTimeImmutable());

        return Topic::open(
            id: $topicId,
            categoryId: CategoryId::fromString(self::PC),
            authorId: AuthorId::fromString(self::ALICE),
            title: TopicTitle::fromString('Bienvenue sur le forum'),
            slug: Slug::fromString('bienvenue-sur-le-forum'),
            initialPostId: $post->getId(),
            now: new DateTimeImmutable(),
        );
    }
}
