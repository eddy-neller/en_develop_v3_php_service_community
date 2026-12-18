<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Jukebox;

/**
 * Identifiants partagés par les tests du jukebox (voir l'arbre décrit par `JukeboxTestTrait`).
 */
final class JukeboxIds
{
    public const string ROCK = '550e8400-e29b-41d4-a716-446655440001';

    public const string METAL = '550e8400-e29b-41d4-a716-446655440002';

    public const string HEAVY = '550e8400-e29b-41d4-a716-446655440003';

    public const string JAZZ = '550e8400-e29b-41d4-a716-446655440004';

    public const string UNKNOWN = '550e8400-e29b-41d4-a716-446655440404';

    public const string SONG = '660e8400-e29b-41d4-a716-446655440001';

    public const string MODERATOR = '770e8400-e29b-41d4-a716-446655440001';

    public const string OTHER_MODERATOR = '770e8400-e29b-41d4-a716-446655440002';
}
