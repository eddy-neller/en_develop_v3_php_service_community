<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\News;

use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Exception\CommentNotFoundException;
use App\Domain\News\Model\Comment;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\News\ValueObject\CommentContent;
use App\Domain\News\ValueObject\CommentId;
use App\Infrastructure\Adapter\Uuid\RamseyUuidGenerator;
use App\Infrastructure\Persistence\Doctrine\News\CommentEntity;
use App\Infrastructure\Persistence\Doctrine\News\CommentMapper;
use App\Infrastructure\Persistence\Doctrine\News\DoctrineCommentRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineCommentRepositoryTest extends KernelTestCase
{
    use NewsRepositoryTestTrait;

    private const string ARTICLE_ID = '11111111-1111-4111-8111-111111111111';

    private const string OTHER_ARTICLE_ID = '22222222-2222-4222-8222-222222222222';

    private const string FIRST_ID = 'c1111111-1111-4111-8111-111111111111';

    private const string SECOND_ID = 'c2222222-2222-4222-8222-222222222222';

    private const string THIRD_ID = 'c3333333-3333-4333-8333-333333333333';

    private const string ALICE = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private const string BOB = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    private EntityManagerInterface $em;

    private DoctrineCommentRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        $this->em = $em;
        $this->repository = new DoctrineCommentRepository($em, new CommentMapper($em), new RamseyUuidGenerator());
        $this->insertArticle($em, self::ARTICLE_ID, commentCount: 5);
        $this->insertArticle($em, self::OTHER_ARTICLE_ID);
    }

    public function testNextIdentityDrawsADifferentIdentifierEachTime(): void
    {
        $this->assertFalse($this->repository->nextIdentity()->equals($this->repository->nextIdentity()));
    }

    public function testAddStoresTheCommentAndCountsItOnItsArticle(): void
    {
        $this->repository->add($this->comment(self::FIRST_ID, author: self::ALICE));
        $this->em->clear();

        $comment = $this->repository->findById(CommentId::fromString(self::FIRST_ID));

        $this->assertNotNull($comment);
        $this->assertSame(self::ARTICLE_ID, $comment->getArticleId()->toString());
        $this->assertSame(self::ALICE, $comment->getAuthorId()?->toString());
        $this->assertSame('Great article!', $comment->getContent()->toString());
        $this->assertSame(6, $this->commentCountOf(self::ARTICLE_ID));
        $this->assertSame(0, $this->commentCountOf(self::OTHER_ARTICLE_ID));
    }

    public function testAddUnderAnArticleThatDisappearedIsAnArticleNotFound(): void
    {
        $this->expectException(ArticleNotFoundException::class);

        $this->repository->add($this->comment(self::FIRST_ID, articleId: '99999999-9999-4999-8999-999999999999'));
    }

    public function testFindByIdReturnsNullForAnUnknownComment(): void
    {
        $this->assertNull($this->repository->findById(CommentId::fromString(self::FIRST_ID)));
    }

    public function testSavePersistsAnEditAndAForgottenAuthor(): void
    {
        $this->repository->add($this->comment(self::FIRST_ID, author: self::ALICE));
        $this->em->clear();
        $comment = $this->repository->findById(CommentId::fromString(self::FIRST_ID));
        $this->assertNotNull($comment);

        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $comment->edit(CommentContent::fromString('Nice reading.'), $now);
        $comment->forgetAuthor($now);

        $this->repository->save($comment);
        $this->em->clear();

        $reloaded = $this->repository->findById(CommentId::fromString(self::FIRST_ID));
        $this->assertNotNull($reloaded);
        $this->assertSame('Nice reading.', $reloaded->getContent()->toString());
        $this->assertNull($reloaded->getAuthorId());
        $this->assertSame('2026-02-01 10:00:00', $reloaded->getUpdatedAt()->format('Y-m-d H:i:s'));
        $this->assertSame(6, $this->commentCountOf(self::ARTICLE_ID), 'Une correction ne compte pas.');
    }

    public function testSaveThrowsForACommentThatIsNotStored(): void
    {
        $this->expectException(CommentNotFoundException::class);

        $this->repository->save($this->comment(self::FIRST_ID));
    }

    public function testDeleteRemovesTheCommentAndUncountsItOnce(): void
    {
        $this->repository->add($this->comment(self::FIRST_ID));
        $this->em->clear();

        $this->repository->delete($this->comment(self::FIRST_ID));
        $this->repository->delete($this->comment(self::FIRST_ID));

        $this->em->clear();

        $this->assertNull($this->repository->findById(CommentId::fromString(self::FIRST_ID)));
        $this->assertSame(5, $this->commentCountOf(self::ARTICLE_ID));
    }

    public function testListByArticleReadsItsCommentsOldestFirst(): void
    {
        $this->insertComment($this->em, self::THIRD_ID, self::ARTICLE_ID, createdAt: '2026-01-04 10:00:00');
        $this->insertComment($this->em, self::FIRST_ID, self::ARTICLE_ID, createdAt: '2026-01-02 10:00:00');
        $this->insertComment($this->em, self::SECOND_ID, self::ARTICLE_ID, createdAt: '2026-01-02 10:00:00');
        $this->insertComment($this->em, '44444444-4444-4444-8444-444444444444', self::OTHER_ARTICLE_ID);

        $firstPage = $this->repository->listByArticle(ArticleId::fromString(self::ARTICLE_ID), 1, 2);
        $secondPage = $this->repository->listByArticle(ArticleId::fromString(self::ARTICLE_ID), 2, 2);

        $this->assertSame(3, $firstPage['totalItems']);
        $this->assertSame(2, $firstPage['totalPages']);
        $this->assertSame([self::FIRST_ID, self::SECOND_ID], $this->ids($firstPage['items']));
        $this->assertSame([self::THIRD_ID], $this->ids($secondPage['items']));
    }

    public function testFindByAuthorReturnsHisCommentsUnderEveryArticle(): void
    {
        $this->insertComment($this->em, self::FIRST_ID, self::ARTICLE_ID, self::ALICE);
        $this->insertComment($this->em, self::SECOND_ID, self::OTHER_ARTICLE_ID, self::ALICE);
        $this->insertComment($this->em, self::THIRD_ID, self::ARTICLE_ID, self::BOB);

        $this->assertSame([self::FIRST_ID, self::SECOND_ID], $this->ids($this->repository->findByAuthor(AuthorId::fromString(self::ALICE))));
    }

    public function testMappingRoundTripLeavesAnEmptyChangeset(): void
    {
        $this->insertComment($this->em, self::FIRST_ID, self::ARTICLE_ID, self::ALICE);
        $entity = $this->em->find(CommentEntity::class, self::FIRST_ID);
        $this->assertInstanceOf(CommentEntity::class, $entity);

        $mapper = new CommentMapper($this->em);
        $mapper->toDoctrine($mapper->toDomain($entity), $entity);

        $unitOfWork = $this->em->getUnitOfWork();
        $unitOfWork->computeChangeSets();

        $this->assertSame([], $unitOfWork->getEntityChangeSet($entity));
    }

    private function commentCountOf(string $articleId): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT comment_count FROM news_article WHERE id = :id', ['id' => $articleId]);
    }

    /**
     * @param list<Comment> $comments
     *
     * @return list<string>
     */
    private function ids(array $comments): array
    {
        return array_map(static fn (Comment $comment): string => $comment->getId()->toString(), $comments);
    }

    private function comment(string $id, ?string $author = self::BOB, string $articleId = self::ARTICLE_ID): Comment
    {
        $createdAt = new DateTimeImmutable('2026-01-02 10:00:00');

        return Comment::reconstitute(
            id: CommentId::fromString($id),
            articleId: ArticleId::fromString($articleId),
            authorId: null !== $author ? AuthorId::fromString($author) : null,
            content: CommentContent::fromString('Great article!'),
            createdAt: $createdAt,
            updatedAt: $createdAt,
        );
    }
}
