<?php

declare(strict_types=1);

namespace App\Domain\Guestbook\Model;

use App\Domain\Guestbook\Event\SignatureDeletedEvent;
use App\Domain\Guestbook\Event\SignatureModeratedEvent;
use App\Domain\Guestbook\Event\SignaturePostedEvent;
use App\Domain\Guestbook\ValueObject\SignatureAuthor;
use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\Guestbook\ValueObject\SignatureMessage;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use DateTimeImmutable;

/**
 * Signature du livre d'or.
 *
 * Le livre d'or n'exige aucun compte : l'auteur est un nom libre, pas un `userAccountId`. Seul un
 * modérateur corrige ou retire une signature.
 */
final class Signature
{
    use DomainEventTrait;

    private function __construct(
        private readonly SignatureId $id,
        private SignatureAuthor $author,
        private SignatureMessage $message,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    public static function post(
        SignatureId $id,
        SignatureAuthor $author,
        SignatureMessage $message,
        DateTimeImmutable $now,
    ): self {
        $signature = new self($id, $author, $message, $now, $now);

        $signature->recordEvent(new SignaturePostedEvent($id, $now));

        return $signature;
    }

    public static function reconstitute(
        SignatureId $id,
        SignatureAuthor $author,
        SignatureMessage $message,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        return new self($id, $author, $message, $createdAt, $updatedAt);
    }

    /**
     * Correction par un modérateur. Un champ omis (`null`) reste inchangé ; une correction qui ne
     * change rien n'enregistre aucun fait.
     */
    public function moderate(?SignatureAuthor $author, ?SignatureMessage $message, DateTimeImmutable $now): void
    {
        $authorChanged = $author instanceof SignatureAuthor && !$author->equals($this->author);
        $messageChanged = $message instanceof SignatureMessage && !$message->equals($this->message);

        if (!$authorChanged && !$messageChanged) {
            return;
        }

        if ($authorChanged) {
            $this->author = $author;
        }

        if ($messageChanged) {
            $this->message = $message;
        }

        $this->touch($now);

        $this->recordEvent(new SignatureModeratedEvent($this->id, $now));
    }

    public function delete(DateTimeImmutable $now): void
    {
        $this->recordEvent(new SignatureDeletedEvent($this->id, $now));
    }

    public function getId(): SignatureId
    {
        return $this->id;
    }

    public function getAuthor(): SignatureAuthor
    {
        return $this->author;
    }

    public function getMessage(): SignatureMessage
    {
        return $this->message;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
