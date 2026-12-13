<?php

declare(strict_types=1);

namespace App\Application\Guestbook\UseCase\Query\DisplaySignature;

use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplaySignatureQuery implements CacheableQueryInterface
{
    public const string CACHE_TAG = 'guestbook-signatures';

    private const int CACHE_TTL_SECONDS = 3600;

    public function __construct(
        public string $signatureId,
    ) {
    }

    public function cacheKey(): string
    {
        return 'guestbook-signature-item-' . $this->signatureId;
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [self::CACHE_TAG];
    }
}
