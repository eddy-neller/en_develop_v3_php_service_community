<?php

declare(strict_types=1);

namespace App\Presentation\Contact\State\Contact;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Contact\UseCase\Command\DeleteContact\DeleteContactCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Contact\Security\CurrentMember;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

/**
 * Retire une demande ou rompt un contact, selon `Contact::assertRemovableBy()`.
 */
final readonly class ContactDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $contactId = $uriVariables['id'] ?? null;

        if (!is_string($contactId) || '' === $contactId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $this->commandBus->dispatch(new DeleteContactCommand(
            contactId: $contactId,
            memberId: $this->currentMember->userAccountId(),
        ));
    }
}
