<?php

declare(strict_types=1);

namespace App\Application\Guestbook\UseCase\Query\DisplaySignature;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Application\Guestbook\ReadModel\SignatureItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Guestbook\Exception\SignatureNotFoundException;
use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureId;

final readonly class DisplaySignatureQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private SignatureRepositoryInterface $repository,
    ) {
    }

    public function handle(DisplaySignatureQuery $query): SignatureItem
    {
        $signature = $this->repository->findById(SignatureId::fromString($query->signatureId));

        if (!$signature instanceof Signature) {
            throw new SignatureNotFoundException();
        }

        return SignatureItem::fromSignature($signature);
    }
}
