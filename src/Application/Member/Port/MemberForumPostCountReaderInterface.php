<?php

declare(strict_types=1);

namespace App\Application\Member\Port;

use App\Domain\Member\ValueObject\UserAccountId;

/**
 * Combien de messages chaque membre a écrits dans le forum : l'ancien `nbForumMessage` de l'API
 * en_develop_v2, affiché sur sa fiche. Un appel par page, jamais un par ligne.
 *
 * Le compte appartient au module Forum, qui le tient à jour dans la transaction de chaque message
 * (`ForumCounters`) : ce Port le lit sans que Member dépende du forum, ni ne le recompte.
 */
interface MemberForumPostCountReaderInterface
{
    /**
     * @param list<UserAccountId> $userAccountIds
     *
     * @return array<string, int> indexé par `userAccountId` ; un membre qui n'a encore rien écrit
     *                            n'y figure pas, il en a 0
     */
    public function countByMembers(array $userAccountIds): array;
}
