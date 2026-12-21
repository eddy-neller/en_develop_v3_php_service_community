<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\State\SentMessage;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Mailbox\UseCase\Command\SendMessage\SendMessageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Mailbox\ApiResource\MailboxSentMessageResource;
use App\Presentation\Mailbox\Dto\SentMessage\SentMessagePostInput;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\Security\CurrentMember;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

/**
 * L'auteur est celui qui envoie, quel que soit le corps envoyé.
 */
final readonly class SentMessagePostProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private MailboxResourcePresenter $presenter,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): MailboxSentMessageResource
    {
        if (!$data instanceof SentMessagePostInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toSentResource($this->commandBus->dispatch(new SendMessageCommand(
            senderId: $this->currentMember->userAccountId(),
            recipientIds: $data->recipientIds,
            subject: $data->subject,
            body: $data->body,
        )));
    }
}
