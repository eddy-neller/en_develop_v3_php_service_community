<?php

declare(strict_types=1);

namespace App\Domain\Contact\ValueObject;

/**
 * Où en est une demande de contact. Elle naît `Asked` ; son destinataire y répond une seule fois,
 * `Accepted` ou `Ignored`. Une demande ignorée le reste : son auteur ne le sait que s'il la relit, et
 * ne peut pas la renouveler tant qu'il ne l'a pas retirée.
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
}
