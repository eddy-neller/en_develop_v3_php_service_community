<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\News;

use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Exception\ArticleTitleAlreadyUsedException;
use App\Domain\News\Model\Article;
use App\Domain\News\ValueObject\ArticleContent;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\ArticleTitle;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Adapter\Uuid\RamseyUuidGenerator;
use App\Infrastructure\Persistence\Doctrine\News\ArticleEntity;
use App\Infrastructure\Persistence\Doctrine\News\ArticleMapper;
use App\Infrastructure\Persistence\Doctrine\News\DoctrineArticleRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineArticleRepositoryTest extends KernelTestCase
{
    use NewsRepositoryTestTrait;

    private const string FIRST_ID = '11111111-1111-4111-8111-111111111111';

    private const string SECOND_ID = '22222222-2222-4222-8222-222222222222';

    private const string THIRD_ID = '33333333-3333-4333-8333-333333333333';

    private const string FOURTH_ID = '44444444-4444-4444-8444-444444444444';

    private const string ALICE = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private const string BOB = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    private EntityManagerInterface $em;

    private DoctrineArticleRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        $this->em = $em;
        $this->repository = new DoctrineArticleRepository($em, new ArticleMapper(), new RamseyUuidGenerator());
    }

    public function testNextIdentityDrawsADifferentIdentifierEachTime(): void
    {
        $this->assertFalse($this->repository->nextIdentity()->equals($this->repository->nextIdentity()));
    }

    public function testAddedArticleIsReadBackWithItsAuthorAndTranslations(): void
    {
        $this->repository->add($this->article(self::FIRST_ID, author: self::ALICE, imageName: 'abc.png'));
        $this->em->clear();

        $article = $this->repository->findById(ArticleId::fromString(self::FIRST_ID));

        $this->assertNotNull($article);
        $this->assertSame(self::ALICE, $article->getAuthorId()?->toString());
        $this->assertSame(['en' => 'Article 11111111', 'fr' => 'Article 11111111 en français'], $article->getTitle()->toArray());
        $this->assertSame('article-11111111', $article->getSlug()->toString());
        $this->assertSame(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.'], $article->getContent()->toArray());
        $this->assertSame(3, $article->getCommentCount());
        $this->assertTrue($article->isPublished());
        $this->assertSame('abc.png', $article->getImageName());
    }

    public function testFindByIdReturnsNullForAnUnknownArticle(): void
    {
        $this->assertNull($this->repository->findById(ArticleId::fromString(self::FIRST_ID)));
    }

    /**
     * `save()` ne réécrit jamais le compteur : un commentaire écrit entre la lecture de l'article
     * et son enregistrement n'est pas perdu.
     */
    public function testSavePersistsARevisionWithoutOverwritingTheCommentCount(): void
    {
        $this->repository->add($this->article(self::FIRST_ID));
        $this->em->clear();
        $article = $this->repository->findById(ArticleId::fromString(self::FIRST_ID));
        $this->assertNotNull($article);
        $this->em->getConnection()->executeStatement('UPDATE news_article SET comment_count = 7 WHERE id = :id', ['id' => self::FIRST_ID]);

        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $article->revise(null, null, ArticleContent::fromTranslations(['en' => 'Closed for maintenance.']), $now);
        $article->unpublish($now);

        $this->repository->save($article);
        $this->em->clear();

        $reloaded = $this->repository->findById(ArticleId::fromString(self::FIRST_ID));
        $this->assertNotNull($reloaded);
        $this->assertSame(['en' => 'Closed for maintenance.'], $reloaded->getContent()->toArray());
        $this->assertFalse($reloaded->isPublished());
        $this->assertSame(7, $reloaded->getCommentCount());
        $this->assertSame('2026-02-01 10:00:00', $reloaded->getUpdatedAt()->format('Y-m-d H:i:s'));
    }

    public function testSavePersistsAForgottenAuthor(): void
    {
        $this->repository->add($this->article(self::FIRST_ID, author: self::ALICE));
        $this->em->clear();
        $article = $this->repository->findById(ArticleId::fromString(self::FIRST_ID));
        $this->assertNotNull($article);

        $article->forgetAuthor(new DateTimeImmutable('2026-02-01 10:00:00'));
        $this->repository->save($article);
        $this->em->clear();

        $reloaded = $this->repository->findById(ArticleId::fromString(self::FIRST_ID));
        $this->assertNotNull($reloaded);
        $this->assertNull($reloaded->getAuthorId());
    }

    public function testSaveThrowsForAnArticleThatIsNotStored(): void
    {
        $this->expectException(ArticleNotFoundException::class);

        $this->repository->save($this->article(self::FIRST_ID));
    }

    public function testDeleteRemovesTheArticleAndItsComments(): void
    {
        $this->repository->add($this->article(self::FIRST_ID));
        $this->insertComment($this->em, '55555555-5555-4555-8555-555555555555', self::FIRST_ID);

        $this->repository->delete($this->article(self::FIRST_ID));
        $this->em->clear();

        $this->assertNull($this->repository->findById(ArticleId::fromString(self::FIRST_ID)));
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM news_comment'));
    }

    public function testDeleteIgnoresAnArticleAlreadyGone(): void
    {
        $this->repository->delete($this->article(self::FIRST_ID));

        $this->assertNull($this->repository->findById(ArticleId::fromString(self::FIRST_ID)));
    }

    public function testIsTitleOrSlugTakenChecksTheEnglishTitleAndTheSlugAndIgnoresTheArticleItself(): void
    {
        $this->repository->add($this->article(self::FIRST_ID));

        $this->assertTrue($this->repository->isTitleOrSlugTaken(ArticleTitle::fromTranslations(['en' => 'Article 11111111']), Slug::fromString('other')));
        $this->assertTrue($this->repository->isTitleOrSlugTaken(ArticleTitle::fromTranslations(['en' => 'Other']), Slug::fromString('article-11111111')));
        $this->assertFalse(
            $this->repository->isTitleOrSlugTaken(ArticleTitle::fromTranslations(['en' => 'Other', 'fr' => 'Article 11111111']), Slug::fromString('other')),
            'Seul le titre anglais est unique.',
        );
        $this->assertFalse($this->repository->isTitleOrSlugTaken(
            ArticleTitle::fromTranslations(['en' => 'Article 11111111']),
            Slug::fromString('article-11111111'),
            ArticleId::fromString(self::FIRST_ID),
        ));
    }

    /**
     * Deux créations qui ont passé ensemble le contrôle du cas d'usage : la contrainte unique
     * répond le même 409 que lui.
     */
    public function testTheUniqueConstraintBecomesADomainConflict(): void
    {
        $this->repository->add($this->article(self::FIRST_ID));

        $this->expectException(ArticleTitleAlreadyUsedException::class);

        $this->repository->add($this->article(self::SECOND_ID, title: 'Article 11111111'));
    }

    public function testFindByAuthorReturnsOnlyHisArticlesPublishedOrNot(): void
    {
        $this->repository->add($this->article(self::FIRST_ID, author: self::ALICE));
        $this->repository->add($this->article(self::SECOND_ID, author: self::ALICE, published: false));
        $this->repository->add($this->article(self::THIRD_ID, author: self::BOB));
        $this->repository->add($this->article(self::FOURTH_ID));

        $this->assertSame([self::FIRST_ID, self::SECOND_ID], $this->ids($this->repository->findByAuthor(AuthorId::fromString(self::ALICE))));
    }

    /**
     * @return iterable<string, array{string|null, bool, bool|null, list<string>}>
     */
    public static function provideReaders(): iterable
    {
        $published = 'Published by Alice';
        $orphan = 'Pending without author';
        $pendingAlice = 'Pending by Alice';
        $pendingBob = 'Pending by Bob';

        yield 'anonymous' => [null, false, null, [$published]];
        yield 'anonymous asking for pending ones' => [null, false, false, []];
        yield 'Alice' => [self::ALICE, false, null, [$pendingAlice, $published]];
        yield 'Alice asking for pending ones' => [self::ALICE, false, false, [$pendingAlice]];
        yield 'Bob' => [self::BOB, false, null, [$pendingBob, $published]];
        yield 'administrator' => [self::BOB, true, null, [$pendingAlice, $pendingBob, $orphan, $published]];
        yield 'administrator asking for pending ones' => [self::BOB, true, false, [$pendingAlice, $pendingBob, $orphan]];
        yield 'administrator asking for published ones' => [self::BOB, true, true, [$published]];
    }

    /**
     * La même règle que `Article::isVisibleTo()`, traduite en requête : total et pages compris.
     *
     * @param list<string> $expectedTitles
     */
    #[DataProvider('provideReaders')]
    public function testListShowsEachReaderWhatHeMaySee(?string $viewer, bool $canSeeUnpublished, ?bool $published, array $expectedTitles): void
    {
        $this->repository->add($this->article(self::FIRST_ID, author: self::ALICE, title: 'Published by Alice'));
        $this->repository->add($this->article(self::SECOND_ID, author: self::ALICE, published: false, title: 'Pending by Alice'));
        $this->repository->add($this->article(self::THIRD_ID, author: self::BOB, published: false, title: 'Pending by Bob'));
        $this->repository->add($this->article(self::FOURTH_ID, published: false, title: 'Pending without author'));

        $result = $this->repository->list(
            viewer: null !== $viewer ? AuthorId::fromString($viewer) : null,
            canSeeUnpublished: $canSeeUnpublished,
            published: $published,
            search: null,
            orderBy: ['title' => 'ASC'],
            page: 1,
            itemsPerPage: 10,
        );

        $this->assertSame($expectedTitles, array_map(static fn (Article $article): string => $article->getTitle()->toString(), $result['items']));
        $this->assertSame(count($expectedTitles), $result['totalItems']);
    }

    /**
     * @param list<string> $expectedIds
     */
    #[DataProvider('provideSearches')]
    public function testListSearchesTheTitleAndTheContentInEveryLanguageAndTheAuthor(string $search, array $expectedIds): void
    {
        $this->insertMember(self::ALICE, 'Zoé');
        $this->insertMember(self::BOB, 'Gaston', 'deleted');
        $this->repository->add($this->article(self::FIRST_ID, author: self::ALICE, title: 'Summer', french: 'Été 100% soleil'));
        $this->repository->add($this->article(self::SECOND_ID, author: self::BOB, title: 'Cafe news', french: 'Le comptoir', content: ['en' => 'Open late.', 'fr' => 'Fermé à la Noël.']));
        $this->repository->add($this->article(self::THIRD_ID, author: self::ALICE, published: false, title: 'Summer draft'));

        $result = $this->repository->list(null, false, null, $search, ['title' => 'ASC'], 1, 10);

        $this->assertSame($expectedIds, $this->ids($result['items']));
        $this->assertSame(count($expectedIds), $result['totalItems']);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideSearches(): iterable
    {
        yield 'in English, published only' => ['summer', [self::FIRST_ID]];
        yield 'in French, without the accents' => ['ETE', [self::FIRST_ID]];
        yield 'with an accent the title lacks' => ['CAFÉ', [self::SECOND_ID]];
        yield 'a percent sign is a character' => ['0% s', [self::FIRST_ID]];
        yield 'in the English content' => ['open LATE', [self::SECOND_ID]];
        yield 'in the French content, without the accents' => ['ferme a la noel', [self::SECOND_ID]];
        yield 'the author, without the accents, published only' => ['zoe', [self::FIRST_ID]];
        yield 'not a deleted author' => ['gaston', []];
        yield 'not the name of the language' => ['"en"', []];
    }

    public function testListPaginatesWithATotalOrder(): void
    {
        foreach ([self::THIRD_ID, self::FIRST_ID, self::SECOND_ID] as $id) {
            $this->repository->add($this->article($id));
        }

        $firstPage = $this->repository->list(null, false, null, null, ['createdAt' => 'DESC'], 1, 2);
        $secondPage = $this->repository->list(null, false, null, null, ['createdAt' => 'DESC'], 2, 2);

        $this->assertSame(3, $firstPage['totalItems']);
        $this->assertSame(2, $firstPage['totalPages']);
        $this->assertSame([self::FIRST_ID, self::SECOND_ID], $this->ids($firstPage['items']));
        $this->assertSame([self::THIRD_ID], $this->ids($secondPage['items']));
    }

    public function testListOrdersByCommentCount(): void
    {
        $this->repository->add($this->article(self::FIRST_ID));
        $this->repository->add($this->article(self::SECOND_ID));
        $this->em->getConnection()->executeStatement('UPDATE news_article SET comment_count = 9 WHERE id = :id', ['id' => self::SECOND_ID]);

        $this->assertSame([self::SECOND_ID, self::FIRST_ID], $this->ids($this->repository->list(null, false, null, null, ['nbComment' => 'DESC'], 1, 10)['items']));
    }

    /**
     * Un aller-retour de mapping sans changement métier ne doit rien rendre sale : ni l'auteur
     * (objet recréé), ni les traductions JSON (`src/Infrastructure/AGENTS.md`, « Champs immuables »).
     */
    public function testMappingRoundTripLeavesAnEmptyChangeset(): void
    {
        $this->repository->add($this->article(self::FIRST_ID, author: self::ALICE));
        $this->em->clear();
        $entity = $this->em->find(ArticleEntity::class, self::FIRST_ID);
        $this->assertInstanceOf(ArticleEntity::class, $entity);

        $mapper = new ArticleMapper();
        $mapper->toDoctrine($mapper->toDomain($entity), $entity);

        $unitOfWork = $this->em->getUnitOfWork();
        $unitOfWork->computeChangeSets();

        $this->assertSame([], $unitOfWork->getEntityChangeSet($entity));
    }

    private function insertMember(string $id, string $username, string $status = 'active'): void
    {
        $this->em->getConnection()->insert('member', [
            'user_account_id' => $id,
            'username' => $username,
            'status' => $status,
            'profile' => '{}',
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ]);
    }

    /**
     * @param list<Article> $articles
     *
     * @return list<string>
     */
    private function ids(array $articles): array
    {
        return array_map(static fn (Article $article): string => $article->getId()->toString(), $articles);
    }

    /**
     * @param array<string, string> $content
     */
    private function article(
        string $id,
        ?string $author = null,
        bool $published = true,
        ?string $title = null,
        ?string $imageName = null,
        ?string $french = null,
        array $content = ['en' => 'The site is online.', 'fr' => 'Le site est en ligne.'],
    ): Article {
        $title ??= 'Article ' . substr($id, 0, 8);
        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');

        return Article::reconstitute(
            id: ArticleId::fromString($id),
            authorId: null !== $author ? AuthorId::fromString($author) : null,
            title: ArticleTitle::fromTranslations(['en' => $title, 'fr' => $french ?? $title . ' en français']),
            slug: Slug::fromString(strtolower(str_replace(' ', '-', $title))),
            content: ArticleContent::fromTranslations($content),
            published: $published,
            commentCount: 3,
            imageName: $imageName,
            createdAt: $createdAt,
            updatedAt: $createdAt,
        );
    }
}
