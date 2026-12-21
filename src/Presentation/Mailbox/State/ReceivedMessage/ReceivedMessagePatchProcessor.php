<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\State\ReceivedMessage;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Mailbox\UseCase\Command\ChangeReceivedMessageState\ChangeReceivedMessageStateCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Mailbox\ApiResource\MailboxReceivedMessageResource;
use App\Presentation\Mailbox\Dto\ReceivedMessage\ReceivedMessagePatchInput;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\Security\CurrentMember;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class ReceivedMessagePatchProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private MailboxResourcePresenter $presenter,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): MailboxReceivedMessageResource
    {
        if (!$data instanceof ReceivedMessagePatchInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $id = $uriVariables['id'] ?? null;

        if (!is_string($id) || '' === $id) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toReceivedResource($this->commandBus->dispatch(new ChangeReceivedMessageStateCommand(
            receivedMessageId: $id,
            memberId: $this->currentMember->userAccountId(),
            state: $data->state,
        )));
    }
}
