<?php

declare(strict_types=1);

namespace App\Application\Member\Port;

use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\UserAccountId;

interface MemberRepositoryInterface
{
    public function findByUserAccountId(UserAccountId $userAccountId): ?Member;

    /**
     * Un second `add()` pour le même compte viole la clé primaire et lève : c'est ce qui départage
     * deux provisionnements concurrents, le perdant étant rejoué par Messenger.
     */
    public function add(Member $member): void;

    public function save(Member $member): void;
}
