<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Member;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * La clé primaire est l'`userAccountId` d'identity : un compte n'a qu'un membre, et c'est elle qui
 * départage deux provisionnements concurrents.
 *
 * Les dates sont celles du Domain, recopiées par `MemberMapper`.
 */
#[ORM\Table(name: 'member')]
#[ORM\Entity]
class MemberEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $userAccountId;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    private ?string $username = null;

    /** Instant, chez l'émetteur, du fait qui a donné ce pseudo — toujours en UTC (`MemberMapper`). */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $usernameAsOf = null;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $status;

    /**
     * Le profil public, en JSONB (`{"city": …, "signature": …}`) : six champs facultatifs, jamais
     * interrogés un par un. Les clés absentes valent `null`.
     *
     * @var array<string, string|null>
     */
    #[ORM\Column(type: Types::JSON, options: ['jsonb' => true, 'default' => '{}'])]
    private array $profile = [];

    /** Nom de l'objet sous `userbar/` dans le bucket du service, choisi par le stockage. */
    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    private ?string $userbarName = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $updatedAt;

    public function getUserAccountId(): UuidInterface
    {
        return $this->userAccountId;
    }

    public function setUserAccountId(UuidInterface $userAccountId): void
    {
        $this->userAccountId = $userAccountId;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(?string $username): void
    {
        $this->username = $username;
    }

    public function getUsernameAsOf(): ?DateTimeImmutable
    {
        return $this->usernameAsOf;
    }

    public function setUsernameAsOf(?DateTimeImmutable $usernameAsOf): void
    {
        $this->usernameAsOf = $usernameAsOf;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    /**
     * @return array<string, string|null>
     */
    public function getProfile(): array
    {
        return $this->profile;
    }

    /**
     * @param array<string, string|null> $profile
     */
    public function setProfile(array $profile): void
    {
        $this->profile = $profile;
    }

    public function getUserbarName(): ?string
    {
        return $this->userbarName;
    }

    public function setUserbarName(?string $userbarName): void
    {
        $this->userbarName = $userbarName;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(DateTimeImmutable $createdAt): void
    {
        $this->createdAt = $createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(DateTimeImmutable $updatedAt): void
    {
        $this->updatedAt = $updatedAt;
    }
}
