<?php

declare(strict_types=1);

namespace App\Application\Guestbook\UseCase\Command\DeleteSignature;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Guestbook\Exception\SignatureNotFoundException;
use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureId;

final readonly class DeleteSignatureCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SignatureRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeleteSignatureCommand $command): void
    {
        $signatureId = SignatureId::fromString($command->signatureId);

        $this->transactional->transactional(function () use ($signatureId): void {
            $signature = $this->repository->findById($signatureId);

            if (!$signature instanceof Signature) {
                throw new SignatureNotFoundException();
            }

            $signature->delete($this->clock->now());

            $this->repository->delete($signature);
            $this->eventBus->publishAll($signature->releaseEvents());
        });
    }
}
