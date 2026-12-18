<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\State\Song;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Jukebox\UseCase\Command\UpdateSong\UpdateSongCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Jukebox\ApiResource\JukeboxSongResource;
use App\Presentation\Jukebox\Dto\Song\SongPatchInput;
use App\Presentation\Jukebox\Presenter\JukeboxResourcePresenter;
use App\Presentation\Jukebox\Security\JukeboxReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class SongPatchProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private JukeboxResourcePresenter $presenter,
        private JukeboxReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JukeboxSongResource
    {
        if (!$data instanceof SongPatchInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $songId = $uriVariables['id'] ?? null;

        if (!is_string($songId) || '' === $songId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toSongResource($this->commandBus->dispatch(new UpdateSongCommand(
            songId: $songId,
            editorId: $this->reader->userAccountId(),
            isAdministrator: $this->reader->isAdministrator(),
            title: $data->title,
            categoryId: $data->categoryId,
        )));
    }
}
