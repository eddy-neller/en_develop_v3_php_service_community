<?php

declare(strict_types=1);

namespace App\Application\News\Port;

use App\Application\News\ReadModel\NewsAuthor;
use App\Domain\News\ValueObject\AuthorId;

/**
 * Qui sont les auteurs d'une page d'articles ou de commentaires : un appel par page, jamais un par
 * ligne.
 *
 * Le module News ne garde de ses auteurs que leur identifiant de compte ; leur pseudo et leur profil
 * appartiennent au module Member, provisionné par le bus. Ce Port les lit sans que News dépende du
 * domaine Member, et un auteur renommé l'est partout dès que Member le sait.
 */
interface NewsAuthorDirectoryInterface
{
    /**
     * Un membre absent (pas encore provisionné, ou supprimé) n'est pas dans le résultat.
     *
     * @param list<AuthorId> $authorIds
     *
     * @return array<string, NewsAuthor> indexé par `userAccountId`
     */
    public function findByIds(array $authorIds): array;

    /**
     * Supprimé, pas seulement inconnu : un membre pas encore provisionné ne l'est pas.
     */
    public function isDeleted(AuthorId $authorId): bool;
}
