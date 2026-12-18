<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\State\Song;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Jukebox\UseCase\Command\DeleteSong\DeleteSongCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Jukebox\Security\JukeboxReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class SongDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private JukeboxReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $songId = $uriVariables['id'] ?? null;

        if (!is_string($songId) || '' === $songId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $this->commandBus->dispatch(new DeleteSongCommand(
            songId: $songId,
            editorId: $this->reader->userAccountId(),
            isAdministrator: $this->reader->isAdministrator(),
        ));
    }
}
