<?php

declare(strict_types=1);

namespace App\Application\Member\Port;

interface MemberUserbarUrlResolverInterface
{
    public function resolve(?string $userbarName): ?string;
}
