<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Guestbook\Signature;

use App\Application\Guestbook\ReadModel\SignatureItem;
use DateTimeImmutable;

trait SignatureItemFactoryTrait
{
    private const string SIGNATURE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private function createSignatureItem(): SignatureItem
    {
        return new SignatureItem(
            id: self::SIGNATURE_ID,
            author: 'Eddy',
            message: 'Bravo pour le site',
            createdAt: new DateTimeImmutable('2025-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2025-01-02 10:00:00'),
        );
    }
}
