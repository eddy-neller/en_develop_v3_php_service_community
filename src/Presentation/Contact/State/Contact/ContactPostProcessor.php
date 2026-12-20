<?php

declare(strict_types=1);

namespace App\Presentation\Contact\State\Contact;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Contact\UseCase\Command\RequestContact\RequestContactCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Contact\ApiResource\ContactResource;
use App\Presentation\Contact\Dto\Contact\ContactPostInput;
use App\Presentation\Contact\Presenter\ContactResourcePresenter;
use App\Presentation\Contact\Security\CurrentMember;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

/**
 * L'auteur de la demande est celui qui l'envoie, quel que soit le corps envoyé.
 */
final readonly class ContactPostProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ContactResourcePresenter $presenter,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ContactResource
    {
        if (!$data instanceof ContactPostInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new RequestContactCommand(
            requesterId: $this->currentMember->userAccountId(),
            recipientId: $data->recipientId,
        ));

        return $this->presenter->toResource($output);
    }
}
