<?php

declare(strict_types=1);

namespace App\Presentation\Partner\State\Partner;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Partner\UseCase\Query\DisplayPartner\DisplayPartnerQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Partner\ApiResource\PartnerResource;
use App\Presentation\Partner\Presenter\PartnerResourcePresenter;
use App\Presentation\Partner\Security\PartnerReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Shared\State\RequestLocaleTrait;
use LogicException;

final readonly class PartnerGetProvider implements ProviderInterface
{
    use RequestLocaleTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private PartnerResourcePresenter $presenter,
        private PartnerReader $reader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PartnerResource
    {
        $partnerId = $uriVariables['id'] ?? null;

        if (!is_string($partnerId) || '' === $partnerId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $partner = $this->queryBus->dispatch(new DisplayPartnerQuery(
            partnerId: $partnerId,
            viewerId: $this->reader->userAccountId(),
            includeUnpublished: $this->reader->isAdministrator(),
        ));

        return $this->presenter->toResource($partner, $this->requestLocale($context));
    }
}
