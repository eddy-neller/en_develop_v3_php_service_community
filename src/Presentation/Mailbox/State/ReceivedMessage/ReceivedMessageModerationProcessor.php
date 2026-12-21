<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\State\ReceivedMessage;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Mailbox\UseCase\Command\ModerateReceivedMessages\ModerateReceivedMessagesCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Mailbox\ApiResource\MailboxModerationResource;
use App\Presentation\Mailbox\Dto\ReceivedMessage\ReceivedMessageModerationInput;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\Security\CurrentMember;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class ReceivedMessageModerationProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private MailboxResourcePresenter $presenter,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): MailboxModerationResource
    {
        if (!$data instanceof ReceivedMessageModerationInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toModerationResource($this->commandBus->dispatch(new ModerateReceivedMessagesCommand(
            memberId: $this->currentMember->userAccountId(),
            receivedMessageIds: $data->messages,
            state: $data->state,
        )));
    }
}
