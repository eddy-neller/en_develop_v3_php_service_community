<?php

declare(strict_types=1);

namespace App\Domain\Forum\ValueObject;

/**
 * Ce qu'un modérateur fait d'un sujet, seul ou en lot. L'API en_develop_v2 les numérotait de 1 à 4.
 */
enum TopicModeration: string
{
    case Open = 'open';
    case Close = 'close';
    case Pin = 'pin';
    case Unpin = 'unpin';
}
