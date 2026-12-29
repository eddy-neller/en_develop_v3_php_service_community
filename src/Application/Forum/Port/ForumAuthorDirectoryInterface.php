<?php

declare(strict_types=1);

namespace App\Application\Forum\Port;

use App\Application\Forum\ReadModel\ForumAuthor;
use App\Domain\Forum\ValueObject\AuthorId;

/**
 * Qui sont les auteurs d'une page du forum : un appel par page, jamais un par ligne.
 *
 * Le forum ne garde de ses auteurs que leur identifiant de compte ; leur pseudo et leur profil
 * appartiennent au module Member, provisionné par le bus. Le nombre de messages de chacun, lui,
 * appartient au forum (`forum_member_stats`).
 */
interface ForumAuthorDirectoryInterface
{
    /**
     * Un membre absent (pas encore provisionné, ou supprimé) n'est pas dans le résultat.
     *
     * @param list<AuthorId> $authorIds
     *
     * @return array<string, ForumAuthor> indexé par `userAccountId`
     */
    public function findByIds(array $authorIds): array;

    /**
     * Supprimé, pas seulement inconnu : un membre pas encore provisionné ne l'est pas.
     */
    public function isDeleted(AuthorId $authorId): bool;
}
