<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\State\Song;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Jukebox\UseCase\Query\DisplayCategorySongs\DisplayCategorySongsQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Jukebox\ApiResource\JukeboxSongResource;
use App\Presentation\Jukebox\Presenter\JukeboxResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class CategorySongsProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private JukeboxResourcePresenter $presenter,
    ) {
    }

    /**
     * @return list<JukeboxSongResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $categoryId = $uriVariables['id'] ?? null;

        if (!is_string($categoryId) || '' === $categoryId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return array_map($this->presenter->toSongResource(...), $this->queryBus->dispatch(new DisplayCategorySongsQuery($categoryId)));
    }
}
