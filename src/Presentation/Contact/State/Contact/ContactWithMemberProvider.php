<?php

declare(strict_types=1);

namespace App\Presentation\Contact\State\Contact;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Contact\ReadModel\ContactItem;
use App\Application\Contact\UseCase\Query\DisplayContactWithMember\DisplayContactWithMemberQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Contact\ApiResource\ContactResource;
use App\Presentation\Contact\Presenter\ContactResourcePresenter;
use App\Presentation\Contact\Security\CurrentMember;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

/**
 * La demande entre le membre connecté et un autre : une liste d'un élément, vide si rien ne les lie.
 * Ne pas se connaître est le cas ordinaire, pas une erreur : pas de 404.
 */
final readonly class ContactWithMemberProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private ContactResourcePresenter $presenter,
        private CurrentMember $currentMember,
    ) {
    }

    /**
     * @return list<ContactResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $memberId = $uriVariables['userAccountId'] ?? null;

        if (!is_string($memberId) || '' === $memberId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $contact = $this->queryBus->dispatch(new DisplayContactWithMemberQuery(
            viewerId: $this->currentMember->userAccountId(),
            memberId: $memberId,
        ));

        return $contact instanceof ContactItem ? [$this->presenter->toResource($contact)] : [];
    }
}
