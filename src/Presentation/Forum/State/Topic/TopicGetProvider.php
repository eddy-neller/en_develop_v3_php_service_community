<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Topic;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Forum\UseCase\Query\DisplayTopic\DisplayTopicQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Forum\ApiResource\ForumTopicResource;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class TopicGetProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private ForumResourcePresenter $presenter,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ForumTopicResource
    {
        $topicId = $uriVariables['id'] ?? null;

        if (!is_string($topicId) || '' === $topicId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toTopicResource($this->queryBus->dispatch(new DisplayTopicQuery($topicId)));
    }
}
