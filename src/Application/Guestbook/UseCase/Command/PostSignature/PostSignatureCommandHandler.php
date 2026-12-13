<?php

declare(strict_types=1);

namespace App\Application\Guestbook\UseCase\Command\PostSignature;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Application\Guestbook\ReadModel\SignatureItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureAuthor;
use App\Domain\Guestbook\ValueObject\SignatureMessage;

final readonly class PostSignatureCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SignatureRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(PostSignatureCommand $command): SignatureItem
    {
        $signature = Signature::post(
            id: $this->repository->nextIdentity(),
            author: SignatureAuthor::fromString($command->author),
            message: SignatureMessage::fromString($command->message),
            now: $this->clock->now(),
        );

        $this->transactional->transactional(function () use ($signature): void {
            $this->repository->add($signature);
            $this->eventBus->publishAll($signature->releaseEvents());
        });

        return SignatureItem::fromSignature($signature);
    }
}
