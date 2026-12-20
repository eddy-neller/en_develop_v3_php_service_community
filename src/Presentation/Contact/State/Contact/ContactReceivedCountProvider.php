<?php

declare(strict_types=1);

namespace App\Presentation\Contact\State\Contact;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Contact\UseCase\Query\DisplayReceivedContactCount\DisplayReceivedContactCountQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Contact\ApiResource\ContactCountResource;
use App\Presentation\Contact\Presenter\ContactResourcePresenter;
use App\Presentation\Contact\Security\CurrentMember;

final readonly class ContactReceivedCountProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private ContactResourcePresenter $presenter,
        private CurrentMember $currentMember,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ContactCountResource
    {
        $count = $this->queryBus->dispatch(new DisplayReceivedContactCountQuery($this->currentMember->userAccountId()));

        return $this->presenter->toCountResource($count);
    }
}
