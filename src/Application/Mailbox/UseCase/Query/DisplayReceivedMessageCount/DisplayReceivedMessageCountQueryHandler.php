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
        $states = array_map(
            static fn (string $state): ReceivedMessageState => ReceivedMessageState::tryFrom($state) ?? throw InvalidReceivedMessageStateException::forValue($state),
            $query->states,
        );

        return new MessageCount($this->copies->countIn(MemberId::fromString($query->memberId), $states));
    }
}
