<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\State\Image;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Gallery\UseCase\Query\DisplayImage\DisplayImageQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Gallery\ApiResource\GalleryImageResource;
use App\Presentation\Gallery\Presenter\GalleryResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class ImageGetProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private GalleryResourcePresenter $presenter,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): GalleryImageResource
    {
        $imageId = $uriVariables['id'] ?? null;

        if (!is_string($imageId) || '' === $imageId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toImageResource($this->queryBus->dispatch(new DisplayImageQuery($imageId)));
    }
}
