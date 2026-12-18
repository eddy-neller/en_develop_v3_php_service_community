<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\Model;

use App\Domain\Jukebox\Event\SongDeletedEvent;
use App\Domain\Jukebox\Event\SongFileReplacedEvent;
use App\Domain\Jukebox\Event\SongListenedEvent;
use App\Domain\Jukebox\Event\SongMovedEvent;
use App\Domain\Jukebox\Event\SongOwnerForgottenEvent;
use App\Domain\Jukebox\Event\SongRenamedEvent;
use App\Domain\Jukebox\Event\SongUploadedEvent;
use App\Domain\Jukebox\Exception\JukeboxSongEditDeniedException;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\SongFile;
use App\Domain\Jukebox\ValueObject\SongId;
use App\Domain\Jukebox\ValueObject\SongOwnerId;
use App\Domain\Jukebox\ValueObject\SongTitle;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use DateTimeImmutable;
use LogicException;

/**
 * Morceau du jukebox, rangé dans une catégorie.
 *
 * Il n'existe jamais sans fichier : l'ancienne API le créait d'abord vide, puis lui attachait un
 * fichier par une seconde requête. Son titre est à part du fichier : l'ancienne API affichait le
 * nom du fichier déposé.
 *
 * Le nombre d'écoutes n'est jamais modifié par cet agrégat : il enregistre l'écoute
 * (`recordListen()`), et le repository incrémente le compteur par une requête atomique, comme les
 * vues de la galerie (`RecordSongListenCommandHandler`).
 */
final class Song
{
    use DomainEventTrait;

    private function __construct(
        private readonly SongId $id,
        private CategoryId $categoryId,
        private ?SongOwnerId $ownerId,
        private SongTitle $title,
        private SongFile $file,
        private readonly int $listenCount,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    public static function upload(
        SongId $id,
        CategoryId $categoryId,
        SongOwnerId $ownerId,
        SongTitle $title,
        SongFile $file,
        DateTimeImmutable $now,
    ): self {
        $song = new self(
            id: $id,
            categoryId: $categoryId,
            ownerId: $ownerId,
            title: $title,
            file: $file,
            listenCount: 0,
            createdAt: $now,
            updatedAt: $now,
        );

        $song->recordEvent(new SongUploadedEvent($id, $now));

        return $song;
    }

    public static function reconstitute(
        SongId $id,
        CategoryId $categoryId,
        ?SongOwnerId $ownerId,
        SongTitle $title,
        SongFile $file,
        int $listenCount,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        if ($listenCount < 0) {
            throw new LogicException(sprintf('A song cannot have %d listens.', $listenCount));
        }

        return new self(
            id: $id,
            categoryId: $categoryId,
            ownerId: $ownerId,
            title: $title,
            file: $file,
            listenCount: $listenCount,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }

    /**
     * L'administrateur retouche tous les morceaux, un modérateur seulement les siens. Un morceau
     * dont l'auteur a disparu n'est plus qu'à l'administrateur.
     *
     * @throws JukeboxSongEditDeniedException
     */
    public function assertEditableBy(?SongOwnerId $editor, bool $isAdministrator): void
    {
        if ($isAdministrator) {
            return;
        }

        if ($editor instanceof SongOwnerId && $this->ownerId instanceof SongOwnerId && $this->ownerId->equals($editor)) {
            return;
        }

        throw JukeboxSongEditDeniedException::create();
    }

    /**
     * Une correction qui ne change rien n'enregistre aucun fait.
     */
    public function rename(SongTitle $title, DateTimeImmutable $now): void
    {
        if ($title->equals($this->title)) {
            return;
        }

        $this->title = $title;
        $this->touch($now);
        $this->recordEvent(new SongRenamedEvent($this->id, $now));
    }

    /**
     * L'existence de la catégorie se vérifie avant : le cas d'usage la cherche dans l'arbre.
     */
    public function moveTo(CategoryId $categoryId, DateTimeImmutable $now): void
    {
        if ($categoryId->equals($this->categoryId)) {
            return;
        }

        $previousCategoryId = $this->categoryId;
        $this->categoryId = $categoryId;
        $this->touch($now);
        $this->recordEvent(new SongMovedEvent($this->id, $previousCategoryId, $categoryId, $now));
    }

    /**
     * Le nom vient du stockage, qui en tire un nouveau à chaque dépôt : l'ancien fichier n'est
     * jamais réécrit, il est supprimé par le cas d'usage une fois le changement validé. Le titre ne
     * change pas : il ne suit le fichier qu'au premier dépôt.
     */
    public function replaceFile(SongFile $file, DateTimeImmutable $now): void
    {
        $this->file = $file;
        $this->touch($now);
        $this->recordEvent(new SongFileReplacedEvent($this->id, $now));
    }

    /**
     * Le compte de l'auteur a été supprimé chez `service_identity` : le lien s'efface, le morceau
     * reste. Rejoué (le bus livre au moins une fois), il ne fait rien.
     */
    public function forgetOwner(DateTimeImmutable $now): void
    {
        if (!$this->ownerId instanceof SongOwnerId) {
            return;
        }

        $this->ownerId = null;
        $this->touch($now);
        $this->recordEvent(new SongOwnerForgottenEvent($this->id, $now));
    }

    /**
     * Un visiteur écoute le morceau. Ni le compteur ni `updatedAt` ne changent ici : le compteur est
     * écrit par le repository, et une écoute ne révise pas le morceau.
     */
    public function recordListen(DateTimeImmutable $now): void
    {
        $this->recordEvent(new SongListenedEvent($this->id, $now));
    }

    public function delete(DateTimeImmutable $now): void
    {
        $this->recordEvent(new SongDeletedEvent($this->id, $now));
    }

    public function getId(): SongId
    {
        return $this->id;
    }

    public function getCategoryId(): CategoryId
    {
        return $this->categoryId;
    }

    public function getOwnerId(): ?SongOwnerId
    {
        return $this->ownerId;
    }

    public function getTitle(): SongTitle
    {
        return $this->title;
    }

    public function getFile(): SongFile
    {
        return $this->file;
    }

    public function getListenCount(): int
    {
        return $this->listenCount;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
