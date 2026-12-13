<?php

declare(strict_types=1);

namespace App\Application\Guestbook\UseCase\Command\ModerateSignature;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Application\Guestbook\ReadModel\SignatureItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Guestbook\Exception\SignatureNotFoundException;
use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureAuthor;
use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\Guestbook\ValueObject\SignatureMessage;

final readonly class ModerateSignatureCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private SignatureRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ModerateSignatureCommand $command): SignatureItem
    {
        $signatureId = SignatureId::fromString($command->signatureId);
        $author = null !== $command->author ? SignatureAuthor::fromString($command->author) : null;
        $message = null !== $command->message ? SignatureMessage::fromString($command->message) : null;

        $signature = $this->transactional->transactional(function () use ($signatureId, $author, $message): Signature {
            $signature = $this->repository->findById($signatureId);

            if (!$signature instanceof Signature) {
                throw new SignatureNotFoundException();
            }

            $signature->moderate($author, $message, $this->clock->now());

            $this->repository->save($signature);
            $this->eventBus->publishAll($signature->releaseEvents());

            return $signature;
        });

        return SignatureItem::fromSignature($signature);
    }
}
