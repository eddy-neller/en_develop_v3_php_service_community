<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Post;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Forum\UseCase\Query\DisplayPost\DisplayPostQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Forum\ApiResource\ForumPostResource;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class PostGetProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private ForumResourcePresenter $presenter,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ForumPostResource
    {
        $postId = $uriVariables['id'] ?? null;

        if (!is_string($postId) || '' === $postId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toPostResource($this->queryBus->dispatch(new DisplayPostQuery($postId)));
    }
}
