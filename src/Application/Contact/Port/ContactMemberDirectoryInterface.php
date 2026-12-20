<?php

declare(strict_types=1);

namespace App\Application\Contact\Port;

use App\Application\Contact\ReadModel\ContactMember;
use App\Domain\Contact\ValueObject\MemberId;

/**
 * Qui sont les membres d'une page de demandes : un appel par page, jamais un par ligne. Sert aussi à
 * vérifier que le destinataire d'une demande existe.
 *
 * Le module Contact ne garde de ses membres que leur identifiant de compte ; leur pseudo appartient
 * au module Member, provisionné par le bus. Ce Port le lit sans que Contact dépende du domaine
 * Member, et un membre renommé l'est partout dès que Member le sait.
 */
interface ContactMemberDirectoryInterface
{
    /**
     * Un membre absent (pas encore provisionné, ou supprimé) n'est pas dans le résultat.
     *
     * @param list<MemberId> $memberIds
     *
     * @return array<string, ContactMember> indexé par `userAccountId`
     */
    public function findByIds(array $memberIds): array;
}
