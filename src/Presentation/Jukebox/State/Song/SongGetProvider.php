<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\State\Song;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Jukebox\UseCase\Query\DisplaySong\DisplaySongQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Jukebox\ApiResource\JukeboxSongResource;
use App\Presentation\Jukebox\Presenter\JukeboxResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class SongGetProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private JukeboxResourcePresenter $presenter,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): JukeboxSongResource
    {
        $songId = $uriVariables['id'] ?? null;

        if (!is_string($songId) || '' === $songId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toSongResource($this->queryBus->dispatch(new DisplaySongQuery($songId)));
    }
}
