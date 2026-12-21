<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\State\ReceivedMessage;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Mailbox\UseCase\Command\DeleteReceivedMessage\DeleteReceivedMessageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Mailbox\Security\CurrentMember;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class ReceivedMessageDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $id = $uriVariables['id'] ?? null;

        if (!is_string($id) || '' === $id) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $this->commandBus->dispatch(new DeleteReceivedMessageCommand(
            receivedMessageId: $id,
            memberId: $this->currentMember->userAccountId(),
        ));
    }
}
