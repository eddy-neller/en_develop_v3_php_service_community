<?php

declare(strict_types=1);

namespace App\Application\News\ReadModel;

/**
 * L'auteur d'un article ou d'un commentaire, tel que le montre le module Member : son pseudo, et ce
 * que son profil public affiche sous ses messages. La userbar est un **nom** dans le bucket, dont la
 * Presentation construit l'URL publique.
 *
 * L'avatar et les rôles, que l'API en_develop_v2 montrait sous un commentaire, n'en font pas partie :
 * l'avatar vit chez `service_identity`, et les rôles ne voyagent pas sur le bus.
 */
final readonly class NewsAuthor
{
    /**
     * @param string|null $username `null` tant que le pseudo n'est pas arrivé par le bus
     */
    public function __construct(
        public string $userAccountId,
        public ?string $username,
        public ?string $quote,
        public ?string $signature,
        public ?string $userbarName,
    ) {
    }
}
