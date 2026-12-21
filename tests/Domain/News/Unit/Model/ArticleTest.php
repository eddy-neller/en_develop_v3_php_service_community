<?php

declare(strict_types=1);

namespace App\Tests\Domain\News\Unit\Model;

use App\Domain\News\Event\ArticleAuthorForgottenEvent;
use App\Domain\News\Event\ArticleCreatedEvent;
use App\Domain\News\Event\ArticleDeletedEvent;
use App\Domain\News\Event\ArticleImageReplacedEvent;
use App\Domain\News\Event\ArticlePublishedEvent;
use App\Domain\News\Event\ArticleRevisedEvent;
use App\Domain\News\Event\ArticleUnpublishedEvent;
use App\Domain\News\Exception\ArticleEditDeniedException;
use App\Domain\News\Exception\ArticleImageRequiredException;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Exception\ArticlePublicationDeniedException;
use App\Domain\News\Model\Article;
use App\Domain\News\ValueObject\ArticleContent;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\ArticleTitle;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArticleTest extends TestCase
{
    private const string ARTICLE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string AUTHOR_ID = '550e8400-e29b-41d4-a716-446655440011';

    private const string OTHER_ID = '550e8400-e29b-41d4-a716-446655440022';

    public function testCreateBuildsAnUnpublishedArticleWrittenByItsAuthor(): void
    {
        $now = new DateTimeImmutable('2026-01-01 10:00:00');

        $article = $this->createArticle($now);

        $this->assertTrue($article->getId()->equals(ArticleId::fromString(self::ARTICLE_ID)));
        $this->assertSame(self::AUTHOR_ID, $article->getAuthorId()?->toString());
        $this->assertSame(['en' => 'Site launch', 'fr' => 'Lancement du site'], $article->getTitle()->toArray());
        $this->assertSame('site-launch', $article->getSlug()->toString());
        $this->assertSame(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.'], $article->getContent()->toArray());
        $this->assertFalse($article->isPublished());
        $this->assertSame(0, $article->getCommentCount());
        $this->assertNull($article->getImageName());
        $this->assertSame($now, $article->getCreatedAt());
        $this->assertSame($now, $article->getUpdatedAt());

        $events = $article->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(ArticleCreatedEvent::class, $events[0]);
        $this->assertSame(self::ARTICLE_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
    }

    public function testReconstituteRestoresTheStateWithoutEvents(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2025-06-01 10:00:00');

        $article = $this->reconstituteArticle(authorId: null, published: true, createdAt: $createdAt, updatedAt: $updatedAt);

        $this->assertNull($article->getAuthorId());
        $this->assertTrue($article->isPublished());
        $this->assertSame(12, $article->getCommentCount());
        $this->assertSame('0123456789abcdef0123456789abcdef.png', $article->getImageName());
        $this->assertSame($createdAt, $article->getCreatedAt());
        $this->assertSame($updatedAt, $article->getUpdatedAt());
        $this->assertSame([], $article->getDomainEvents());
    }

    public function testReconstituteRefusesANegativeCommentCount(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('An article cannot have -1 comments.');

        $this->reconstituteArticle(commentCount: -1);
    }

    public function testReviseChangesTheGivenFieldsOnly(): void
    {
        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $article = $this->createArticle($createdAt);
        $article->clearDomainEvents();

        $article->revise(ArticleTitle::fromTranslations(['en' => 'New site']), Slug::fromString('new-site'), null, $now);

        $this->assertSame(['en' => 'New site'], $article->getTitle()->toArray());
        $this->assertSame('new-site', $article->getSlug()->toString());
        $this->assertSame(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.'], $article->getContent()->toArray());
        $this->assertSame($createdAt, $article->getCreatedAt());
        $this->assertSame($now, $article->getUpdatedAt());

        $events = $article->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(ArticleRevisedEvent::class, $events[0]);
        $this->assertSame($now, $events[0]->occurredOn());
    }

    public function testReviseChangesTheContent(): void
    {
        $article = $this->createArticle(new DateTimeImmutable('2026-01-01 10:00:00'));
        $article->clearDomainEvents();

        $article->revise(null, null, ArticleContent::fromTranslations(['en' => 'Closed for maintenance.']), new DateTimeImmutable('2026-02-01'));

        $this->assertSame(['en' => 'Closed for maintenance.'], $article->getContent()->toArray());
        $this->assertSame('site-launch', $article->getSlug()->toString());
        $this->assertCount(1, $article->getDomainEvents());
    }

    public function testReviseWithoutChangeRecordsNothing(): void
    {
        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $article = $this->createArticle($createdAt);
        $article->clearDomainEvents();

        $article->revise(
            ArticleTitle::fromTranslations(['fr' => 'Lancement du site', 'en' => 'Site launch']),
            Slug::fromString('site-launch'),
            ArticleContent::fromTranslations(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.']),
            new DateTimeImmutable('2026-02-01'),
        );

        $this->assertSame([], $article->getDomainEvents());
        $this->assertSame($createdAt, $article->getUpdatedAt());
    }

    public function testReviseRefusesATitleWithoutItsSlug(): void
    {
        $article = $this->createArticle(new DateTimeImmutable('2026-01-01 10:00:00'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('An article title and its slug are revised together.');

        $article->revise(ArticleTitle::fromTranslations(['en' => 'New site']), null, null, new DateTimeImmutable('2026-02-01'));
    }

    public function testPublishThenUnpublishRecordEachChangeOnce(): void
    {
        $publishedAt = new DateTimeImmutable('2026-02-01 10:00:00');
        $unpublishedAt = new DateTimeImmutable('2026-03-01 10:00:00');
        $article = $this->createArticle(new DateTimeImmutable('2026-01-01 10:00:00'));
        $article->replaceImage('0123456789abcdef0123456789abcdef.png', new DateTimeImmutable('2026-01-15 10:00:00'));
        $article->clearDomainEvents();

        $article->unpublish($publishedAt);
        $this->assertSame([], $article->getDomainEvents(), 'Retirer un article en attente ne change rien.');

        $article->publish($publishedAt);
        $article->publish($unpublishedAt);
        $this->assertTrue($article->isPublished());
        $this->assertSame($publishedAt, $article->getUpdatedAt());

        $article->unpublish($unpublishedAt);
        $this->assertFalse($article->isPublished());
        $this->assertSame($unpublishedAt, $article->getUpdatedAt());

        $events = $article->getDomainEvents();
        $this->assertCount(2, $events);
        $this->assertInstanceOf(ArticlePublishedEvent::class, $events[0]);
        $this->assertInstanceOf(ArticleUnpublishedEvent::class, $events[1]);
    }

    public function testPublishRefusesAArticleWithoutImage(): void
    {
        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $article = $this->createArticle($createdAt);
        $article->clearDomainEvents();

        try {
            $article->publish(new DateTimeImmutable('2026-02-01 10:00:00'));
            $this->fail('Un article sans image ne se publie pas.');
        } catch (ArticleImageRequiredException $exception) {
            $this->assertSame('An article cannot be published without an image.', $exception->getMessage());
        }

        $this->assertFalse($article->isPublished());
        $this->assertSame($createdAt, $article->getUpdatedAt());
        $this->assertSame([], $article->getDomainEvents());
    }

    public function testReplaceImageStoresTheNameAndRecordsAnEvent(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $article = $this->createArticle(new DateTimeImmutable('2026-01-01 10:00:00'));
        $article->clearDomainEvents();

        $article->replaceImage('0123456789abcdef0123456789abcdef.png', $now);

        $this->assertSame('0123456789abcdef0123456789abcdef.png', $article->getImageName());
        $this->assertSame($now, $article->getUpdatedAt());
        $this->assertCount(1, $article->getDomainEvents());
        $this->assertInstanceOf(ArticleImageReplacedEvent::class, $article->getDomainEvents()[0]);
    }

    public function testForgetAuthorKeepsTheArticleAsItIs(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $article = $this->reconstituteArticle(published: true);

        $article->forgetAuthor($now);

        $this->assertNull($article->getAuthorId());
        $this->assertTrue($article->isPublished());
        $this->assertSame($now, $article->getUpdatedAt());
        $this->assertCount(1, $article->getDomainEvents());
        $this->assertInstanceOf(ArticleAuthorForgottenEvent::class, $article->getDomainEvents()[0]);
    }

    public function testForgetAuthorTwiceRecordsNothingMore(): void
    {
        $first = new DateTimeImmutable('2026-02-01 10:00:00');
        $article = $this->reconstituteArticle();
        $article->forgetAuthor($first);

        $article->forgetAuthor(new DateTimeImmutable('2026-03-01 10:00:00'));

        $this->assertCount(1, $article->getDomainEvents());
        $this->assertSame($first, $article->getUpdatedAt());
    }

    public function testDeleteRecordsArticleDeletedEvent(): void
    {
        $article = $this->createArticle(new DateTimeImmutable('2026-01-01 10:00:00'));
        $article->clearDomainEvents();

        $article->delete(new DateTimeImmutable('2026-02-01 10:00:00'));

        $this->assertCount(1, $article->getDomainEvents());
        $this->assertInstanceOf(ArticleDeletedEvent::class, $article->getDomainEvents()[0]);
    }

    public function testAssertEditableByAcceptsTheAdministratorAndTheAuthor(): void
    {
        $article = $this->reconstituteArticle();

        $article->assertEditableBy(AuthorId::fromString(self::OTHER_ID), true);
        $article->assertEditableBy(AuthorId::fromString(self::AUTHOR_ID), false);

        $this->addToAssertionCount(2);
    }

    public function testAssertEditableByRefusesAnotherModerator(): void
    {
        $article = $this->reconstituteArticle();

        $this->expectException(ArticleEditDeniedException::class);
        $this->expectExceptionMessage('Only the administrator or the moderator who wrote this article can change it.');

        $article->assertEditableBy(AuthorId::fromString(self::OTHER_ID), false);
    }

    public function testAssertEditableByRefusesTheFormerAuthorOnceForgotten(): void
    {
        $article = $this->reconstituteArticle(authorId: null);

        $this->expectException(ArticleEditDeniedException::class);

        $article->assertEditableBy(AuthorId::fromString(self::AUTHOR_ID), false);
    }

    public function testAssertPublishableByAcceptsTheAdministrator(): void
    {
        $this->reconstituteArticle()->assertPublishableBy(true);

        $this->addToAssertionCount(1);
    }

    public function testAssertPublishableByRefusesEvenTheAuthor(): void
    {
        $this->expectException(ArticlePublicationDeniedException::class);
        $this->expectExceptionMessage('Only the administrator can publish or unpublish an article.');

        $this->reconstituteArticle()->assertPublishableBy(false);
    }

    public function testAssertOpenForCommentsAcceptsAPublishedArticle(): void
    {
        $this->reconstituteArticle(published: true)->assertOpenForComments();

        $this->addToAssertionCount(1);
    }

    public function testAssertOpenForCommentsRefusesAPendingArticle(): void
    {
        $this->expectException(ArticleNotFoundException::class);

        $this->reconstituteArticle(published: false)->assertOpenForComments();
    }

    /**
     * @return iterable<string, array{bool, string|null, string|null, bool, bool}>
     */
    public static function provideVisibility(): iterable
    {
        yield 'published, anonymous' => [true, self::AUTHOR_ID, null, false, true];
        yield 'published, another member' => [true, self::AUTHOR_ID, self::OTHER_ID, false, true];
        yield 'pending, anonymous' => [false, self::AUTHOR_ID, null, false, false];
        yield 'pending, another member' => [false, self::AUTHOR_ID, self::OTHER_ID, false, false];
        yield 'pending, its author' => [false, self::AUTHOR_ID, self::AUTHOR_ID, false, true];
        yield 'pending, administrator' => [false, self::AUTHOR_ID, self::OTHER_ID, true, true];
        yield 'pending without author, anonymous' => [false, null, null, false, false];
        yield 'pending without author, former author' => [false, null, self::AUTHOR_ID, false, false];
        yield 'pending without author, administrator' => [false, null, self::OTHER_ID, true, true];
    }

    #[DataProvider('provideVisibility')]
    public function testAPendingArticleIsVisibleOnlyToItsAuthorAndAdministrators(
        bool $published,
        ?string $authorId,
        ?string $viewerId,
        bool $canSeeUnpublished,
        bool $expected,
    ): void {
        $article = $this->reconstituteArticle(authorId: $authorId, published: $published);
        $viewer = null !== $viewerId ? AuthorId::fromString($viewerId) : null;

        $this->assertSame($expected, $article->isVisibleTo($viewer, $canSeeUnpublished));
    }

    private function createArticle(DateTimeImmutable $now): Article
    {
        return Article::create(
            id: ArticleId::fromString(self::ARTICLE_ID),
            authorId: AuthorId::fromString(self::AUTHOR_ID),
            title: ArticleTitle::fromTranslations(['en' => 'Site launch', 'fr' => 'Lancement du site']),
            slug: Slug::fromString('site-launch'),
            content: ArticleContent::fromTranslations(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.']),
            now: $now,
        );
    }

    private function reconstituteArticle(
        ?string $authorId = self::AUTHOR_ID,
        bool $published = false,
        int $commentCount = 12,
        DateTimeImmutable $createdAt = new DateTimeImmutable('2026-01-01 10:00:00'),
        DateTimeImmutable $updatedAt = new DateTimeImmutable('2026-01-01 10:00:00'),
    ): Article {
        return Article::reconstitute(
            id: ArticleId::fromString(self::ARTICLE_ID),
            authorId: null !== $authorId ? AuthorId::fromString($authorId) : null,
            title: ArticleTitle::fromTranslations(['en' => 'Site launch']),
            slug: Slug::fromString('site-launch'),
            content: ArticleContent::fromTranslations(['en' => 'The site is online.']),
            published: $published,
            commentCount: $commentCount,
            imageName: '0123456789abcdef0123456789abcdef.png',
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }
}
