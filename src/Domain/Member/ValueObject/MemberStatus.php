<?php

declare(strict_types=1);

namespace App\Domain\Member\ValueObject;

/**
 * `Deleted` est une **pierre tombale** : le compte a été supprimé chez l'émetteur, et le membre ne
 * revient jamais, même si un fait plus ancien arrive ensuite (`Member`).
 */
enum MemberStatus: string
{
    case Active = 'active';
    case Deleted = 'deleted';
}
