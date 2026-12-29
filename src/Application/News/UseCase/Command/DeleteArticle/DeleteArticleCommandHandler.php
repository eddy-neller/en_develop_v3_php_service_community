<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\DeleteArticle;

use App\Application\News\Port\ArticleImageStorageInterface;
use App\Application\News\Port\ArticleRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Model\Article;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\AuthorId;

/**
 * Ses commentaires partent avec lui, sans un événement chacun : `ArticleDeletedEvent` purge déjà
 * tout le cache des actualités.
 */
final readonly class DeleteArticleCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ArticleRepositoryInterface $repository,
        private ArticleImageStorageInterface $imageStorage,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeleteArticleCommand $command): void
    {
        $articleId = ArticleId::fromString($command->articleId);
        $editorId = null !== $command->editorId ? AuthorId::fromString($command->editorId) : null;

        $imageName = $this->transactional->transactional(function () use ($articleId, $editorId, $command): ?string {
            $article = $this->repository->findByIdForUpdate($articleId);

            if (!$article instanceof Article) {
                throw new ArticleNotFoundException();
            }

            $article->assertEditableBy($editorId, $command->isAdministrator);
            $article->delete($this->clock->now());

            $this->repository->delete($article);
            $this->eventBus->publishAll($article->releaseEvents());

            return $article->getImageName();
        });

        // Après le commit seulement : une suppression annulée ne doit pas avoir perdu son image.
        if (null !== $imageName) {
            $this->imageStorage->remove($imageName);
        }
    }
}
