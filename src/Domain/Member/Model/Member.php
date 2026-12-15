<?php

declare(strict_types=1);

namespace App\Domain\Member\Model;

use App\Domain\Member\Event\MemberDeletedEvent;
use App\Domain\Member\Event\MemberProvisionedEvent;
use App\Domain\Member\Event\MemberRenamedEvent;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use DateTimeImmutable;

/**
 * Ce que ce service sait d'un compte de `service_identity`, provisionné par les faits du bus.
 *
 * ## Les faits arrivent dans le désordre, et chacun peut arriver deux fois
 *
 * SQS livre au-moins-une-fois et sans ordre. Les règles de cet agrégat rendent donc le résultat
 * **indépendant de l'ordre de réception** :
 *
 * - **Le pseudo le plus récent gagne**, d'après l'instant du fait chez l'émetteur
 *   (`usernameAsOf`), pas l'ordre d'arrivée. Un fait plus ancien que celui déjà appliqué est
 *   ignoré. Le contrat date à la seconde : deux renommages de la même seconde se départagent par
 *   l'ordre d'arrivée, seule issue possible sans horloge plus fine chez l'émetteur.
 * - **La suppression est définitive** : elle pose une pierre tombale qu'aucun fait ultérieur —
 *   création ou renommage en retard — ne ressuscite. Une suppression reçue avant la création crée
 *   directement la pierre tombale (`tombstone()`).
 *
 * Le pseudo est effacé à la suppression : le compte n'existe plus, ce service n'a plus à le nommer.
 */
final class Member
{
    use DomainEventTrait;

    private function __construct(
        private readonly UserAccountId $userAccountId,
        private ?MemberUsername $username,
        private ?DateTimeImmutable $usernameAsOf,
        private MemberStatus $status,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * @param DateTimeImmutable $asOf instant du fait chez l'émetteur, qui date le pseudo
     */
    public static function provision(
        UserAccountId $userAccountId,
        ?MemberUsername $username,
        DateTimeImmutable $asOf,
        DateTimeImmutable $now,
    ): self {
        $member = new self(
            $userAccountId,
            $username,
            $username instanceof MemberUsername ? $asOf : null,
            MemberStatus::Active,
            $now,
            $now,
        );

        $member->recordEvent(new MemberProvisionedEvent($userAccountId, $now));

        return $member;
    }

    /**
     * Suppression reçue **avant** tout fait de création : le membre naît pierre tombale, et le
     * provisionnement qui arrivera ensuite le trouvera déjà là.
     */
    public static function tombstone(UserAccountId $userAccountId, DateTimeImmutable $now): self
    {
        $member = new self($userAccountId, null, null, MemberStatus::Deleted, $now, $now);

        $member->recordEvent(new MemberDeletedEvent($userAccountId, $now));

        return $member;
    }

    public static function reconstitute(
        UserAccountId $userAccountId,
        ?MemberUsername $username,
        ?DateTimeImmutable $usernameAsOf,
        MemberStatus $status,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        return new self($userAccountId, $username, $usernameAsOf, $status, $createdAt, $updatedAt);
    }

    /**
     * Applique un pseudo publié par l'émetteur, s'il est plus récent que celui déjà connu.
     *
     * Le même pseudo, plus récent, avance quand même `usernameAsOf` : sans quoi, pour trois
     * renommages A, B puis A reçus dans l'ordre 1, 3, 2, le B en retard écraserait le A final.
     * Seul un vrai changement de pseudo enregistre un fait.
     *
     * @param DateTimeImmutable $asOf instant du fait chez l'émetteur
     */
    public function learnUsername(MemberUsername $username, DateTimeImmutable $asOf, DateTimeImmutable $now): void
    {
        if ($this->isDeleted()) {
            return;
        }

        if ($this->usernameAsOf instanceof DateTimeImmutable && $asOf < $this->usernameAsOf) {
            return;
        }

        $renamed = !$this->username instanceof MemberUsername || !$username->equals($this->username);

        // Redélivrance du fait déjà appliqué : rien n'a changé, pas même `updatedAt`.
        if (!$renamed && $asOf == $this->usernameAsOf) {
            return;
        }

        $this->username = $username;
        $this->usernameAsOf = $asOf;
        $this->touch($now);

        if ($renamed) {
            $this->recordEvent(new MemberRenamedEvent($this->userAccountId, $now));
        }
    }

    public function delete(DateTimeImmutable $now): void
    {
        if ($this->isDeleted()) {
            return;
        }

        $this->status = MemberStatus::Deleted;
        $this->username = null;
        $this->usernameAsOf = null;
        $this->touch($now);

        $this->recordEvent(new MemberDeletedEvent($this->userAccountId, $now));
    }

    public function isDeleted(): bool
    {
        return MemberStatus::Deleted === $this->status;
    }

    public function getUserAccountId(): UserAccountId
    {
        return $this->userAccountId;
    }

    public function getUsername(): ?MemberUsername
    {
        return $this->username;
    }

    public function getUsernameAsOf(): ?DateTimeImmutable
    {
        return $this->usernameAsOf;
    }

    public function getStatus(): MemberStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
