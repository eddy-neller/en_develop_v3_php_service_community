<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\State\ReceivedMessage;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Mailbox\UseCase\Query\DisplayReceivedMessageCount\DisplayReceivedMessageCountQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Mailbox\ApiResource\MailboxCountResource;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\Security\CurrentMember;

final readonly class ReceivedMessageCountProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private MailboxResourcePresenter $presenter,
        private CurrentMember $currentMember,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): MailboxCountResource
    {
        $filters = $context['filters'] ?? [];
        $state = is_array($filters) ? ($filters['state'] ?? null) : null;

        return $this->presenter->toCountResource($this->queryBus->dispatch(new DisplayReceivedMessageCountQuery(
            memberId: $this->currentMember->userAccountId(),
            state: is_string($state) ? $state : null,
        )));
    }
}
