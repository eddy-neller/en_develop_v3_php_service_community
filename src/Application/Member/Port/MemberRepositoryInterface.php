<?php

declare(strict_types=1);

namespace App\Application\Member\Port;

use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\UserAccountId;

interface MemberRepositoryInterface
{
    public function findByUserAccountId(UserAccountId $userAccountId): ?Member;

    /**
     * Les membres actifs : une pierre tombale n'a pas de fiche, elle n'est pas listée. `$search`
     * cherche dans le pseudo, la ville et le métier, sans casse ni accents obligatoires ; un membre
     * sans pseudo (pas encore arrivé par le bus) ne répond que par les deux autres. `$excluding` retire un membre de la liste, celui qui
     * la consulte quand c'est l'annuaire.
     *
     * @param array<string, 'ASC'|'DESC'> $orderBy
     *
     * @return array{items: list<Member>, totalItems: int, totalPages: int}
     */
    public function list(?string $search, array $orderBy, int $page, int $itemsPerPage, ?UserAccountId $excluding = null): array;

    /**
     * Un second `add()` pour le même compte viole la clé primaire et lève : c'est ce qui départage
     * deux provisionnements concurrents, le perdant étant rejoué par Messenger.
     */
    public function add(Member $member): void;

    public function save(Member $member): void;
}
