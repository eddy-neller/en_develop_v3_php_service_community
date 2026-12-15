<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Member;

use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberProfile;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use DateTimeImmutable;
use DateTimeZone;
use Ramsey\Uuid\Uuid;

/**
 * ## `usernameAsOf` est écrit et relu en UTC.
 *
 * La colonne n'a pas de fuseau, et Doctrine relit une date dans le fuseau par défaut de PHP
 * (`Europe/Paris` dans l'image). Un instant écrit en UTC revenait donc avec une heure d'écart, et
 * c'est précisément cette date que `Member::learnUsername()` compare : un renommage plus ancien
 * passait pour plus récent et écrasait le pseudo. Vécu à la vérification de bout en bout.
 * `DoctrineMemberRepositoryTest::testUsernameAsOfSurvivesTheRoundTripAsTheSameInstant` le garde.
 */
final class MemberMapper
{
    private const string STORAGE_FORMAT = 'Y-m-d H:i:s';

    public function toDomain(MemberEntity $entity): Member
    {
        $username = $entity->getUsername();

        return Member::reconstitute(
            userAccountId: UserAccountId::fromString($entity->getUserAccountId()->toString()),
            username: null === $username ? null : MemberUsername::fromString($username),
            usernameAsOf: $this->fromUtcColumn($entity->getUsernameAsOf()),
            status: MemberStatus::from($entity->getStatus()),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
            profile: MemberProfile::fromArray($entity->getProfile()),
            userbarName: $entity->getUserbarName(),
        );
    }

    /**
     * Identifiant et `createdAt` ne sont écrits que sur la branche de création
     * (`src/Infrastructure/AGENTS.md`, « Champs immuables »).
     */
    public function toDoctrine(Member $member, ?MemberEntity $entity = null): MemberEntity
    {
        if (!$entity instanceof MemberEntity) {
            $entity = new MemberEntity();
            $entity->setUserAccountId(Uuid::fromString($member->getUserAccountId()->toString()));
            $entity->setCreatedAt($member->getCreatedAt());
        }

        $entity->setUsername($member->getUsername()?->toString());
        $entity->setUsernameAsOf($member->getUsernameAsOf()?->setTimezone(new DateTimeZone('UTC')));
        $entity->setStatus($member->getStatus()->value);
        $entity->setUserbarName($member->getUserbarName());
        $entity->setProfile(array_filter($member->getProfile()->toArray(), static fn (?string $value): bool => null !== $value));
        $entity->setUpdatedAt($member->getUpdatedAt());

        return $entity;
    }

    /**
     * Relit l'heure stockée comme une heure UTC, quel que soit le fuseau dans lequel Doctrine l'a
     * hydratée.
     */
    private function fromUtcColumn(?DateTimeImmutable $stored): ?DateTimeImmutable
    {
        if (!$stored instanceof DateTimeImmutable) {
            return null;
        }

        $utc = DateTimeImmutable::createFromFormat(self::STORAGE_FORMAT, $stored->format(self::STORAGE_FORMAT), new DateTimeZone('UTC'));

        return false === $utc ? $stored : $utc;
    }
}
