<?php

declare(strict_types=1);

namespace App\Presentation\Contact\State\Contact;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Contact\UseCase\Query\DisplayContact\DisplayContactQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Contact\ApiResource\ContactResource;
use App\Presentation\Contact\Presenter\ContactResourcePresenter;
use App\Presentation\Contact\Security\CurrentMember;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

/**
 * Une demande, pour l'un de ses deux membres ; un autre reçoit 404 (`Contact::assertVisibleTo()`).
 */
final readonly class ContactGetProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private ContactResourcePresenter $presenter,
        private CurrentMember $currentMember,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ContactResource
    {
        $contactId = $uriVariables['id'] ?? null;

        if (!is_string($contactId) || '' === $contactId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $contact = $this->queryBus->dispatch(new DisplayContactQuery(
            contactId: $contactId,
            viewerId: $this->currentMember->userAccountId(),
        ));

        return $this->presenter->toResource($contact);
    }
}
