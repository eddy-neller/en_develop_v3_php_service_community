<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Uuid\ContactForm;

use App\Infrastructure\Adapter\Uuid\ContactForm\UuidContactFormMessageIdGenerator;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class UuidContactFormMessageIdGeneratorTest extends TestCase
{
    public function testNextIdentityWrapsAFreshUuid(): void
    {
        $uuidGenerator = $this->createMock(UuidGeneratorInterface::class);
        $uuidGenerator->expects($this->once())
            ->method('generate')
            ->willReturn('550e8400-e29b-41d4-a716-446655440000');

        $id = new UuidContactFormMessageIdGenerator($uuidGenerator)->nextIdentity();

        $this->assertSame('550e8400-e29b-41d4-a716-446655440000', $id->toString());
    }
}
