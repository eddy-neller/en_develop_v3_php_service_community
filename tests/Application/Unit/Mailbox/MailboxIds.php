<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox;

final class MailboxIds
{
    public const string ALICE = '550e8400-e29b-41d4-a716-446655440011';

    public const string BOB = '550e8400-e29b-41d4-a716-446655440022';

    public const string CAROL = '550e8400-e29b-41d4-a716-446655440033';

    /** Inconnu de l'annuaire : jamais arrivé par le bus, ou supprimé. */
    public const string DAVE = '550e8400-e29b-41d4-a716-446655440044';

    public const string MESSAGE = '770e8400-e29b-41d4-a716-446655440001';

    public const string OTHER_MESSAGE = '770e8400-e29b-41d4-a716-446655440002';

    public const string NEXT_MESSAGE = '770e8400-e29b-41d4-a716-446655440099';

    public const string COPY = '880e8400-e29b-41d4-a716-446655440001';

    public const string OTHER_COPY = '880e8400-e29b-41d4-a716-446655440002';

    public const string THIRD_COPY = '880e8400-e29b-41d4-a716-446655440003';

    /** Identifiants tirés, dans l'ordre, pour les copies d'un envoi. */
    public const array NEXT_COPIES = [
        '880e8400-e29b-41d4-a716-446655440091',
        '880e8400-e29b-41d4-a716-446655440092',
        '880e8400-e29b-41d4-a716-446655440093',
    ];
}
