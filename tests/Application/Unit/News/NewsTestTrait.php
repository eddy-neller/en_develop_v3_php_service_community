<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News;

use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\News\Model\Article;
use App\Domain\News\Model\Comment;
use App\Domain\News\ValueObject\ArticleContent;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\ArticleTitle;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\News\ValueObject\CommentContent;
use App\Domain\News\ValueObject\CommentId;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Tests\Application\Unit\News\Double\InMemoryArticleRepository;
use App\Tests\Application\Unit\News\Double\InMemoryCommentRepository;
use App\Tests\Application\Unit\News\Double\InMemoryNewsAuthorDirectory;
use App\Tests\Application\Unit\News\Double\RecordingEventBus;
use DateTimeImmutable;

/**
 * Les doubles des actualités, et de quoi y poser un article et un commentaire. Le modérateur
 * `MODERATOR` est connu de l'annuaire sous le pseudo « mod », le membre `MEMBER` sous « member ».
 */
trait NewsTestTrait
{
    private InMemoryArticleRepository $articles;

    private InMemoryCommentRepository $comments;

    private InMemoryNewsAuthorDirectory $authors;

    private RecordingEventBus $eventBus;

    private function setUpNews(): void
    {
        $this->articles = new InMemoryArticleRepository();
        $this->comments = new InMemoryCommentRepository();
        $this->authors = new InMemoryNewsAuthorDirectory();
        $this->eventBus = new RecordingEventBus();

        $this->authors->know(NewsIds::MODERATOR, 'mod');
        $this->authors->know(NewsIds::MEMBER, 'member');
    }

    private function storeArticle(
        ?string $authorId = NewsIds::MODERATOR,
        bool $published = true,
        ?string $imageName = null,
        string $id = NewsIds::ARTICLE,
        string $title = 'Site launch',
    ): Article {
        $article = Article::reconstitute(
            id: ArticleId::fromString($id),
            authorId: null === $authorId ? null : AuthorId::fromString($authorId),
            title: ArticleTitle::fromTranslations(['en' => $title, 'fr' => 'Lancement du site']),
            slug: Slug::fromString(strtolower(str_replace(' ', '-', $title))),
            content: ArticleContent::fromTranslations(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.']),
            published: $published,
            commentCount: 2,
            imageName: $imageName,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
        $this->articles->add($article);

        return $article;
    }

    private function storeComment(?string $authorId = NewsIds::MEMBER, string $id = NewsIds::COMMENT, string $articleId = NewsIds::ARTICLE): Comment
    {
        $comment = Comment::reconstitute(
            id: CommentId::fromString($id),
            articleId: ArticleId::fromString($articleId),
            authorId: null === $authorId ? null : AuthorId::fromString($authorId),
            content: CommentContent::fromString('Great article!'),
            createdAt: new DateTimeImmutable('2026-01-02 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-02 10:00:00'),
        );
        $this->comments->add($comment);

        return $comment;
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-02-01 10:00:00');
    }

    private function clock(): ClockInterface
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($this->now());

        return $clock;
    }

    private function transactional(): TransactionalInterface
    {
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        return $transactional;
    }

    private function slugGenerator(): SlugGeneratorInterface
    {
        $slugGenerator = $this->createStub(SlugGeneratorInterface::class);
        $slugGenerator->method('generate')->willReturnCallback(
            static fn (string $value): Slug => Slug::fromString(trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-')),
        );

        return $slugGenerator;
    }
}
