<?php

declare(strict_types=1);

namespace App\Presentation\Portfolio\State\Site;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Portfolio\UseCase\Query\DisplaySite\DisplaySiteQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Portfolio\ApiResource\SiteResource;
use App\Presentation\Portfolio\Presenter\SiteResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Shared\State\RequestLocaleTrait;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class SiteGetProvider implements ProviderInterface
{
    use RequestLocaleTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private SiteResourcePresenter $presenter,
        private Security $security,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): SiteResource
    {
        $siteId = $uriVariables['id'] ?? null;

        if (!is_string($siteId) || '' === $siteId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $site = $this->queryBus->dispatch(new DisplaySiteQuery(
            siteId: $siteId,
            includeUnpublished: $this->security->isGranted('ROLE_ADMIN'),
        ));

        return $this->presenter->toResource($site, $this->requestLocale($context));
    }
}
