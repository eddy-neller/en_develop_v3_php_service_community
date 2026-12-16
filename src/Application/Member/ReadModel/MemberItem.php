<?php

declare(strict_types=1);

namespace App\Application\Member\ReadModel;

use App\Domain\Member\Model\Member;
use DateTimeImmutable;

/**
 * La fiche publique d'un membre. Ni statut ni date du pseudo : un membre supprimé n'a pas de fiche,
 * et `usernameAsOf` ne sert qu'à ordonner les faits du bus.
 *
 * La userbar y figure par son **nom** dans le bucket : l'URL publique, qui dépend du déploiement,
 * est construite par la Presentation.
 */
final readonly class MemberItem
{
    public function __construct(
        public string $userAccountId,
        public ?string $username,
        public ?string $city,
        public ?string $hobbies,
        public ?string $job,
        public ?string $quote,
        public ?string $signature,
        public ?string $website,
        public ?string $userbarName,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromMember(Member $member): self
    {
        $profile = $member->getProfile();

        return new self(
            userAccountId: $member->getUserAccountId()->toString(),
            username: $member->getUsername()?->toString(),
            city: $profile->getCity(),
            hobbies: $profile->getHobbies(),
            job: $profile->getJob(),
            quote: $profile->getQuote(),
            signature: $profile->getSignature(),
            website: $profile->getWebsite(),
            userbarName: $member->getUserbarName(),
            createdAt: $member->getCreatedAt(),
            updatedAt: $member->getUpdatedAt(),
        );
    }
}
