<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\State\Song;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Jukebox\UseCase\Command\UploadSong\UploadSongCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Jukebox\ApiResource\JukeboxSongResource;
use App\Presentation\Jukebox\Dto\Song\SongUploadInput;
use App\Presentation\Jukebox\Presenter\JukeboxResourcePresenter;
use App\Presentation\Jukebox\Security\JukeboxReader;
use App\Presentation\Shared\Adapter\SymfonyFileAdapter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Le modérateur qui dépose est l'auteur du morceau, quel que soit le corps envoyé.
 *
 * Un titre vide compte pour absent : un formulaire HTML envoie `title=` quand le champ n'est pas
 * rempli, et c'est alors aux tags du MP3, puis au nom du fichier, de le donner. Ce nom, celui du
 * poste du client, ne sert qu'à cela : l'objet est rangé sous un nom aléatoire.
 */
final readonly class SongUploadProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private JukeboxResourcePresenter $presenter,
        private JukeboxReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JukeboxSongResource
    {
        if (!$data instanceof SongUploadInput || !$data->songFile instanceof UploadedFile || null === $data->categoryId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $title = null !== $data->title && '' !== trim($data->title) ? $data->title : null;

        return $this->presenter->toSongResource($this->commandBus->dispatch(new UploadSongCommand(
            ownerId: $this->reader->userAccountId(),
            categoryId: $data->categoryId,
            songFile: new SymfonyFileAdapter($data->songFile),
            title: $title,
            fileName: $data->songFile->getClientOriginalName(),
        )));
    }
}
