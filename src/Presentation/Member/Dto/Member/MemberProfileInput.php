<?php

declare(strict_types=1);

namespace App\Presentation\Member\Dto\Member;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Seules les bornes hautes sont redites ici. Le minimum (2 caractères) est laissé à
 * `MemberProfile`, qui répond aussi 422 : `Length(min: 2)` refuserait la chaîne vide, qui est
 * justement la façon d'effacer un champ.
 *
 * Les espaces autour ne comptent pas : `MemberProfile` les retire. Un `website` fait d'espaces efface
 * le champ, comme les autres ; `Assert\Url` ne le voit donc pas.
 */
final class MemberProfileInput
{
    #[Groups(['community_member:write'])]
    #[Assert\Length(max: 30, normalizer: 'trim')]
    public ?string $city = null;

    #[Groups(['community_member:write'])]
    #[Assert\Length(max: 200, normalizer: 'trim')]
    public ?string $hobbies = null;

    #[Groups(['community_member:write'])]
    #[Assert\Length(max: 80, normalizer: 'trim')]
    public ?string $job = null;

    #[Groups(['community_member:write'])]
    #[Assert\Length(max: 60, normalizer: 'trim')]
    public ?string $quote = null;

    #[Groups(['community_member:write'])]
    #[Assert\Length(max: 150, normalizer: 'trim')]
    public ?string $signature = null;

    #[Groups(['community_member:write'])]
    #[Assert\Length(max: 100, normalizer: 'trim')]
    #[Assert\When(
        expression: 'value !== null and value matches "/\\\\S/"',
        constraints: [new Assert\Url(protocols: ['http', 'https'], normalizer: 'trim', requireTld: true)],
    )]
    public ?string $website = null;
}
