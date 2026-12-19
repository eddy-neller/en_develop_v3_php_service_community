<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\UpdateArticle;

use App\Application\News\Port\ArticleRepositoryInterface;
use App\Application\News\Port\NewsAuthorDirectoryInterface;
use App\Application\News\ReadModel\ArticleItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Exception\ArticleTitleAlreadyUsedException;
use App\Domain\News\Model\Article;
use App\Domain\News\ValueObject\ArticleContent;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\ArticleTitle;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\SharedKernel\ValueObject\Slug;

/**
 * Correction, publication, ou les deux. L'article décide qui peut le retoucher
 * (`Article::assertEditableBy()`) et qui peut le publier (`Article::assertPublishableBy()`) : un
 * modérateur corrige son article, mais un `published` de sa part est refusé (403), même inchangé.
 */
final readonly class UpdateArticleCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ArticleRepositoryInterface $repository,
        private NewsAuthorDirectoryInterface $authors,
        private SlugGeneratorInterface $slugGenerator,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(UpdateArticleCommand $command): ArticleItem
    {
        $articleId = ArticleId::fromString($command->articleId);
        $editorId = null !== $command->editorId ? AuthorId::fromString($command->editorId) : null;
        $title = null !== $command->title ? ArticleTitle::fromTranslations($command->title) : null;
        $slug = $title instanceof ArticleTitle ? $this->slugGenerator->generate($title->toString()) : null;
        $content = null !== $command->content ? ArticleContent::fromTranslations($command->content) : null;

        $article = $this->transactional->transactional(
            function () use ($articleId, $editorId, $title, $slug, $content, $command): Article {
                $article = $this->repository->findById($articleId);

                if (!$article instanceof Article) {
                    throw new ArticleNotFoundException();
                }

                $article->assertEditableBy($editorId, $command->isAdministrator);

                if (null !== $command->published) {
                    $article->assertPublishableBy($command->isAdministrator);
                }

                if ($title instanceof ArticleTitle && $slug instanceof Slug && $this->repository->isTitleOrSlugTaken($title, $slug, $articleId)) {
                    throw new ArticleTitleAlreadyUsedException();
                }

                $now = $this->clock->now();

                $article->revise($title, $slug, $content, $now);

                if (true === $command->published) {
                    $article->publish($now);
                } elseif (false === $command->published) {
                    $article->unpublish($now);
                }

                $this->repository->save($article);
                $this->eventBus->publishAll($article->releaseEvents());

                return $article;
            },
        );

        $authorId = $article->getAuthorId();

        return ArticleItem::fromArticle($article, $authorId instanceof AuthorId ? $this->authors->findByIds([$authorId]) : []);
    }
}
