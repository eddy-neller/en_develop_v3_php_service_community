<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\State\ReceivedMessage;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Mailbox\UseCase\Query\DisplayReceivedMessage\DisplayReceivedMessageQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Mailbox\ApiResource\MailboxReceivedMessageResource;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\Security\CurrentMember;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

/**
 * Une copie, pour son seul destinataire ; un autre reçoit 404 (`ReceivedMessage::assertReceivedBy()`).
 */
final readonly class ReceivedMessageGetProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private MailboxResourcePresenter $presenter,
        private CurrentMember $currentMember,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): MailboxReceivedMessageResource
    {
        $id = $uriVariables['id'] ?? null;

        if (!is_string($id) || '' === $id) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toReceivedResource($this->queryBus->dispatch(new DisplayReceivedMessageQuery(
            receivedMessageId: $id,
            viewerId: $this->currentMember->userAccountId(),
        )));
    }
}
