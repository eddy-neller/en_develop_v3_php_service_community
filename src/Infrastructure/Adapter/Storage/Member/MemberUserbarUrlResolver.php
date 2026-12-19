<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Storage\Member;

use App\Application\Member\Port\MemberUserbarUrlResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class MemberUserbarUrlResolver implements MemberUserbarUrlResolverInterface
{
    public function __construct(
        #[Autowire(param: 'app.image.public_url')]
        private string $publicUrl,
    ) {
    }

    public function resolve(?string $userbarName): ?string
    {
        if (null === $userbarName || '' === $userbarName) {
            return null;
        }

        return rtrim($this->publicUrl, '/') . '/' . S3MemberUserbarStorage::KEY_PREFIX . ltrim($userbarName, '/');
    }
}
