<?php

declare(strict_types=1);

namespace App\Presentation\Contact\State\Contact;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Contact\UseCase\Query\DisplayListContact\DisplayListContactQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Contact\ApiResource\ContactResource;
use App\Presentation\Contact\Presenter\ContactResourcePresenter;
use App\Presentation\Contact\Security\CurrentMember;

/**
 * Les contacts acceptés du membre, des deux côtés.
 */
final readonly class ContactCollectionProvider implements ProviderInterface
{
    use ContactListTrait;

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
        return $this->listBox(DisplayListContactQuery::BOX_CONTACTS, $context);
    }
}
