<?php

declare(strict_types=1);

namespace App\Presentation\Contact\State\Contact;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Contact\UseCase\Command\AnswerContact\AnswerContactCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Contact\ApiResource\ContactResource;
use App\Presentation\Contact\Dto\Contact\ContactPatchInput;
use App\Presentation\Contact\Presenter\ContactResourcePresenter;
use App\Presentation\Contact\Security\CurrentMember;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

/**
 * Le destinataire répond (`Contact::answer()`) : son auteur reçoit 403, un autre 404.
 */
final readonly class ContactPatchProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ContactResourcePresenter $presenter,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ContactResource
    {
        if (!$data instanceof ContactPatchInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $contactId = $uriVariables['id'] ?? null;

        if (!is_string($contactId) || '' === $contactId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new AnswerContactCommand(
            contactId: $contactId,
            memberId: $this->currentMember->userAccountId(),
            answer: $data->state,
        ));

        return $this->presenter->toResource($output);
    }
}
