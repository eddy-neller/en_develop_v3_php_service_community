<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\State\SentMessage;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Mailbox\UseCase\Query\DisplaySentMessage\DisplaySentMessageQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Mailbox\ApiResource\MailboxSentMessageResource;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\Security\CurrentMember;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

/**
 * Un message envoyé, pour son seul auteur ; un autre reçoit 404 (`Message::assertSentBy()`).
 */
final readonly class SentMessageGetProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private MailboxResourcePresenter $presenter,
        private CurrentMember $currentMember,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): MailboxSentMessageResource
    {
        $id = $uriVariables['id'] ?? null;

        if (!is_string($id) || '' === $id) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toSentResource($this->queryBus->dispatch(new DisplaySentMessageQuery(
            messageId: $id,
            viewerId: $this->currentMember->userAccountId(),
        )));
    }
}
