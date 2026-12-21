<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Query\DisplayReceivedMessageCount;

use App\Application\Mailbox\Port\ReceivedMessageRepositoryInterface;
use App\Application\Mailbox\ReadModel\MessageCount;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Mailbox\Exception\InvalidReceivedMessageStateException;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;

final readonly class DisplayReceivedMessageCountQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private ReceivedMessageRepositoryInterface $copies,
    ) {
    }

    public function handle(DisplayReceivedMessageCountQuery $query): MessageCount
    {
        $state = null === $query->state
            ? null
            : ReceivedMessageState::tryFrom($query->state) ?? throw InvalidReceivedMessageStateException::forValue($query->state);

        return new MessageCount($this->copies->countIn(MemberId::fromString($query->memberId), $state));
    }
}
