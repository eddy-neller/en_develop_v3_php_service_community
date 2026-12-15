<?php

declare(strict_types=1);

namespace App\Application\Member\Port;

use App\Application\Shared\Port\FileInterface;
use App\Domain\Member\Exception\InvalidMemberUserbarException;

interface MemberUserbarValidatorInterface
{
    /**
     * @throws InvalidMemberUserbarException
     */
    public function validate(FileInterface $file): void;
}
