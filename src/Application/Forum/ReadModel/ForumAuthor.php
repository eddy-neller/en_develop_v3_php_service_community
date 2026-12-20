<?php

declare(strict_types=1);

namespace App\Application\Forum\ReadModel;

/**
 * L'auteur d'un sujet ou d'un message, tel que le montre le module Member (pseudo, et ce que son
 * profil public affiche sous ses messages), avec son nombre de messages dans le forum. La userbar est
 * un **nom** dans le bucket, dont la Presentation construit l'URL publique.
 */
final readonly class ForumAuthor
{
    /**
     * @param string|null $username  `null` tant que le pseudo n'est pas arrivé par le bus
     * @param int<0, max> $postCount messages écrits dans le forum (stocké)
     */
    public function __construct(
        public string $userAccountId,
        public ?string $username,
        public ?string $quote,
        public ?string $signature,
        public ?string $userbarName,
        public int $postCount,
    ) {
    }
}
