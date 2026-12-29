<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\ReplaceArticleImage;

use App\Application\News\Port\ArticleImageStorageInterface;
use App\Application\News\Port\ArticleImageValidatorInterface;
use App\Application\News\Port\ArticleRepositoryInterface;
use App\Application\News\Port\NewsAuthorDirectoryInterface;
use App\Application\News\ReadModel\ArticleItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Model\Article;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\AuthorId;
use Exception;

/**
 * Le dépôt dans le bucket se fait **hors** transaction : c'est un appel réseau, borné à 30 s, qu'on
 * ne tient pas sous verrou. Il précède le commit, si bien qu'un échec de la transaction — droit
 * refusé compris — laisse un objet que rien ne référence : il est retiré aussitôt. L'ancienne image
 * n'est supprimée qu'une fois le changement validé.
 */
final readonly class ReplaceArticleImageCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ArticleRepositoryInterface $repository,
        private NewsAuthorDirectoryInterface $authors,
        private ArticleImageValidatorInterface $imageValidator,
        private ArticleImageStorageInterface $imageStorage,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ReplaceArticleImageCommand $command): ArticleItem
    {
        $articleId = ArticleId::fromString($command->articleId);
        $editorId = null !== $command->editorId ? AuthorId::fromString($command->editorId) : null;
        $this->imageValidator->validate($command->imageFile);

        $imageName = $this->imageStorage->store($command->imageFile);

        try {
            $replacement = $this->transactional->transactional(function () use ($articleId, $editorId, $command, $imageName): array {
                $article = $this->repository->findByIdForUpdate($articleId);

                if (!$article instanceof Article) {
                    throw new ArticleNotFoundException();
                }

                $article->assertEditableBy($editorId, $command->isAdministrator);

                $previousImageName = $article->getImageName();
                $article->replaceImage($imageName, $this->clock->now());

                $this->repository->save($article);
                $this->eventBus->publishAll($article->releaseEvents());

                return ['previousImageName' => $previousImageName, 'article' => $article];
            });
        } catch (Exception $exception) {
            $this->imageStorage->remove($imageName);

            throw $exception;
        }

        if (null !== $replacement['previousImageName']) {
            $this->imageStorage->remove($replacement['previousImageName']);
        }

        $article = $replacement['article'];
        $authorId = $article->getAuthorId();

        return ArticleItem::fromArticle($article, $authorId instanceof AuthorId ? $this->authors->findByIds([$authorId]) : []);
    }
}
