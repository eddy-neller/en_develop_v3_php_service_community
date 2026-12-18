<?php

declare(strict_types=1);

namespace App\Application\Gallery\Port;

use App\Application\Shared\Port\FileInterface;

interface GalleryImageStorageInterface
{
    /**
     * @return string le nom sous lequel l'image est rangée, choisi par le stockage
     */
    public function store(FileInterface $file): string;

    /**
     * Ne lève rien : appelée après le commit, son échec ne doit pas défaire une commande validée.
     */
    public function remove(string $imageName): void;
}
