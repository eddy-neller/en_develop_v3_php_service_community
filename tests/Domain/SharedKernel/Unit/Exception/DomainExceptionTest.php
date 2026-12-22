<?php

declare(strict_types=1);

namespace App\Tests\Domain\SharedKernel\Unit\Exception;

use App\Domain\Contact\Exception\ContactLimitReachedException;
use App\Domain\SharedKernel\Exception\DomainException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class DomainExceptionTest extends TestCase
{
    public function testAMessageWithoutValuesIsItsOwnTemplate(): void
    {
        $previous = new LogicException('cause');
        $exception = new DomainException('Topic not found.', 3, $previous);

        self::assertSame('Topic not found.', $exception->getMessage());
        self::assertSame('Topic not found.', $exception->getMessageTemplate());
        self::assertSame([], $exception->getMessageParameters());
        self::assertSame(3, $exception->getCode());
        self::assertSame($previous, $exception->getPrevious());
    }

    public function testTheValuesFillTheMessageAndStayApartFromTheTemplate(): void
    {
        $exception = new DomainException('"%name%" has %count% items.', parameters: ['%name%' => 'box', '%count%' => 4]);

        self::assertSame('"box" has 4 items.', $exception->getMessage());
        self::assertSame('"%name%" has %count% items.', $exception->getMessageTemplate());
        self::assertSame(['%name%' => 'box', '%count%' => '4'], $exception->getMessageParameters());
    }

    public function testAFactoryKeepsTheTemplateOfItsMessage(): void
    {
        $exception = ContactLimitReachedException::forLimit(50);

        self::assertSame('You cannot have more than 50 contacts and pending requests.', $exception->getMessage());
        self::assertSame('You cannot have more than %limit% contacts and pending requests.', $exception->getMessageTemplate());
        self::assertSame(['%limit%' => '50'], $exception->getMessageParameters());
    }
}
