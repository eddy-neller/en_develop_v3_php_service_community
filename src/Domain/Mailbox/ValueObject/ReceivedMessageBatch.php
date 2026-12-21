<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\ValueObject;

use App\Domain\Mailbox\Exception\InvalidMessageBatchException;

/**
 * Copies reçues traitées d'un seul geste (lues, archivées, mises à la corbeille…) : trente au plus,
 * la borne de l'API en_develop_v2, chacune une seule fois.
 */
final readonly class ReceivedMessageBatch
{
    public const int MAX_SIZE = 30;

    /**
     * @param list<ReceivedMessageId> $ids
     */
    private function __construct(
        private array $ids,
    ) {
    }

    /**
     * @param list<ReceivedMessageId> $ids
     *
     * @throws InvalidMessageBatchException
     */
    public static function of(array $ids): self
    {
        if ([] === $ids) {
            throw InvalidMessageBatchException::empty();
        }

        if (count($ids) > self::MAX_SIZE) {
            throw InvalidMessageBatchException::tooLarge(self::MAX_SIZE);
        }

        $distinct = array_unique(array_map(static fn (ReceivedMessageId $id): string => $id->toString(), $ids));

        if (count($distinct) !== count($ids)) {
            throw InvalidMessageBatchException::duplicate();
        }

        return new self($ids);
    }

    /**
     * @return list<ReceivedMessageId>
     */
    public function ids(): array
    {
        return $this->ids;
    }

    public function equals(self $other): bool
    {
        return $this->toStrings() === $other->toStrings();
    }

    /**
     * @return list<string>
     */
    public function toStrings(): array
    {
        return array_map(static fn (ReceivedMessageId $id): string => $id->toString(), $this->ids);
    }
}
