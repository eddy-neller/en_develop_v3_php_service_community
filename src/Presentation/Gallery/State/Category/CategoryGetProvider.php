<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\State\Category;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Gallery\UseCase\Query\DisplayCategory\DisplayCategoryQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Gallery\ApiResource\GalleryCategoryResource;
use App\Presentation\Gallery\Presenter\GalleryResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class CategoryGetProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private GalleryResourcePresenter $presenter,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): GalleryCategoryResource
    {
        $categoryId = $uriVariables['id'] ?? null;

        if (!is_string($categoryId) || '' === $categoryId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toCategoryResource($this->queryBus->dispatch(new DisplayCategoryQuery($categoryId)));
    }
}
