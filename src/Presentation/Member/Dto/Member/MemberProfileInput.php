<?php

declare(strict_types=1);

namespace App\Presentation\Member\Dto\Member;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Seules les bornes hautes sont redites ici. Le minimum (2 caractères) est laissé à
 * `MemberProfile`, qui répond aussi 422 : `Length(min: 2)` refuserait la chaîne vide, qui est
 * justement la façon d'effacer un champ.
 */
final class MemberProfileInput
{
    #[Groups(['community_member:write'])]
    #[Assert\Length(max: 30)]
    public ?string $city = null;

    #[Groups(['community_member:write'])]
    #[Assert\Length(max: 200)]
    public ?string $hobbies = null;

    #[Groups(['community_member:write'])]
    #[Assert\Length(max: 80)]
    public ?string $job = null;

    #[Groups(['community_member:write'])]
    #[Assert\Length(max: 60)]
    public ?string $quote = null;

    #[Groups(['community_member:write'])]
    #[Assert\Length(max: 150)]
    public ?string $signature = null;

    #[Groups(['community_member:write'])]
    #[Assert\Length(max: 100)]
    #[Assert\Url(protocols: ['http', 'https'], requireTld: true)]
    public ?string $website = null;
}
