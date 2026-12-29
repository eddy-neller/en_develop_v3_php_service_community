<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\CreateArticle;

use App\Application\News\Port\ArticleRepositoryInterface;
use App\Application\News\Port\NewsAuthorDirectoryInterface;
use App\Application\News\ReadModel\ArticleItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\News\Exception\ArticleTitleAlreadyUsedException;
use App\Domain\News\Exception\DeletedAuthorException;
use App\Domain\News\Model\Article;
use App\Domain\News\ValueObject\ArticleContent;
use App\Domain\News\ValueObject\ArticleTitle;
use App\Domain\News\ValueObject\AuthorId;

/**
 * Un article naît toujours en attente, même écrit par l'administrateur : publier est une décision
 * à part (`UpdateArticleCommandHandler`).
 *
 * Un auteur supprimé est refusé : son jeton survit quelques minutes à son compte.
 */
final readonly class CreateArticleCommandHandler implements CommandHandlerInterface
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

    public function handle(CreateArticleCommand $command): ArticleItem
    {
        // Toutes les entrées sont validées avant qu'un identifiant soit tiré.
        $authorId = AuthorId::fromString($command->authorId);
        $title = ArticleTitle::fromTranslations($command->title);
        $content = ArticleContent::fromTranslations($command->content);
        $slug = $this->slugGenerator->generate($title->toString());

        $article = Article::create(
            id: $this->repository->nextIdentity(),
            authorId: $authorId,
            title: $title,
            slug: $slug,
            content: $content,
            now: $this->clock->now(),
        );

        $this->transactional->transactional(function () use ($article, $authorId): void {
            if ($this->authors->isDeleted($authorId)) {
                throw DeletedAuthorException::create();
            }

            if ($this->repository->isTitleOrSlugTaken($article->getTitle(), $article->getSlug())) {
                throw new ArticleTitleAlreadyUsedException();
            }

            $this->repository->add($article);
            $this->eventBus->publishAll($article->releaseEvents());
        });

        // Un article neuf n'a pas encore d'image : elle se dépose ensuite, par sa propre route.
        return ArticleItem::fromArticle($article, $this->authors->findByIds([$authorId]));
    }
}
