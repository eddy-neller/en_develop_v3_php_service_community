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
use Doctrine\ORM\TransactionRequiredException;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * Deux sujets supprimés en même temps peuvent avoir des auteurs communs : décomptés dans un ordre
     * quelconque, ils s'interbloqueraient. `cmin` est le rang, dans la transaction, de la commande
     * qui a écrit la ligne.
     */
    public function testDeletingATopicUncountsItsAuthorsInTheOrderOfTheirIds(): void
    {
        $topicId = $this->openTopic(self::PC, self::BOB);
        $authors = [self::BOB];

        foreach (['f', '3', 'c', '1', 'a', '8'] as $digit) {
            $author = str_replace('6666', str_repeat($digit, 4), '66666666-6666-4666-8666-666666666666');
            $this->reply($topicId, $author);
            $authors[] = $author;
        }

        sort($authors);

        // Sur une petite table, PostgreSQL regroupe les auteurs en les triant : l'ordre serait bon par
        // chance. Sans ce plan, il les hache, comme sur une grande table.
        $this->em->getConnection()->executeStatement('SET LOCAL enable_sort = off');
        $this->topics->delete($this->loadTopic($topicId));

        $this->assertSame($authors, $this->em->getConnection()->fetchFirstColumn(
            'SELECT user_account_id FROM forum_member_stats ORDER BY cmin::text::bigint',
        ));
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

    /**
     * L'ordre du résultat est celui des verrous : le même, quel que soit l'ordre demandé.
     */
    public function testFindByIdsForUpdateLocksInTheOrderOfTheIdsAndSkipsUnknownOnes(): void
    {
        $ids = [$this->openTopic(self::PC), $this->openTopic(self::MISC), $this->openTopic(self::PC)];
        sort($ids);

        $find = fn (string ...$requested): array => $this->em->getConnection()->transactional(
            fn (): array => array_keys($this->topics->findByIdsForUpdate(array_map(TopicId::fromString(...), array_values($requested)))),
        );

        $this->assertSame($ids, $find(...$ids));
        $this->assertSame($ids, $find(self::UNKNOWN, ...array_reverse($ids)));
        $this->assertSame([], $this->topics->findByIdsForUpdate([]));
    }

    public function testFindByIdsForUpdateNeedsATransactionToHoldItsLocks(): void
    {
        $topicId = $this->openTopic(self::PC);

        $this->expectException(TransactionRequiredException::class);

        $this->topics->findByIdsForUpdate([TopicId::fromString($topicId)]);
    }

    /**
     * L'ordre du résultat est celui des verrous.
     */
    public function testFindByAuthorForUpdateLocksOnlyTheirTopicsInTheOrderOfTheIds(): void
    {
        $alices = [$this->openTopic(self::PC, self::ALICE), $this->openTopic(self::MISC, self::ALICE), $this->openTopic(self::PC, self::ALICE)];
        $this->openTopic(self::PC, self::BOB);
        sort($alices);

        $topics = $this->em->getConnection()->transactional(fn (): array => $this->topics->findByAuthorForUpdate(AuthorId::fromString(self::ALICE)));

        $this->assertSame($alices, $this->ids($topics));
    }

    public function testFindByAuthorForUpdateNeedsATransactionToHoldItsLocks(): void
    {
        $this->expectException(TransactionRequiredException::class);

        $this->topics->findByAuthorForUpdate(AuthorId::fromString(self::ALICE));
    }

    public function testListPutsPinnedTopicsFirstThenTheMostRecentActivity(): void
    {
        $old = $this->openTopic(self::PC, at: '2026-12-20 08:00:00');
        $recent = $this->openTopic(self::CONSOLES, at: '2026-12-20 09:00:00');
        $revived = $this->openTopic(self::PC, at: '2026-12-20 07:00:00');
        $this->reply($revived, at: '2026-12-20 10:00:00');
        $pinned = $this->openTopic(self::MISC, at: '2026-12-20 06:00:00');
        $this->pin($pinned);

        $all = $this->topics->list(null, null, null, null, 1, 10);
        $page2 = $this->topics->list(null, null, null, null, 2, 3);

        $this->assertSame([$pinned, $revived, $recent, $old], $this->ids($all['items']));
        $this->assertSame(4, $all['totalItems']);
        $this->assertSame(1, $all['totalPages']);
        $this->assertSame([$old], $this->ids($page2['items']));
        $this->assertSame(2, $page2['totalPages']);
    }

    public function testListFiltersByCategoriesAndFlags(): void
    {
        $pc = $this->openTopic(self::PC);
        $consoles = $this->openTopic(self::CONSOLES);
        $pinned = $this->openTopic(self::MISC);
        $this->pin($pinned);

        $games = $this->topics->list([CategoryId::fromString(self::PC), CategoryId::fromString(self::CONSOLES)], null, null, null, 1, 10);

        $this->assertEqualsCanonicalizing([$pc, $consoles], $this->ids($games['items']));
        $this->assertSame([$pinned], $this->ids($this->topics->list(null, true, null, null, 1, 10)['items']));
        $this->assertSame([], $this->topics->list(null, null, true, null, 1, 10)['items']);
        $this->assertSame(3, $this->topics->list(null, null, false, null, 1, 10)['totalItems']);
    }

    /**
     * @param list<string> $expectedTitles
     */
    #[DataProvider('provideSearches')]
    public function testListSearchesTheTitleAndTheAuthor(string $search, array $expectedTitles): void
    {
        $this->openTopic(self::PC, at: '2026-12-20 09:00:00', title: 'Café 100% Crème');
        $this->openTopic(self::MISC, at: '2026-12-20 08:00:00', title: 'Le cafe du matin');
        $this->openTopic(self::PC, authorId: self::BOB, at: '2026-12-20 07:00:00', title: 'Langage');
        $this->em->getConnection()->insert('member', [
            'user_account_id' => self::BOB,
            'username' => 'Zoé',
            'status' => 'active',
            'profile' => '{}',
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ]);

        $result = $this->topics->list(null, null, null, $search, 1, 10);

        $this->assertSame($expectedTitles, array_map(static fn (Topic $topic): string => $topic->getTitle()->toString(), $result['items']));
        $this->assertSame(count($expectedTitles), $result['totalItems']);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideSearches(): iterable
    {
        yield 'without the accents, whatever the case' => ['CAFE', ['Café 100% Crème', 'Le cafe du matin']];
        yield 'with an accent the title lacks' => ['langàge', ['Langage']];
        yield 'a percent sign is a character' => ['0% c', ['Café 100% Crème']];
        yield 'the author, without the accents' => ['ZOE', ['Langage']];
        yield 'nothing found' => ['l%e', []];
    }

    /**
     * Les compteurs sont écrits en SQL : sans relecture, le sujet déjà chargé dans la requête
     * garderait ses anciens chiffres, et la réponse de la commande les montrerait.
     */
    public function testATopicLoadedBeforeAWriteShowsTheNewCounters(): void
    {
        $topicId = $this->openTopic(self::PC);
        $this->assertSame(1, $this->loadTopic($topicId)->getPostCount());
        $this->assertSame(1, $this->loadCategory(self::PC)->getTopicCount());

        $this->reply($topicId);

        $this->assertSame(2, $this->loadTopic($topicId)->getPostCount());
    }

    public function testIncrementViewCountAddsOneView(): void
    {
        $topicId = $this->openTopic(self::PC);

        $this->assertTrue($this->topics->incrementViewCount(TopicId::fromString($topicId)));
        $this->assertTrue($this->topics->incrementViewCount(TopicId::fromString($topicId)));

        $this->assertSame(2, $this->row('forum_topic', $topicId)['view_count']);
        $this->assertFalse($this->topics->incrementViewCount(TopicId::fromString(self::UNKNOWN)));
    }

    private function pin(string $topicId): void
    {
        $topic = $this->loadTopic($topicId);
        $topic->moderate(TopicModeration::Pin, new DateTimeImmutable());

        $this->topics->save($topic);
    }

    /**
     * @param list<Topic> $topics
     *
     * @return list<string>
     */
    private function ids(array $topics): array
    {
        return array_map(static fn (Topic $topic): string => $topic->getId()->toString(), $topics);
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
