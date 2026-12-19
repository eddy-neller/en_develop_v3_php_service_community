<?php

declare(strict_types=1);

namespace App\Presentation\News\State\Comment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\News\UseCase\Query\DisplayComment\DisplayCommentQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\News\ApiResource\CommentResource;
use App\Presentation\News\Presenter\NewsResourcePresenter;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

/**
 * Le formulaire qui corrige un commentaire : son auteur et les modérateurs seulement
 * (`Comment::assertEditableBy()`).
 */
final readonly class CommentGetProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private NewsResourcePresenter $presenter,
        private NewsReader $reader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): CommentResource
    {
        $commentId = $uriVariables['id'] ?? null;

        if (!is_string($commentId) || '' === $commentId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $comment = $this->queryBus->dispatch(new DisplayCommentQuery(
            commentId: $commentId,
            viewerId: $this->reader->userAccountId(),
            isModerator: $this->reader->isModerator(),
        ));

        return $this->presenter->toCommentResource($comment);
    }
}
