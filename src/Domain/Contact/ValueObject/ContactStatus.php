<?php

declare(strict_types=1);

namespace App\Domain\Contact\ValueObject;

/**
 * Où en est une demande de contact. Elle naît `Asked` ; son destinataire y répond, `Accepted` ou
 * `Ignored`. Ignorée, il peut encore l'accepter ; son auteur la voit toujours en attente
 * (`Contact::statusSeenBy()`), et ne peut pas la renouveler tant qu'il ne l'a pas retirée. Acceptée, elle ne change plus.
 */
enum ContactStatus: string
{
    case Asked = 'asked';
    case Accepted = 'accepted';
    case Ignored = 'ignored';

    /**
     * Ce qu'un destinataire peut répondre : tout sauf `Asked`.
     */
    public function isAnswer(): bool
    {
        return self::Asked !== $this;
    }

    public function canBecome(self $answer): bool
    {
        return match ($this) {
            self::Asked => $answer->isAnswer(),
            self::Ignored => self::Accepted === $answer,
            self::Accepted => false,
        };
    }
}
