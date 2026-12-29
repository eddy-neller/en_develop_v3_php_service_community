<?php

declare(strict_types=1);

namespace App\Application\Mailbox\Port;

use App\Application\Mailbox\ReadModel\MailboxMember;
use App\Domain\Mailbox\ValueObject\MemberId;

/**
 * Qui sont les auteurs et les destinataires d'une page de messages : un appel par page, jamais un par
 * ligne. Sert aussi à vérifier que chaque destinataire d'un envoi existe, et que son auteur n'a pas
 * été supprimé.
 *
 * Le module Mailbox ne garde de ses membres que leur identifiant de compte ; leur pseudo appartient
 * au module Member, provisionné par le bus. Ce Port le lit sans que Mailbox dépende du domaine
 * Member, et un membre renommé l'est partout dès que Member le sait.
 */
interface MailboxMemberDirectoryInterface
{
    /**
     * Un membre absent (pas encore provisionné, ou supprimé) n'est pas dans le résultat.
     *
     * @param list<MemberId> $memberIds
     *
     * @return array<string, MailboxMember> indexé par `userAccountId`
     */
    public function findByIds(array $memberIds): array;

    /**
     * Supprimé, pas seulement inconnu : un membre pas encore provisionné ne l'est pas.
     */
    public function isDeleted(MemberId $memberId): bool;
}
